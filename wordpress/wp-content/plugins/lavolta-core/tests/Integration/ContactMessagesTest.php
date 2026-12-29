<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\Domain\ValidationException;
use LaVolta\Service\ContactMessageService;
use LaVolta\Service\PersonalDataService;
use LaVolta\Tests\Support\DatabaseTestCase;
use LaVolta\Tests\Support\InMemoryTransport;
use LaVolta\Tests\Support\MailTestHelpers;

/** A message of "Scriveteci" (SPEC §30): saved with the e-mail to the manager, books nothing, can be anonymised. */
final class ContactMessagesTest extends DatabaseTestCase
{
    use MailTestHelpers;

    private const EMAIL = 'maria.bianchi@example.test';

    protected function tearDown(): void
    {
        $this->restoreMailEnv();
        parent::tearDown();
    }

    private function messages(): ContactMessageService
    {
        return new ContactMessageService($this->db, static fn (): string => self::TODAY);
    }

    /** @param array<string, mixed> $over @return array<string, mixed> */
    private function input(array $over = []): array
    {
        return $over + [
            'first_name' => 'Maria', 'last_name' => 'Bianchi', 'email' => self::EMAIL, 'phone' => '+39 333 7654321',
            'message' => "Vorremmo fare una festa.\nSi può?", 'locale' => 'it', 'privacy_accepted' => true,
        ];
    }

    /** @param array<string, mixed> $over @return array<string, string> */
    private function errorsOf(array $over): array
    {
        try {
            $this->messages()->create($this->input($over));
        } catch (ValidationException $e) {
            return $e->errors();
        }
        self::fail('accepted: ' . json_encode($over));
    }

    private function rowsIn(string $table): int
    {
        return (int) $this->db->query("SELECT COUNT(*) FROM {{{$table}}}")->fetchColumn();
    }

    public function testItIsSavedWithTheEmailQueuedAndNothingIsBooked(): void
    {
        $result = $this->messages()->create($this->input([
            'check_in' => '2027-06-10', 'check_out' => '2027-06-14', 'adults' => '2', 'children' => '1', 'children_ages' => '5 anni',
            'apartment' => 'rosa', 'city' => 'Parma', 'country' => 'Italia',
        ]));

        self::assertMatchesRegularExpression('/^MS-[2-9A-HJ-NP-Z]{8}\z/', $result['reference']);
        self::assertFalse($result['duplicate']);
        $row = $this->db->query('SELECT * FROM {{contact_messages}}')->fetch();
        self::assertSame(['new', $this->apartmentId('rosa'), '2027-06-10', '2027-06-14', 1, '5 anni', 'Parma'],
            [$row['status'], (int) $row['apartment_id'], $row['check_in'], $row['check_out'], (int) $row['children'], $row['children_ages'], $row['city']]);
        self::assertNotNull($row['privacy_accepted_at']);
        self::assertSame(0, $this->rowsIn('booking_requests'));
        self::assertSame(0, $this->rowsIn('bookings'));
        $mail = $this->db->query('SELECT * FROM {{email_outbox}}')->fetch();
        self::assertSame(['contact_admin', (int) $result['id']], [$mail['type'], (int) $mail['contact_message_id']]);
        $audit = json_encode($this->db->query('SELECT * FROM {{audit_log}}')->fetchAll(), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('Bianchi', $audit, 'no personal data in the history');
    }

    public function testTheSameSubmissionIsStoredOnce(): void
    {
        $key = str_repeat('a', 64);
        $first = $this->messages()->create($this->input(['submission_key' => $key]));
        $second = $this->messages()->create($this->input(['submission_key' => $key]));

        self::assertTrue($second['duplicate']);
        self::assertSame($first['reference'], $second['reference']);
        self::assertSame(1, $this->rowsIn('contact_messages'));
        self::assertSame(1, $this->rowsIn('email_outbox'));
    }

    public function testInvalidDataIsRefused(): void
    {
        self::assertArrayHasKey('email', $this->errorsOf(['email' => 'no']));
        self::assertArrayHasKey('phone', $this->errorsOf(['phone' => 'abc']));
        self::assertArrayHasKey('privacy_accepted', $this->errorsOf(['privacy_accepted' => false]));
        self::assertSame('message_required', $this->errorsOf(['message' => '  '])['message'], 'without dates a message is needed');
        self::assertArrayHasKey('apartment', $this->errorsOf(['apartment' => 'nessuno']));
        self::assertNotEmpty($this->errorsOf(['check_in' => '2027-06-14', 'check_out' => '2027-06-10']));
        self::assertNotEmpty($this->errorsOf(['check_in' => '2027-06-14']), 'one date alone');
        self::assertArrayHasKey('city', $this->errorsOf(['city' => str_repeat('x', 101)]));
        self::assertSame(0, $this->rowsIn('contact_messages'));
        self::assertSame(0, $this->rowsIn('email_outbox'));
    }

    public function testMarkingAsHandledHappensOnce(): void
    {
        $id = $this->messages()->create($this->input())['id'];

        self::assertTrue($this->messages()->markHandled($id));
        self::assertFalse($this->messages()->markHandled($id));
        self::assertSame('handled', $this->db->query('SELECT status FROM {{contact_messages}}')->fetchColumn());
    }

    public function testTheEmailGoesToTheManagerWithTheGuestAsReplyAddress(): void
    {
        $this->setMailEnv();
        $transport = new InMemoryTransport();
        $this->messages()->create($this->input(['last_name' => "Bianchi\r\nBcc: x@evil.example"]));

        $this->notifications($transport)->dispatchDue();

        self::assertCount(1, $transport->sent);
        $mail = $transport->sent[0];
        self::assertSame('gestore@example.test', $mail->to);
        self::assertSame(self::EMAIL, $mail->replyTo);
        self::assertStringNotContainsString("\n", $mail->subject);
        self::assertStringContainsString('Non è una richiesta di soggiorno', $mail->body);
        self::assertStringContainsString('Vorremmo fare una festa.', $mail->body);
        self::assertStringContainsString('Appartamento: non so ancora', $mail->body);
    }

    public function testPersonalDataAreExportedAndAnonymised(): void
    {
        $id = $this->messages()->create($this->input(['city' => 'Parma']))['id'];
        $privacy = new PersonalDataService($this->db, '2030-01-01');

        $export = $privacy->export(strtoupper(self::EMAIL));
        self::assertSame('Parma', $export['messages'][0]['city']);
        self::assertCount(1, $export['emails']);

        $waiting = $privacy->erase(self::EMAIL, true);
        self::assertSame(0, $waiting['messages'], 'a message still to answer is not erased');
        self::assertNotSame([], $waiting['skipped']);

        $this->messages()->markHandled($id);
        self::assertSame(1, $privacy->erase(self::EMAIL, true)['messages']);
        $row = $this->db->query('SELECT * FROM {{contact_messages}}')->fetch();
        self::assertSame([null, null, '-'], [$row['message'], $row['city'], $row['phone']]);
        self::assertStringEndsWith('@invalid.invalid', $row['email']);
        self::assertNotNull($row['anonymised_at']);
        self::assertSame([], $privacy->export(self::EMAIL)['messages']);
    }

    public function testRetentionTakesOldHandledMessagesOnly(): void
    {
        $old = $this->messages()->create($this->input())['id'];
        $this->messages()->create($this->input(['email' => 'nuovo@example.test']));
        $this->messages()->markHandled($old);
        $this->db->exec("UPDATE {{contact_messages}} SET created_at = '2020-01-01 10:00:00'");

        $result = (new PersonalDataService($this->db, '2030-01-01'))->purgeOlderThan(12, true);

        self::assertSame(1, $result['messages']);
    }
}
