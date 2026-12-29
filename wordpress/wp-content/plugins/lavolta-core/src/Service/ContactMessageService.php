<?php

declare(strict_types=1);

namespace LaVolta\Service;

use Closure;
use LaVolta\Database\TransactionRunner;
use LaVolta\Domain\GuestCounts;
use LaVolta\Domain\StayDates;
use LaVolta\Domain\ValidationException;
use LaVolta\Repository\ApartmentRepository;
use LaVolta\Repository\ContactMessageRepository;
use LaVolta\Repository\OutboxRepository;
use LaVolta\Support\AuditLog;
use LaVolta\Support\BusinessDay;
use LaVolta\Support\Logger;
use PDO;
use PDOException;
use Throwable;

/**
 * A message from "Scriveteci" (SPEC §30): a question, or a wish for dates or an apartment that cannot be a request.
 * It books nothing and holds no date. The message is saved and the e-mail to the manager queued in one transaction;
 * sending happens after the commit and its failure loses nothing.
 */
final class ContactMessageService
{
    private const REFERENCE_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    private TransactionRunner $tx;
    private ContactMessageRepository $messages;
    /** @var ?callable(list<int>): void */
    private $afterCommit = null;
    private ?Logger $logger = null;
    private Closure $today;

    /** @param ?callable(): string $today */
    public function __construct(private PDO $db, ?callable $today = null)
    {
        $this->tx = new TransactionRunner($db);
        $this->messages = new ContactMessageRepository($db);
        $this->today = Closure::fromCallable($today ?? static fn (): string => BusinessDay::today());
    }

    /** @param callable(list<int>): void $hook */
    public function afterCommit(callable $hook, ?Logger $logger = null): void
    {
        $this->afterCommit = $hook;
        $this->logger = $logger;
    }

    /**
     * @param array<string, mixed> $input first_name, last_name, email, phone, city, country, check_in, check_out,
     *        adults, children, pets, children_ages, apartment (slug or empty), message, locale, privacy_accepted,
     *        submission_key
     * @return array{id: int, reference: string, duplicate: bool}
     * @throws ValidationException
     */
    public function create(array $input): array
    {
        $row = $this->validate($input);
        $key = is_string($input['submission_key'] ?? null) && preg_match('/^[0-9a-f]{64}\z/', $input['submission_key']) === 1 ? $input['submission_key'] : null;

        $outbox = [];
        try {
            $result = $this->tx->run(function () use ($row, $key, &$outbox): array {
                $outbox = [];
                if ($key !== null && ($existing = $this->messages->bySubmissionKey($key)) !== null) {
                    return $existing + ['duplicate' => true];
                }
                $reference = 'MS-';
                for ($i = 0; $i < 8; $i++) {
                    $reference .= self::REFERENCE_ALPHABET[random_int(0, strlen(self::REFERENCE_ALPHABET) - 1)];
                }
                $id = $this->messages->insert($row + ['reference' => $reference, 'submission_key' => $key, 'privacy_accepted_at' => gmdate('Y-m-d H:i:s')]);
                // No personal data in the history.
                (new AuditLog($this->db))->record('contact_message', $id, 'created', 'Messaggio ' . $reference . ' ricevuto', null, ['status' => 'new']);
                $outbox[] = (new OutboxRepository($this->db))->enqueue('contact_admin', null, null, (string) $row['locale'], contactMessageId: $id);
                return ['id' => $id, 'reference' => $reference, 'duplicate' => false];
            });
        } catch (PDOException $e) {
            // The same form sent twice at the same moment: the second answers with the first.
            $existing = $key === null || ($e->errorInfo[1] ?? 0) !== 1062 ? null : $this->messages->bySubmissionKey($key);
            if ($existing === null) {
                throw $e;
            }
            return $existing + ['duplicate' => true];
        }

        if ($outbox !== [] && $this->afterCommit !== null) {
            try {
                ($this->afterCommit)($outbox);
            } catch (Throwable $e) {
                $this->logger?->error('Message saved; its e-mail will be sent later', ['exception' => $e::class]);
            }
        }
        return $result;
    }

    public function markHandled(int $id): bool
    {
        return (bool) $this->tx->run(function () use ($id): bool {
            $done = $this->messages->markHandled($id);
            if ($done) {
                (new AuditLog($this->db))->record('contact_message', $id, 'updated', 'Messaggio segnato come gestito', ['status' => 'new'], ['status' => 'handled']);
            }
            return $done;
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed> columns of contact_messages
     * @throws ValidationException
     */
    private function validate(array $input): array
    {
        $text = static fn (string $name): string => trim(is_string($input[$name] ?? null) || is_int($input[$name] ?? null) ? (string) $input[$name] : '');
        $errors = [];
        $context = [];

        foreach (['first_name' => [1, 100, 'invalid_first_name'], 'last_name' => [1, 100, 'invalid_last_name']] as $name => [$min, $max, $code]) {
            if (mb_strlen($text($name)) < $min || mb_strlen($text($name)) > $max) {
                $errors[$name] = $code;
            }
        }
        $email = $text('email');
        if (!BookingService::isValidEmail($email)) {
            $errors['email'] = 'invalid_email';
        }
        if (preg_match(BookingService::PHONE_PATTERN, $text('phone')) !== 1) {
            $errors['phone'] = 'invalid_phone';
        }
        foreach (['city' => [100, 'invalid_city'], 'country' => [100, 'invalid_country'], 'children_ages' => [80, 'invalid_children_ages'], 'message' => [2000, 'notes_too_long']] as $name => [$max, $code]) {
            if (mb_strlen($text($name)) > $max) {
                $errors[$name] = $code;
            }
        }

        $checkIn = $text('check_in');
        $checkOut = $text('check_out');
        $dates = $checkIn !== '' || $checkOut !== '';
        if ($dates) {
            try {
                StayDates::fromStrings($checkIn, $checkOut)->assertBookableFromPublic(($this->today)(), 0);
            } catch (ValidationException $e) {
                $errors += $e->errors();
                $context += $e->context();
            }
        } elseif ($text('message') === '') {
            $errors['message'] = 'message_required';
        }

        $guests = null;
        try {
            $guests = GuestCounts::from($text('adults') === '' ? '2' : $text('adults'), $text('children') === '' ? '0' : $text('children'), $text('pets') === '' ? '0' : $text('pets'));
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }

        $apartmentId = null;
        $slug = $text('apartment');
        if ($slug !== '') {
            $apartment = preg_match('/^[a-z0-9-]{1,100}\z/', $slug) === 1 ? (new ApartmentRepository($this->db))->findPublicBySlug($slug, 'it') : null;
            if ($apartment === null) {
                $errors['apartment'] = 'invalid_apartment';
            } else {
                $apartmentId = (int) $apartment['id'];
            }
        }
        $locale = $text('locale') === '' ? 'it' : $text('locale');
        if (!in_array($locale, ['it', 'en'], true)) {
            $errors['locale'] = 'invalid_locale';
        }
        if (filter_var($input['privacy_accepted'] ?? false, FILTER_VALIDATE_BOOLEAN) !== true) {
            $errors['privacy_accepted'] = 'privacy_required';
        }
        if ($errors !== [] || $guests === null) {
            throw new ValidationException($errors, $context);
        }

        $optional = static fn (string $value): ?string => $value === '' ? null : $value;
        return [
            'first_name' => $text('first_name'), 'last_name' => $text('last_name'), 'email' => $email, 'phone' => $text('phone'),
            'city' => $optional($text('city')), 'country' => $optional($text('country')),
            'check_in' => $dates ? $checkIn : null, 'check_out' => $dates ? $checkOut : null,
            'adults' => $guests->adults, 'children' => $guests->children, 'pets' => $guests->pets,
            'children_ages' => $guests->children > 0 ? $optional($text('children_ages')) : null,
            'apartment_id' => $apartmentId, 'message' => $optional($text('message')), 'locale' => $locale,
        ];
    }
}
