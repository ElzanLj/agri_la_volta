<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\App;
use LaVolta\Mail\CancellationDraft;
use LaVolta\Domain\ValidationException;
use LaVolta\Mail\MessageBuilder;
use LaVolta\Service\SiteSettingsService;
use LaVolta\Site\Contacts;
use LaVolta\Site\SettingsCache;
use LaVolta\Site\SiteSettings;
use LaVolta\Tests\Support\DatabaseTestCase;

/** Prompt 18, D5 and D6: the e-mails use the shared times and sign with the details of the settings. */
final class SiteSettingsMailTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        SettingsCache::delete();
        SiteSettings::forget();
    }

    /** @param array<string, string> $over */
    private function saveSettings(array $over): void
    {
        $service = new SiteSettingsService($this->db, '39');
        $service->save($over + array_fill_keys(SiteSettings::FIELDS, '') + ['notice_active' => '0'], $service->load()['version']);
    }

    private function builder(): MessageBuilder
    {
        return new MessageBuilder($this->db, App::current()->config);
    }

    /** The e-mail for a confirmed request in the given language. @return string the body */
    private function confirmationBody(string $locale): string
    {
        $request = $this->service->createRequest($this->requestInput('2027-06-10', '2027-06-15', ['locale' => $locale]));
        $this->service->confirmRequest($request['id']);
        $row = $this->row("SELECT * FROM {{email_outbox}} WHERE type = 'request_confirmed'");
        self::assertNotFalse($row);
        return $this->builder()->build($row)->body;
    }

    public function testConfirmationEndsWithTheSignatureFromTheSettings(): void
    {
        $this->saveSettings(['phone_landline' => '+39 0524 111111', 'phone_mobile' => '+39 333 1234567', 'email' => 'info@example.test']);

        $body = $this->confirmationBody('it');
        self::assertStringEndsWith("Cordiali saluti\nAgriturismo La Volta\n+39 0524 111111\n+39 333 1234567\ninfo@example.test\n", $body);
    }

    public function testEnglishConfirmationAndRejectionAreSignedToo(): void
    {
        $this->saveSettings(['phone_mobile' => '+39 333 1234567', 'email' => 'info@example.test']);

        self::assertStringEndsWith("Kind regards\nAgriturismo La Volta\n+39 333 1234567\ninfo@example.test\n", $this->confirmationBody('en'));

        $request = $this->service->createRequest($this->requestInput('2027-07-10', '2027-07-15', ['locale' => 'en']));
        $this->service->rejectRequest($request['id']);
        $row = $this->row("SELECT * FROM {{email_outbox}} WHERE type = 'request_rejected'");
        self::assertNotFalse($row);
        self::assertStringEndsWith("Kind regards\nAgriturismo La Volta\n+39 333 1234567\ninfo@example.test\n", $this->builder()->build($row)->body);
    }

    public function testWithoutSettingsTheSignatureIsJustTheName(): void
    {
        self::assertStringEndsWith("Cordiali saluti\nAgriturismo La Volta\n", $this->confirmationBody('it'));
    }

    public function testASignatureCannotInjectHeadersOrExtraLines(): void
    {
        // The form refuses such a phone number...
        try {
            $this->saveSettings(['phone_landline' => "+39 0524 111111\r\nBcc: spy@example.test"]);
            self::fail('a phone number with a line break and a header should be refused');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('phone_landline', $e->errors());
        }

        // ... and even a value that got into the database some other way is flattened to one line.
        $contacts = Contacts::fromSettings(SiteSettings::fromArray(['phone_landline' => "+39 0524 111111\r\nBcc: spy@example.test", 'email' => 'info@example.test']), App::current()->config, 'it');
        $lines = explode("\n", rtrim($contacts->signature('Agriturismo La Volta'), "\n"));
        self::assertCount(3, $lines, 'name, phone, e-mail: the injected line did not become a line of its own');
        self::assertStringNotContainsString("\r", $contacts->signature('Agriturismo La Volta'));
    }

    public function testConfirmationUsesTheSharedTimesWhenTheApartmentHasNone(): void
    {
        $this->saveSettings(['default_check_in_from' => '15:00', 'default_check_in_until' => '19:00', 'default_check_out_until' => '10:00']);

        $body = $this->confirmationBody('it');
        self::assertStringContainsString('(dalle 15:00 alle 19:00)', $body);
        self::assertStringContainsString('(entro le 10:00)', $body);
    }

    public function testTheApartmentsOwnTimesWinOverTheSharedOnes(): void
    {
        $this->saveSettings(['default_check_in_from' => '15:00', 'default_check_in_until' => '19:00', 'default_check_out_until' => '10:00']);
        $this->db->prepare("UPDATE {{apartments}} SET check_in_from = '17:00:00', check_out_until = '11:30:00' WHERE id = ?")->execute([$this->apartmentId()]);

        $body = $this->confirmationBody('it');
        self::assertStringContainsString('(dalle 17:00 alle 19:00)', $body);
        self::assertStringContainsString('(entro le 11:30)', $body);
    }

    public function testWithoutAnyTimesTheConfirmationShowsNone(): void
    {
        $body = $this->confirmationBody('it');
        self::assertStringNotContainsString('dalle', $body);
        self::assertStringNotContainsString('entro le', $body);
    }

    public function testTheCancellationDraftIsSignedAndStillEditable(): void
    {
        $booking = ['guest_name' => 'Mario Rossi', 'apartment_name' => 'Margherita', 'check_in' => '2027-06-10', 'check_out' => '2027-06-15'];
        $contacts = Contacts::fromSettings(SiteSettings::fromArray(['phone_landline' => '+39 0524 111111', 'email' => 'info@example.test']), App::current()->config, 'it');

        $signed = CancellationDraft::build($booking, 'it', $contacts->signature('Agriturismo La Volta'));
        self::assertStringEndsWith("Cordiali saluti\nAgriturismo La Volta\n+39 0524 111111\ninfo@example.test\n", $signed['body']);
        self::assertTrue(CancellationDraft::hasPlaceholder($signed['body']), 'the placeholder still has to be replaced before sending');

        $plain = CancellationDraft::build($booking, 'en');
        self::assertStringEndsWith("Kind regards\nAgriturismo La Volta\n", $plain['body']);
    }
}
