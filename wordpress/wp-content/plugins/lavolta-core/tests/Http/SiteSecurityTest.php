<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\SiteHttpTestCase;

/** The forms of the apartments and of the amenities: who may send them, what a GET does, and a busy database. */
final class SiteSecurityTest extends SiteHttpTestCase
{
    /** @return array<string, array{0: array{action: string, fields: array<string, mixed>}, 1: array<string, mixed>}> every form, with values that would really act */
    private function forms(): array
    {
        $id = $this->amenityId('Barbecue');
        return [
            'apartment update' => [$this->apartmentForm(), ['name' => 'Intruso']],
            'amenity create' => [$this->amenityForm('amenity_create'), ['name_it' => 'Intruso']],
            'amenity update' => [$this->amenityForm('amenity_update', $id), ['name_it' => 'Intruso']],
            'amenity up' => [$this->amenityForm('amenity_up', $id), []],
            'amenity down' => [$this->amenityForm('amenity_down', $id), []],
            'amenity delete' => [$this->amenityForm('amenity_delete', $id), []],
        ];
    }

    public function testEveryPostWithoutAValidNonceOrFromElsewhereIsForbiddenAndChangesNothing(): void
    {
        $forms = $this->forms();
        $before = $this->snapshot();

        foreach ($forms as $name => [$form, $values]) {
            $fields = $values + $form['fields'];
            $nonce = $fields['_lavolta_nonce'];
            $without = $fields;
            unset($without['_lavolta_nonce']);
            $action = $form['action'];

            self::assertSame(403, $this->admin->post($action, $without)->status, "$name: no nonce");
            self::assertSame(403, $this->admin->post($action, $without + ['_lavolta_nonce' => 'abcdef0123'])->status, "$name: wrong nonce");
            self::assertSame(403, $this->admin->post($action . '&_lavolta_nonce=' . $nonce, $without)->status, "$name: nonce in the address");
            self::assertSame(403, $this->admin->post($action, $fields, ['Origin' => 'https://evil.example'])->status, "$name: other site");
            self::assertSame(403, $this->admin->post($action, ['lavolta_form' => 'altro'] + $fields)->status, "$name: unknown form");
        }
        $this->assertDatabaseUnchanged($before, 'refused requests change nothing');
    }

    public function testANonceOfAnotherRecordOrActionIsRefused(): void
    {
        $barbecue = $this->amenityId('Barbecue');
        $pool = $this->amenityId('Piscina');
        // An amenity with the same id as an apartment: the type is part of the nonce.
        $apartment = $this->apartmentId();
        $this->db->exec("UPDATE {{amenities}} SET id = 7001 WHERE id = $barbecue");
        $this->db->exec("UPDATE {{amenities}} SET id = $apartment WHERE id = $pool");

        $margherita = $this->apartmentForm();
        $rosa = $this->apartmentForm('rosa');
        $same = $this->amenityForm('amenity_update', $apartment);
        $update = $this->amenityForm('amenity_update', 7001);
        $up = $this->amenityForm('amenity_up', 7001);
        $down = $this->amenityForm('amenity_down', 7001);
        $delete = $this->amenityForm('amenity_delete', 7001);
        $create = $this->amenityForm('amenity_create');
        $before = $this->snapshot();

        $cases = [
            'nonce of another apartment' => [$margherita, $rosa],
            'nonce of an amenity with the same id' => [$margherita, $same],
            'nonce of the apartment on the amenity' => [$same, $margherita],
            'update nonce on delete' => [$delete, $update],
            'up nonce on down' => [$down, $up],
            'down nonce on up' => [$up, $down],
            'nonce of another amenity' => [$update, $same],
            'create nonce on update' => [$update, $create],
        ];
        foreach ($cases as $name => [$form, $other]) {
            $response = $this->sendForm($form, ['_lavolta_nonce' => $other['fields']['_lavolta_nonce']]);
            self::assertSame(403, $response->status, $name);
        }
        $this->assertDatabaseUnchanged($before, 'refused requests change nothing');
    }

    public function testAnEditorAndAnAnonymousGet403OrTheLogin(): void
    {
        $forms = $this->forms(); // with the nonces of the administrator
        $editor = $this->editorClient();
        $anonymous = $this->client();
        $before = $this->snapshot();
        $apartment = $this->apartmentId();
        $amenity = $this->amenityId('Barbecue');

        foreach ([[self::APARTMENTS, ''], [self::APARTMENTS, "&id=$apartment"], [self::AMENITIES, ''], [self::AMENITIES, "&id=$amenity"], [self::AMENITIES, "&id=$amenity&view=elimina"]] as [$screen, $query]) {
            $response = $editor->get(self::adminPath($screen, $query));
            self::assertSame(403, $response->status, $screen . $query);
            self::assertStringNotContainsString('Margherita', $response->body);
            self::assertStringNotContainsString('Barbecue', $response->body);
            self::assertSame(302, $anonymous->get(self::adminPath($screen, $query))->status, "anonymous: $screen$query");
        }
        foreach ($forms as $name => [$form, $values]) {
            self::assertSame(403, $editor->post($form['action'], $values + $form['fields'])->status, "editor: $name");
            $response = $anonymous->post($form['action'], $values + $form['fields']);
            self::assertSame(302, $response->status, "anonymous: $name");
            self::assertStringContainsString('/wp-login.php', (string) $response->location());
        }
        $this->assertDatabaseUnchanged($before, 'neither may change anything');
    }

    public function testAGetNeverChangesAnything(): void
    {
        $before = $this->snapshot();
        $apartment = $this->apartmentId();
        $amenity = $this->amenityId('Barbecue');

        foreach ([
            [self::APARTMENTS, ''], [self::APARTMENTS, "&id=$apartment"], [self::APARTMENTS, "&id=$apartment&lavolta_form=apartment_update&name=Intruso"],
            [self::AMENITIES, ''], [self::AMENITIES, "&id=$amenity"], [self::AMENITIES, "&id=$amenity&view=elimina"],
            [self::AMENITIES, "&id=$amenity&lavolta_form=amenity_delete"], [self::AMENITIES, "&id=$amenity&lavolta_form=amenity_up"],
            [self::AMENITIES, '&lavolta_form=amenity_create&name_it=Intruso'],
        ] as [$screen, $query]) {
            self::assertSame(200, $this->page($screen, $query)->status, $screen . $query);
        }
        $this->assertDatabaseUnchanged($before, 'a GET writes nothing');
    }

    /** Runs $request while another connection holds the lock of $sql. */
    private function whileLocked(string $sql, \Closure $request): mixed
    {
        $this->db->beginTransaction();
        try {
            $this->scalar($sql . ' FOR UPDATE');
            return $request();
        } finally {
            $this->db->rollBack();
        }
    }

    public function testABusyDatabaseGives409AndKeepsWhatWasTyped(): void
    {
        $amenity = $this->amenityId('Barbecue');
        $apartment = $this->apartmentForm();
        $update = $this->amenityForm('amenity_update', $amenity);
        $before = $this->snapshot();

        $cases = [
            'apartment' => ['SELECT id FROM {{apartments}} WHERE id = ' . $this->apartmentId(), fn () => $this->sendForm($apartment, ['name' => 'In attesa']), 'value="In attesa"'],
            'amenity' => ["SELECT id FROM {{amenities}} WHERE id = $amenity", fn () => $this->sendForm($update, ['name_it' => 'In attesa']), 'value="In attesa"'],
        ];
        foreach ($cases as $name => [$lock, $request, $typed]) {
            $response = $this->whileLocked($lock, $request);
            self::assertSame(409, $response->status, $name);
            self::assertStringContainsString('Il sistema è occupato', $response->body, $name);
            self::assertStringContainsString($typed, $response->body, $name);
        }
        $this->assertDatabaseUnchanged($before, 'nothing saved while busy');
    }

    public function testABusyDatabaseOnAMoveOrADeletionGivesAMessage(): void
    {
        $amenity = $this->amenityId('Barbecue');
        $up = $this->amenityForm('amenity_up', $amenity);
        $delete = $this->amenityForm('amenity_delete', $amenity);
        $before = $this->snapshot();

        foreach (['up' => $up, 'delete' => $delete] as $name => $form) {
            $response = $this->whileLocked("SELECT id FROM {{amenities}} WHERE id = $amenity", fn () => $this->sendForm($form));
            self::assertSame(303, $response->status, $name);
            self::assertStringContainsString('Il sistema è occupato', $this->follow($response)->body, $name);
        }
        $this->assertDatabaseUnchanged($before, 'nothing done while busy');
    }
}
