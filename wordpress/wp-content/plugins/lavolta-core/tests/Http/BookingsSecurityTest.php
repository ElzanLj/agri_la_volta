<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\BookingHttpTestCase;
use LaVolta\Tests\Support\Http\Form;

/** Who may act on requests and bookings: every form of the two pages, refused in every way it can be forged. */
final class BookingsSecurityTest extends BookingHttpTestCase
{
    /**
     * Every state-changing form, each with a twin of another record, and values that would really act.
     *
     * @return array<string, array{Form, array<string, string>, ?Form}>
     */
    private function forms(): array
    {
        $first = $this->makeRequest('2027-06-10', '2027-06-15');
        $second = $this->makeRequest('2027-07-10', '2027-07-15');
        $a = $this->book('2027-08-01', '2027-08-05');
        $b = $this->book('2027-09-01', '2027-09-05');
        $c = $this->book('2027-10-01', '2027-10-05');
        $d = $this->book('2027-11-01', '2027-11-05');
        $this->service->cancelBooking($c);
        $this->service->cancelBooking($d);

        return [
            'confirm' => [$this->requestForm($first['id']), [], $this->requestForm($second['id'])],
            'reject' => [$this->requestForm($first['id'], 'reject'), [], $this->requestForm($second['id'], 'reject')],
            'create' => [$this->bookingForm('create'), $this->manualValues(), null],
            'update' => [$this->bookingForm('update', $a), ['guest_name' => 'Intruso'], $this->bookingForm('update', $b)],
            'cancel' => [$this->bookingForm('cancel', $a), ['motivo' => 'x'], $this->bookingForm('cancel', $b)],
            'restore' => [$this->bookingForm('restore', $c), [], $this->bookingForm('restore', $d)],
            'draft' => [$this->bookingForm('draft', $c), ['subject' => 'x', 'body' => 'y'], $this->bookingForm('draft', $d)],
        ];
    }

    /** @return array<string, string> */
    private function manualValues(): array
    {
        return ['apartment_id' => (string) $this->apartmentId(), 'origin' => 'phone', 'check_in' => '2027-12-01', 'check_out' => '2027-12-03', 'adults' => '2', 'guest_name' => 'Intruso'];
    }

    public function testTheNonceOfAnotherRecordOrActionIsRefused(): void
    {
        $forms = $this->forms();
        $before = $this->snapshot();

        foreach ($forms as $name => [$form, $values, $twin]) {
            $fields = $values + $form->fields;
            $wrong = ['without a nonce' => ''];
            if ($twin !== null) {
                $wrong['with the nonce of another record'] = $twin->fields['_lavolta_nonce'];
            }
            $other = $forms[$name === 'create' ? 'cancel' : 'create'][0];
            $wrong['with the nonce of another action'] = $other->fields['_lavolta_nonce'];
            foreach ($wrong as $case => $nonce) {
                self::assertSame(403, $this->admin->post($form->action, ['_lavolta_nonce' => $nonce] + $fields)->status, "$name $case");
            }
        }
        $this->assertDatabaseUnchanged($before, 'a wrong nonce must not change anything');
        self::assertSame(0, $this->countRows('email_outbox', "type <> 'new_request_admin'"));
    }

    public function testForeignOriginNonceInTheAddressAndAnonymousAreRefused(): void
    {
        $forms = $this->forms();
        $before = $this->snapshot();

        foreach ($forms as $name => [$form, $values]) {
            self::assertSame(403, $this->submit($this->admin, $form, $values, ['Origin' => 'https://evil.example'])->status, "$name from another site");

            $fields = $values + $form->fields;
            $nonce = $fields['_lavolta_nonce'];
            unset($fields['_lavolta_nonce']);
            self::assertSame(403, $this->admin->post($form->action . '&_lavolta_nonce=' . $nonce, $fields)->status, "$name nonce in the address");

            $anonymous = $this->client()->post($form->action, $values + $form->fields);
            self::assertSame(302, $anonymous->status, "$name anonymous");
            self::assertStringContainsString('/wp-login.php', (string) $anonymous->location());

            $this->admin->get($form->action . '&' . http_build_query($values + $form->fields));
        }
        $this->assertDatabaseUnchanged($before, 'none of these may change anything');
    }

    public function testAnEditorGets403OnEveryScreenAndPost(): void
    {
        $forms = $this->forms();
        $booking = (int) $this->scalar("SELECT MIN(id) FROM {{bookings}}");
        $request = (int) $this->scalar("SELECT MIN(id) FROM {{booking_requests}}");
        $editor = $this->editorClient();
        $before = $this->snapshot();

        foreach ([
            [self::REQUESTS, ''], [self::REQUESTS, "&id=$request"], [self::REQUESTS, "&id=$request&view=rifiuta"],
            [self::BOOKINGS, ''], [self::BOOKINGS, "&id=$booking"], [self::BOOKINGS, '&view=nuova'], [self::BOOKINGS, "&id=$booking&view=modifica"],
            [self::BOOKINGS, "&id=$booking&view=cancella"], [self::BOOKINGS, "&id=$booking&view=bozza"],
        ] as [$page, $query]) {
            $response = $editor->get(self::adminPath($page, $query));
            self::assertSame(403, $response->status, $page . $query);
            self::assertStringNotContainsString('Mario', $response->body);
            self::assertStringNotContainsString('lavolta-admin', $response->body);
        }
        foreach ($forms as $name => [$form, $values]) {
            self::assertSame(403, $editor->post($form->action, $values + $form->fields)->status, $name);
        }
        $this->assertDatabaseUnchanged($before, 'an editor must not change anything');
    }
}
