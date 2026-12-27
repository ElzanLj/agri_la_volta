<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\SettingsHttpTestCase;

/** The form of the settings and the simulator (which has none to send): who may use them and what a GET does. */
final class SettingsSecurityTest extends SettingsHttpTestCase
{
    public function testAPostWithoutAValidNonceOrFromElsewhereIsForbiddenAndChangesNothing(): void
    {
        $form = $this->settingsForm();
        $fields = ['email' => 'intruso@example.test'] + $form['fields'];
        $nonce = $fields['_lavolta_nonce'];
        $without = $fields;
        unset($without['_lavolta_nonce']);
        $action = $form['action'];
        $amenityNonce = $this->amenityForm('amenity_create')['fields']['_lavolta_nonce'];
        $apartmentNonce = $this->apartmentForm()['fields']['_lavolta_nonce'];
        $before = $this->snapshot();

        self::assertSame(403, $this->admin->post($action, $without)->status, 'no nonce');
        self::assertSame(403, $this->admin->post($action, ['_lavolta_nonce' => 'abcdef0123'] + $without)->status, 'wrong nonce');
        self::assertSame(403, $this->admin->post($action . '&_lavolta_nonce=' . $nonce, $without)->status, 'nonce in the address');
        self::assertSame(403, $this->admin->post($action, ['_lavolta_nonce' => $amenityNonce] + $fields)->status, 'nonce of another action');
        self::assertSame(403, $this->admin->post($action, ['_lavolta_nonce' => $apartmentNonce] + $fields)->status, 'nonce of an apartment');
        self::assertSame(403, $this->admin->post($action, $fields, ['Origin' => 'https://evil.example'])->status, 'other site');
        self::assertSame(403, $this->admin->post($action, ['lavolta_form' => 'altro'] + $fields)->status, 'unknown form');
        $this->assertDatabaseUnchanged($before, 'refused requests change nothing');
        self::assertFileDoesNotExist(self::CACHE);
    }

    public function testTheSimulatorRefusesEveryPost(): void
    {
        $nonce = $this->settingsForm()['fields']['_lavolta_nonce'];
        $before = $this->snapshot();

        foreach ([[], ['check_in' => '2027-06-10', 'check_out' => '2027-06-14'], ['lavolta_form' => 'settings_save', '_lavolta_nonce' => $nonce]] as $payload) {
            self::assertSame(403, $this->admin->post(self::adminPath(self::SIMULATOR), $payload)->status);
        }
        $this->assertDatabaseUnchanged($before, 'the simulator writes nothing');
    }

    public function testAnEditorAndAnAnonymousGet403OrTheLogin(): void
    {
        $form = $this->settingsForm(); // with the nonce of the administrator
        $editor = $this->editorClient();
        $anonymous = $this->client();
        $before = $this->snapshot();
        $search = '&check_in=2027-06-10&check_out=2027-06-14';

        foreach ([[self::SETTINGS, ''], [self::SIMULATOR, ''], [self::SIMULATOR, $search]] as [$screen, $query]) {
            $response = $editor->get(self::adminPath($screen, $query));
            self::assertSame(403, $response->status, $screen . $query);
            self::assertStringNotContainsString('lavolta-admin', $response->body);
            self::assertStringNotContainsString('Margherita', $response->body);
            self::assertSame(302, $anonymous->get(self::adminPath($screen, $query))->status, "anonymous: $screen$query");
        }
        $fields = ['email' => 'intruso@example.test'] + $form['fields'];
        self::assertSame(403, $editor->post($form['action'], $fields)->status);
        self::assertSame(403, $editor->post(self::adminPath(self::SIMULATOR), [])->status);
        foreach ([$form['action'], self::adminPath(self::SIMULATOR)] as $address) {
            $response = $anonymous->post($address, $fields);
            self::assertSame(302, $response->status, $address);
            self::assertStringContainsString('/wp-login.php', (string) $response->location());
        }
        $this->assertDatabaseUnchanged($before, 'neither may change anything');
    }

    public function testAGetNeverChangesAnything(): void
    {
        $before = $this->snapshot();

        foreach ([
            [self::SETTINGS, ''], [self::SETTINGS, '&lavolta_form=settings_save&email=intruso%40example.test'],
            [self::SIMULATOR, ''], [self::SIMULATOR, '&check_in=2027-06-10&check_out=2027-06-14&adults=2'],
            [self::SIMULATOR, '&check_in=2027-06-14&check_out=2027-06-10'],
        ] as [$screen, $query]) {
            $this->page($screen, $query);
        }
        $this->assertDatabaseUnchanged($before, 'a GET writes nothing');
    }

    public function testABusyDatabaseGives409AndKeepsWhatWasTyped(): void
    {
        $form = $this->settingsForm();
        $before = $this->snapshot();

        $this->db->beginTransaction();
        try {
            $this->scalar('SELECT id FROM {{site_settings}} WHERE id = 1 FOR UPDATE');
            $response = $this->sendForm($form, ['company_name' => 'In attesa', 'house_rules_it' => 'Regola in attesa']);
        } finally {
            $this->db->rollBack();
        }

        self::assertSame(409, $response->status);
        self::assertStringContainsString('Il sistema è occupato', $response->body);
        self::assertStringContainsString('value="In attesa"', $response->body);
        self::assertStringContainsString('>Regola in attesa</textarea>', $response->body);
        $this->assertDatabaseUnchanged($before, 'nothing saved while busy');
    }
}
