<?php

declare(strict_types=1);

namespace LaVolta\Service;

use LaVolta\Database\TransactionRunner;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\ConflictException;
use LaVolta\Domain\GuestCounts;
use LaVolta\Domain\PriceQuote;
use LaVolta\Domain\PriceQuoter;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\StateException;
use LaVolta\Domain\StayDates;
use LaVolta\Domain\ValidationException;
use LaVolta\Domain\WarningsException;
use LaVolta\Repository\ApartmentRepository;
use LaVolta\Repository\AvailabilityRepository;
use LaVolta\Repository\BookingRepository;
use LaVolta\Repository\OutboxRepository;
use LaVolta\Repository\PricingRepository;
use LaVolta\Support\AuditLog;
use LaVolta\Site\SiteSettings;
use LaVolta\Support\Logger;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;

/**
 * Every write that can change the occupation of an apartment goes through this class.
 *
 * Concurrency (decision P6): each such operation runs in a READ COMMITTED transaction
 * and starts with `SELECT ... FOR UPDATE` on the apartment row, which serialises all
 * writers of that apartment. The overlap check is repeated under that lock, so two
 * confirmed bookings (or a booking and a block) can never share a night. Each
 * transaction takes that one lock first, so there is no lock-ordering deadlock.
 *
 * Only confirmed bookings and blocks occupy dates; pending requests never do.
 */
final class BookingService
{
    /** `website` is reserved for approved public requests. */
    public const MANUAL_ORIGINS = ['phone', 'email', 'agency', 'novasol', 'other'];

    private const MYSQL_DUPLICATE_ENTRY = 1062;
    public const PHONE_PATTERN = '/^\+?[0-9][0-9\s().\-]{4,39}$/';
    private const REFERENCE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private ApartmentRepository $apartments;
    private AvailabilityRepository $availability;
    private BookingRepository $bookings;
    private AuditLog $audit;
    private PriceQuoter $quoter;
    private TransactionRunner $tx;
    private OutboxRepository $outbox;
    /** @var (callable(list<int>): void)|null */
    private $afterCommit = null;
    private ?Logger $logger = null;
    /** @var callable(): string */
    private $today;

    /** @param (callable(): string)|null $today returns today's date as "YYYY-MM-DD" in the business time zone */
    public function __construct(private PDO $db, ?PriceQuoter $quoter = null, ?callable $today = null)
    {
        $this->apartments = new ApartmentRepository($db);
        $this->availability = new AvailabilityRepository($db);
        $this->bookings = new BookingRepository($db);
        $this->audit = new AuditLog($db);
        $this->quoter = $quoter ?? new ConfiguredPriceQuoter(new PricingRepository($db));
        $this->tx = new TransactionRunner($db);
        $this->outbox = new OutboxRepository($db);
        $this->today = $today ?? static fn (): string => \LaVolta\Support\BusinessDay::today();
    }

    /**
     * Registers what to do after a transaction that queued e-mails has COMMITTED. The hook receives
     * the outbox ids and runs outside any transaction; whatever it does or throws can never undo or
     * block the state change (exceptions are caught here and only logged).
     *
     * @param callable(list<int>): void $hook
     */
    public function afterCommit(callable $hook, ?Logger $logger = null): void
    {
        $this->afterCommit = $hook;
        $this->logger = $logger;
    }

    /** Where problems that must not interrupt a booking (queueing, notifications) are reported. */
    public function useLogger(Logger $logger): void
    {
        $this->logger = $logger;
    }

    /** @param list<int> $outboxIds */
    private function runAfterCommit(array $outboxIds): void
    {
        if ($this->afterCommit === null || $outboxIds === []) {
            return;
        }
        try {
            ($this->afterCommit)($outboxIds);
        } catch (\Throwable $e) {
            $this->logger?->error('After-commit hook failed', ['exception' => $e::class]);
        }
    }

    /**
     * Queues an e-mail INSIDE the business transaction. A broken or missing outbox (for example a
     * migration not yet applied on the server) must never block or undo a booking: the failure is
     * logged and the state change goes ahead, only the e-mail is missing.
     *
     * @param list<int> $ids
     */
    private function queueMail(array &$ids, string $type, ?int $requestId, ?int $bookingId, string $locale): void
    {
        try {
            $ids[] = $this->outbox->enqueue($type, $requestId, $bookingId, $locale);
        } catch (\PDOException $e) {
            $this->logger?->error('E-mail could not be queued; the change itself is saved', ['type' => $type, 'sqlstate' => (string) $e->getCode()]);
            if ($this->logger === null) {
                error_log('E-mail could not be queued (' . $type . '); the change itself is saved');
            }
        }
    }

    // === Public request =====================================================

    /**
     * Stores a public request as `pending`. Dates already unavailable are refused up front;
     * the binding check happens when the admin confirms.
     *
     * An optional `submission_key` (64 hex characters, built by the public form from its token and the
     * data sent) makes the call idempotent: sending the same key again stores nothing and queues no
     * e-mail, and returns the request stored the first time with `duplicate` set to true.
     *
     * @param array<string, mixed> $input
     * @return array{id: int, reference: string, duplicate: bool}
     * @throws ValidationException|ConflictException|StateException
     */
    public function createRequest(array $input): array
    {
        ['stay' => $stay, 'guests' => $guests, 'apartmentId' => $apartmentId, 'quote' => $quote,
         'firstName' => $firstName, 'lastName' => $lastName, 'email' => $email, 'phone' => $phone,
         'notes' => $notes, 'locale' => $locale, 'extra' => $extra] = $this->prepareRequest($input);

        $submissionKey = self::str($input, 'submission_key');
        $submissionKey = preg_match('/^[0-9a-f]{64}\z/', $submissionKey) === 1 ? $submissionKey : null;

        $outboxIds = [];
        try {
            $result = $this->storeRequest($outboxIds, $submissionKey, $apartmentId, $stay, $guests, $firstName, $lastName, $email, $phone, $notes, $locale, $quote, $extra);
        } catch (PDOException $e) {
            // Two identical submissions at the same moment: the second one loses the race on the unique
            // key. Its transaction is already rolled back; it answers with the request of the winner.
            $existing = $submissionKey === null || !self::isSubmissionKeyDuplicate($e) ? null : $this->bookings->requestBySubmissionKey($submissionKey);
            if ($existing === null) {
                throw $e;
            }
            return $existing + ['duplicate' => true];
        }

        $this->runAfterCommit($outboxIds); // after the commit, outside the transaction
        return $result;
    }

    private static function isSubmissionKeyDuplicate(PDOException $e): bool
    {
        return ($e->errorInfo[1] ?? 0) === self::MYSQL_DUPLICATE_ENTRY && str_contains($e->getMessage(), 'submission_key');
    }

    /**
     * @param list<int> $outboxIds filled with the queued e-mails
     * @return array{id: int, reference: string, duplicate: bool}
     */
    private function storeRequest(
        array &$outboxIds,
        ?string $submissionKey,
        int $apartmentId,
        StayDates $stay,
        GuestCounts $guests,
        string $firstName,
        string $lastName,
        string $email,
        string $phone,
        string $notes,
        string $locale,
        PriceQuote $quote,
        array $extra,
    ): array {
        return $this->transactional(function () use (&$outboxIds, $submissionKey, $apartmentId, $stay, $guests, $firstName, $lastName, $email, $phone, $notes, $locale, $quote, $extra): array {
            if ($submissionKey !== null && ($existing = $this->bookings->requestBySubmissionKey($submissionKey)) !== null) {
                return $existing + ['duplicate' => true];
            }
            $row = [
                'submission_key' => $submissionKey,
                'apartment_id' => $apartmentId,
                'check_in' => $stay->checkIn,
                'check_out' => $stay->checkOut,
                'adults' => $guests->adults,
                'children' => $guests->children,
                'pets' => $guests->pets,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'phone' => $phone,
                'notes' => $notes === '' ? null : $notes,
                'locale' => $locale,
                ...$extra,
                'quoted_total_cents' => $quote->totalCents,
                // Snapshot of the calculation (also when no total could be computed, to say why).
                'price_breakdown' => json_encode($quote->toSnapshot() + ['quoted_at' => gmdate('Y-m-d\TH:i:s\Z')], JSON_UNESCAPED_UNICODE),
            ];

            for ($attempt = 0; ; $attempt++) {
                $row['reference'] = self::newReference();
                try {
                    $id = $this->bookings->insertRequest($row);
                    break;
                } catch (PDOException $e) {
                    // Only a clash on the random reference is retried; a clash on the submission key is final.
                    if (($e->errorInfo[1] ?? 0) !== self::MYSQL_DUPLICATE_ENTRY || self::isSubmissionKeyDuplicate($e) || $attempt >= 4) {
                        throw $e;
                    }
                }
            }

            // No personal data in the audit trail.
            $this->audit->record('booking_request', $id, 'created', 'Richiesta ' . $row['reference'] . ' ricevuta', null, [
                'status' => 'pending',
                'apartment_id' => $apartmentId,
                'check_in' => $stay->checkIn,
                'check_out' => $stay->checkOut,
                'adults' => $guests->adults,
                'children' => $guests->children,
                'pets' => $guests->pets,
            ]);

            // The notification is queued with the request: a plain INSERT, no SMTP involved.
            $this->queueMail($outboxIds, 'new_request_admin', $id, null, $locale);

            return ['id' => $id, 'reference' => $row['reference'], 'duplicate' => false];
        });
    }

    /**
     * Runs every check of a public request and the price calculation WITHOUT writing anything:
     * what the guest sees in the summary is computed by exactly the same code that stores the request.
     *
     * @param array<string, mixed> $input
     * @return array{stay: StayDates, guests: GuestCounts, apartment: array<string, mixed>, quote: PriceQuote}
     * @throws ValidationException|ConflictException|StateException
     */
    public function previewRequest(array $input): array
    {
        $p = $this->prepareRequest($input);
        return ['stay' => $p['stay'], 'guests' => $p['guests'], 'apartment' => $p['apartment'], 'quote' => $p['quote']];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws ValidationException|ConflictException|StateException
     */
    private function prepareRequest(array $input): array
    {
        $errors = [];
        $context = [];
        $stay = $guests = null;

        try {
            $stay = StayDates::fromStrings(self::str($input, 'check_in'), self::str($input, 'check_out'));
            $stay->assertBookableFromPublic(($this->today)(), SiteSettings::fromDatabase($this->db)->minNoticeDays());
        } catch (ValidationException $e) {
            $errors += $e->errors();
            $context = $e->context();
        }
        try {
            $guests = GuestCounts::from($input['adults'] ?? null, $input['children'] ?? 0, $input['pets'] ?? 0);
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }

        $firstName = trim(self::str($input, 'first_name'));
        $lastName = trim(self::str($input, 'last_name'));
        $email = trim(self::str($input, 'email'));
        $phone = trim(self::str($input, 'phone'));
        $notes = trim(self::str($input, 'notes'));
        $locale = self::str($input, 'locale') ?: 'it';

        if (!self::lengthBetween($firstName, 1, 100)) {
            $errors['first_name'] = 'invalid_first_name';
        }
        if (!self::lengthBetween($lastName, 1, 100)) {
            $errors['last_name'] = 'invalid_last_name';
        }
        $city = trim(self::str($input, 'city'));
        $country = trim(self::str($input, 'country'));
        $childrenAges = trim(self::str($input, 'children_ages'));
        foreach (['city' => [$city, 100, 'invalid_city'], 'country' => [$country, 100, 'invalid_country'], 'children_ages' => [$childrenAges, 80, 'invalid_children_ages']] as $field => [$value, $max, $code]) {
            if (mb_strlen($value) > $max) {
                $errors[$field] = $code;
            }
        }
        if (!self::isValidEmail($email)) {
            $errors['email'] = 'invalid_email';
        }
        if (!preg_match(self::PHONE_PATTERN, $phone)) {
            $errors['phone'] = 'invalid_phone';
        }
        if (mb_strlen($notes) > 2000) {
            $errors['notes'] = 'notes_too_long';
        }
        if (!in_array($locale, ['it', 'en'], true)) {
            $errors['locale'] = 'invalid_locale';
        }
        if (filter_var($input['privacy_accepted'] ?? false, FILTER_VALIDATE_BOOLEAN) !== true) {
            $errors['privacy_accepted'] = 'privacy_required';
        }

        $apartmentId = self::intOrNull($input['apartment_id'] ?? null);
        if ($apartmentId === null) {
            $errors['apartment_id'] = 'invalid_apartment';
        }
        if ($errors !== []) {
            throw new ValidationException($errors, $context);
        }

        $apartment = $this->apartments->find($apartmentId);
        if ($apartment === null || !(int) $apartment['is_active'] || !(int) $apartment['accepts_online_requests']) {
            throw new StateException('apartment_not_bookable');
        }
        if ($guests->exceedsCapacity(self::intOrNull($apartment['max_guests']))) {
            throw new ValidationException(['guests' => 'over_capacity']);
        }

        $minGuests = self::minGuests($apartment);
        if ($guests->belowMinimum($minGuests)) {
            throw new ValidationException(['guests' => 'below_min_guests'], ['min' => $minGuests, 'min_guests' => $minGuests]);
        }

        $maxChildren = self::intOrNull($apartment['max_children']);
        if ($maxChildren !== null && $guests->children > $maxChildren) {
            throw new ValidationException(['children' => 'too_many_children'], ['max_children' => $maxChildren]);
        }
        $maxPets = self::intOrNull($apartment['max_pets']);
        if ($maxPets !== null && $guests->pets > $maxPets) {
            throw new ValidationException(['pets' => $maxPets === 0 ? 'pets_not_allowed' : 'too_many_pets'], ['max_pets' => $maxPets]);
        }

        $conflicts = $this->availability->conflicts($apartmentId, $stay);
        if ($conflicts !== []) {
            throw new ConflictException($conflicts);
        }

        // The price is always computed here; nothing sent by the browser is trusted or even read.
        $quote = $this->quoter->quote($apartmentId, $stay, $guests);
        foreach ($quote->blockingIssues() as $issue) {
            if ($issue['code'] === 'below_min_nights') {
                throw new ValidationException(['check_out' => 'below_minimum_stay'], ['min_nights' => $issue['min_nights']]);
            }
        }

        return [
            'stay' => $stay, 'guests' => $guests, 'apartmentId' => $apartmentId, 'apartment' => $apartment, 'quote' => $quote,
            'firstName' => $firstName, 'lastName' => $lastName, 'email' => $email, 'phone' => $phone,
            'notes' => $notes, 'locale' => $locale,
            'extra' => [
                'city' => $city === '' ? null : $city,
                'country' => $country === '' ? null : $country,
                'children_ages' => $childrenAges === '' || $guests->children === 0 ? null : $childrenAges,
            ],
        ];
    }

    // === Admin: request decisions ===========================================

    /**
     * Turns a pending request into a confirmed booking.
     *
     * @return array{booking_id: int}
     * @throws StateException|ConflictException|BusyException
     */
    public function confirmRequest(int $requestId): array
    {
        $request = $this->bookings->request($requestId) ?? throw new StateException('request_not_found');
        $apartmentId = (int) $request['apartment_id'];

        $outboxIds = [];
        $result = $this->withApartmentLock($apartmentId, function () use (&$outboxIds, $requestId, $apartmentId): array {
            // Re-read under the lock: another admin action may have decided it meanwhile.
            $request = $this->bookings->request($requestId, true) ?? throw new StateException('request_not_found');
            if ($request['status'] !== 'pending') {
                throw new StateException('request_not_pending');
            }
            // A request whose arrival day has passed is "expired" (prompt 23): it can only be rejected.
            if ((string) $request['check_in'] < ($this->today)()) {
                throw new StateException('request_expired');
            }

            $stay = StayDates::fromStrings((string) $request['check_in'], (string) $request['check_out'], 36500);
            $this->assertFree($apartmentId, $stay);

            $bookingId = $this->bookings->insertBooking([
                'apartment_id' => $apartmentId,
                'booking_request_id' => $requestId,
                'origin' => 'website',
                'check_in' => $stay->checkIn,
                'check_out' => $stay->checkOut,
                'adults' => $request['adults'],
                'children' => $request['children'],
                'pets' => $request['pets'],
                'guest_name' => trim($request['first_name'] . ' ' . $request['last_name']),
                'email' => $request['email'],
                'phone' => $request['phone'],
                'total_cents' => $request['quoted_total_cents'],
                'notes' => $request['notes'],
            ]);
            $this->bookings->setRequestStatus($requestId, 'confirmed', true);

            $this->audit->record('booking_request', $requestId, 'status_changed', 'Richiesta pending → confirmed',
                ['status' => 'pending'], ['status' => 'confirmed', 'booking_id' => $bookingId]);
            $this->audit->record('booking', $bookingId, 'created', 'Prenotazione creata da richiesta', null, [
                'status' => 'confirmed', 'origin' => 'website', 'apartment_id' => $apartmentId,
                'check_in' => $stay->checkIn, 'check_out' => $stay->checkOut, 'booking_request_id' => $requestId,
            ]);

            $this->queueMail($outboxIds, 'request_confirmed', $requestId, $bookingId, (string) $request['locale']);

            return ['booking_id' => $bookingId];
        });

        $this->runAfterCommit($outboxIds);
        return $result;
    }

    /**
     * @throws StateException|BusyException
     */
    public function rejectRequest(int $requestId): void
    {
        // Rejecting never changes occupation, so it needs only the request row lock.
        $outboxIds = [];
        $this->transactional(function () use (&$outboxIds, $requestId): void {
            $request = $this->bookings->request($requestId, true) ?? throw new StateException('request_not_found');
            if ($request['status'] !== 'pending') {
                throw new StateException('request_not_pending');
            }
            $this->bookings->setRequestStatus($requestId, 'rejected', true);
            $this->audit->record('booking_request', $requestId, 'status_changed', 'Richiesta pending → rejected',
                ['status' => 'pending'], ['status' => 'rejected']);
            $this->queueMail($outboxIds, 'request_rejected', $requestId, null, (string) $request['locale']);
        });

        $this->runAfterCommit($outboxIds);
    }

    // === Admin: manual bookings, cancellation, blocks ======================

    /**
     * Records a confirmed booking received through another channel.
     *
     * Fewer people than the minimum of the apartment is only a WARNING here (prompt 23, D4 = A): the manager may make exceptions,
     * so the booking is saved only when $confirmWarnings is true.
     *
     * @param array<string, mixed> $input
     * @return int booking id
     * @throws ValidationException|ConflictException|StateException|BusyException|WarningsException
     */
    public function createManualBooking(array $input, bool $confirmWarnings = false): int
    {
        $errors = [];
        $stay = $guests = null;

        try {
            $stay = StayDates::fromStrings(self::str($input, 'check_in'), self::str($input, 'check_out'));
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }
        try {
            $guests = GuestCounts::from($input['adults'] ?? 1, $input['children'] ?? 0, $input['pets'] ?? 0);
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }

        $origin = self::str($input, 'origin');
        $guestName = trim(self::str($input, 'guest_name'));
        $email = trim(self::str($input, 'email'));
        $phone = trim(self::str($input, 'phone'));
        $notes = trim(self::str($input, 'notes'));
        $total = $input['total_cents'] ?? null;

        if (!in_array($origin, self::MANUAL_ORIGINS, true)) {
            $errors['origin'] = 'invalid_origin';
        }
        if (!self::lengthBetween($guestName, 1, 200)) {
            $errors['guest_name'] = 'invalid_guest_name';
        }
        if ($email !== '' && !self::isValidEmail($email)) {
            $errors['email'] = 'invalid_email';
        }
        if (mb_strlen($phone) > 40) {
            $errors['phone'] = 'invalid_phone';
        }
        if (mb_strlen($notes) > 2000) {
            $errors['notes'] = 'notes_too_long';
        }
        if ($total !== null && $total !== '' && (self::intOrNull($total) === null || (int) $total < 0 || (int) $total > 100_000_000)) {
            $errors['total_cents'] = 'invalid_total';
        }
        $apartmentId = self::intOrNull($input['apartment_id'] ?? null);
        if ($apartmentId === null) {
            $errors['apartment_id'] = 'invalid_apartment';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $this->withApartmentLock($apartmentId, function (array $apartment) use ($apartmentId, $stay, $guests, $origin, $guestName, $email, $phone, $notes, $total, $confirmWarnings): int {
            if ($guests->exceedsCapacity(self::intOrNull($apartment['max_guests']))) {
                throw new ValidationException(['guests' => 'over_capacity']);
            }
            $this->assertFree($apartmentId, $stay);
            $minGuests = self::minGuests($apartment);
            if (!$confirmWarnings && $guests->belowMinimum($minGuests)) {
                throw new WarningsException(['guests' => 'below_min_guests'], ['min' => $minGuests, 'min_guests' => $minGuests]);
            }

            $bookingId = $this->bookings->insertBooking([
                'apartment_id' => $apartmentId,
                'booking_request_id' => null,
                'origin' => $origin,
                'check_in' => $stay->checkIn,
                'check_out' => $stay->checkOut,
                'adults' => $guests->adults,
                'children' => $guests->children,
                'pets' => $guests->pets,
                'guest_name' => $guestName,
                'email' => $email === '' ? null : $email,
                'phone' => $phone === '' ? null : $phone,
                'total_cents' => ($total === null || $total === '') ? null : (int) $total,
                'notes' => $notes === '' ? null : $notes,
            ]);
            $this->audit->record('booking', $bookingId, 'created', 'Prenotazione manuale (' . $origin . ')', null, [
                'status' => 'confirmed', 'origin' => $origin, 'apartment_id' => $apartmentId,
                'check_in' => $stay->checkIn, 'check_out' => $stay->checkOut,
            ]);
            return $bookingId;
        });
    }

    /**
     * What the price list gives for a stay and a group, to suggest the total of a manual booking (prompt 23, D13). Writes nothing and
     * checks nothing but the dates and the numbers: the manager decides the amount.
     *
     * @param array<string, mixed> $input apartment_id, check_in, check_out, adults, children, pets
     * @throws ValidationException|StateException
     */
    public function suggestedQuote(array $input): PriceQuote
    {
        $errors = [];
        $stay = $guests = null;
        try {
            $stay = StayDates::fromStrings(self::str($input, 'check_in'), self::str($input, 'check_out'));
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }
        try {
            $guests = GuestCounts::from($input['adults'] ?? 1, $input['children'] ?? 0, $input['pets'] ?? 0);
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }
        $apartmentId = self::intOrNull($input['apartment_id'] ?? null);
        if ($apartmentId === null) {
            $errors['apartment_id'] = 'invalid_apartment';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        if ($this->apartments->find($apartmentId) === null) {
            throw new StateException('apartment_not_found');
        }
        return $this->quoter->quote($apartmentId, $stay, $guests);
    }

    /**
     * Changes a confirmed booking: dates, guests, total and the guest's details (prompt 23, D13). Same transaction and same lock
     * as the confirmation, and the availability is checked AGAIN without counting the booking itself. A cancelled booking cannot be
     * modified. The request it came from stays as it was (the record of what the guest asked and saw); no e-mail is sent. The
     * history keeps old and new dates, numbers and total, never the free text of names, e-mails, phones and notes.
     *
     * @param array<string, mixed> $input check_in, check_out, adults, children, pets, guest_name, email, phone, total_cents, notes
     * @param int $expectedVersion the row_version the form was opened on
     * @throws ValidationException|ConflictException|StateException|BusyException|StaleVersionException|WarningsException
     */
    public function updateBooking(int $bookingId, array $input, int $expectedVersion, bool $confirmWarnings = false): void
    {
        $existing = $this->bookings->booking($bookingId) ?? throw new StateException('booking_not_found');

        [$errors, $stay, $guests, $guestName, $email, $phone, $notes, $total] = $this->validatedBookingFields($input);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->withApartmentLock((int) $existing['apartment_id'], function (array $apartment) use ($bookingId, $expectedVersion, $confirmWarnings, $stay, $guests, $guestName, $email, $phone, $notes, $total): void {
            $old = $this->bookings->booking($bookingId, true) ?? throw new StateException('booking_not_found');
            if ($old['status'] !== 'confirmed') {
                throw new StateException('booking_not_confirmed');
            }
            if ((int) $old['row_version'] !== $expectedVersion) {
                throw new StaleVersionException();
            }
            if ($guests->exceedsCapacity(self::intOrNull($apartment['max_guests']))) {
                throw new ValidationException(['guests' => 'over_capacity']);
            }
            $conflicts = $this->availability->conflicts((int) $apartment['id'], $stay, true, $bookingId);
            if ($conflicts !== []) {
                throw new ConflictException($conflicts);
            }
            $minGuests = self::minGuests($apartment);
            // Only a CHANGE of the group is warned about: a booking already below the minimum is not nagged for an unrelated edit.
            $groupChanged = (int) $old['adults'] !== $guests->adults || (int) $old['children'] !== $guests->children;
            if (!$confirmWarnings && $groupChanged && $guests->belowMinimum($minGuests)) {
                throw new WarningsException(['guests' => 'below_min_guests'], ['min' => $minGuests, 'min_guests' => $minGuests]);
            }

            $new = [
                'check_in' => $stay->checkIn, 'check_out' => $stay->checkOut, 'adults' => $guests->adults, 'children' => $guests->children, 'pets' => $guests->pets,
                'guest_name' => $guestName, 'email' => $email === '' ? null : $email, 'phone' => $phone === '' ? null : $phone,
                'total_cents' => ($total === null || $total === '') ? null : (int) $total, 'notes' => $notes === '' ? null : $notes,
            ];
            $before = ['check_in' => (string) $old['check_in'], 'check_out' => (string) $old['check_out'], 'adults' => (int) $old['adults'], 'children' => (int) $old['children'], 'pets' => (int) $old['pets'],
                'total_cents' => $old['total_cents'] === null ? null : (int) $old['total_cents']];
            $after = ['check_in' => $new['check_in'], 'check_out' => $new['check_out'], 'adults' => $new['adults'], 'children' => $new['children'], 'pets' => $new['pets'], 'total_cents' => $new['total_cents']];
            $oldPrivate = ['guest_name' => (string) $old['guest_name'], 'email' => $old['email'], 'phone' => $old['phone'], 'notes' => $old['notes']];
            $newPrivate = ['guest_name' => $new['guest_name'], 'email' => $new['email'], 'phone' => $new['phone'], 'notes' => $new['notes']];

            $oldValues = [];
            $newValues = [];
            foreach ($after as $field => $value) {
                if ($before[$field] !== $value) {
                    $oldValues[$field] = $before[$field];
                    $newValues[$field] = $value;
                }
            }
            $changedPrivate = array_keys(array_filter($newPrivate, static fn (mixed $v, string $k): bool => $oldPrivate[$k] !== $v, ARRAY_FILTER_USE_BOTH));
            if ($oldValues === [] && $changedPrivate === []) {
                return; // nothing to save: no new version, no history entry
            }

            $this->bookings->updateBooking($bookingId, $new);
            if ($changedPrivate !== []) {
                $newValues['details_changed'] = $changedPrivate; // which fields, never their content
            }
            $this->audit->record('booking', $bookingId, 'updated', 'Prenotazione modificata', $oldValues, $newValues);
        });
    }

    /**
     * Brings back a booking that was cancelled by mistake: only when its dates are still free (the same check, in the same
     * transaction and under the same lock, as a confirmation), and the request it came from goes back to confirmed.
     *
     * @throws StateException|ConflictException|BusyException
     */
    public function restoreBooking(int $bookingId): void
    {
        $booking = $this->bookings->booking($bookingId) ?? throw new StateException('booking_not_found');

        $this->withApartmentLock((int) $booking['apartment_id'], function () use ($bookingId, $booking): void {
            $locked = $this->bookings->booking($bookingId, true) ?? throw new StateException('booking_not_found');
            if ($locked['status'] !== 'cancelled') {
                throw new StateException('booking_not_cancelled');
            }
            $this->assertFree((int) $booking['apartment_id'], StayDates::fromStrings((string) $locked['check_in'], (string) $locked['check_out'], 36500));

            $this->bookings->markBookingRestored($bookingId);
            if ($locked['booking_request_id'] !== null) {
                $request = $this->bookings->request((int) $locked['booking_request_id'], true);
                if ($request !== null && $request['status'] === 'cancelled') {
                    $this->bookings->setRequestStatus((int) $request['id'], 'confirmed', false);
                    $this->audit->record('booking_request', (int) $request['id'], 'status_changed', 'Richiesta cancelled → confirmed', ['status' => 'cancelled'], ['status' => 'confirmed']);
                }
            }
            $this->audit->record('booking', $bookingId, 'status_changed', 'Prenotazione cancelled → confirmed (ripristinata)', ['status' => 'cancelled'], ['status' => 'confirmed']);
        });
    }

    /**
     * Closes the same dates on EVERY active apartment in one action (a seasonal closure). All or nothing: if a confirmed booking is
     * in the way on any apartment nothing is created and the apartments in conflict are listed. The apartments are locked in order
     * (every other operation locks one), so there is no deadlock.
     *
     * @return list<int> the ids of the blocks created, in apartment order
     * @throws ValidationException|ConflictException|BusyException
     */
    public function createBlockForAll(string $startDate, string $endDate, ?string $reason = null): array
    {
        $stay = StayDates::fromStrings($startDate, $endDate, StayDates::MAX_NIGHTS_BLOCK);
        $reason = $reason === null ? null : trim($reason);
        if ($reason !== null && mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'reason_too_long']);
        }
        $reason = $reason === '' ? null : $reason;

        return $this->transactional(function () use ($stay, $reason): array {
            $apartments = $this->db->query('SELECT id, name FROM {{apartments}} WHERE is_active = 1 ORDER BY id FOR UPDATE')->fetchAll();
            $conflicts = [];
            foreach ($apartments as $apartment) {
                foreach ($this->availability->conflicts((int) $apartment['id'], $stay, includeBlocks: false) as $conflict) {
                    $conflicts[] = $conflict + ['apartment_name' => (string) $apartment['name']];
                }
            }
            if ($conflicts !== []) {
                throw new ConflictException($conflicts);
            }
            $ids = [];
            foreach ($apartments as $apartment) {
                $id = $this->bookings->insertBlock((int) $apartment['id'], $stay->checkIn, $stay->checkOut, $reason);
                $this->audit->record('availability_block', $id, 'created', 'Blocco disponibilità creato (tutti gli appartamenti)', null, [
                    'apartment_id' => (int) $apartment['id'], 'start_date' => $stay->checkIn, 'end_date' => $stay->checkOut, 'reason_present' => $reason !== null,
                ]);
                $ids[] = $id;
            }
            return $ids;
        });
    }

    /**
     * Cancels a confirmed booking; its dates become available again. The cancellation
     * email is only a draft (Phase 4) and is never sent here.
     *
     * @throws StateException|ValidationException|BusyException
     */
    public function cancelBooking(int $bookingId, ?string $reason = null): void
    {
        $reason = $reason === null ? null : trim($reason);
        if ($reason !== null && mb_strlen($reason) > 1000) {
            throw new ValidationException(['reason' => 'reason_too_long']);
        }
        $reason = $reason === '' ? null : $reason;

        $booking = $this->bookings->booking($bookingId) ?? throw new StateException('booking_not_found');

        $this->withApartmentLock((int) $booking['apartment_id'], function () use ($bookingId, $reason): void {
            $booking = $this->bookings->booking($bookingId, true) ?? throw new StateException('booking_not_found');
            if ($booking['status'] !== 'confirmed') {
                throw new StateException('booking_not_confirmed');
            }

            $this->bookings->markBookingCancelled($bookingId, $reason);

            if ($booking['booking_request_id'] !== null) {
                $request = $this->bookings->request((int) $booking['booking_request_id'], true);
                if ($request !== null && $request['status'] === 'confirmed') {
                    $this->bookings->setRequestStatus((int) $request['id'], 'cancelled', false);
                    $this->audit->record('booking_request', (int) $request['id'], 'status_changed', 'Richiesta confirmed → cancelled',
                        ['status' => 'confirmed'], ['status' => 'cancelled']);
                }
            }

            $this->audit->record('booking', $bookingId, 'status_changed', 'Prenotazione confirmed → cancelled',
                // The reason itself stays on the booking (and goes with it when the guest is anonymised):
                // the history only records that one was written, never free text.
                ['status' => 'confirmed'], ['status' => 'cancelled', 'reason_present' => $reason !== null]);
        });
    }

    /**
     * Closes dates for an apartment. Refused when a confirmed booking is in the way;
     * overlapping blocks are harmless and allowed.
     *
     * @return int block id
     * @throws ValidationException|ConflictException|StateException|BusyException
     */
    public function createBlock(int $apartmentId, string $startDate, string $endDate, ?string $reason = null): int
    {
        $stay = StayDates::fromStrings($startDate, $endDate, StayDates::MAX_NIGHTS_BLOCK);
        $reason = $reason === null ? null : trim($reason);
        if ($reason !== null && mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'reason_too_long']);
        }
        $reason = $reason === '' ? null : $reason;

        return $this->withApartmentLock($apartmentId, function () use ($apartmentId, $stay, $reason): int {
            $this->assertFree($apartmentId, $stay, includeBlocks: false);

            $blockId = $this->bookings->insertBlock($apartmentId, $stay->checkIn, $stay->checkOut, $reason);
            $this->audit->record('availability_block', $blockId, 'created', 'Blocco disponibilità creato', null, [
                'apartment_id' => $apartmentId, 'start_date' => $stay->checkIn, 'end_date' => $stay->checkOut, 'reason_present' => $reason !== null,
            ]);
            return $blockId;
        });
    }

    /** @throws StateException|BusyException */
    public function removeBlock(int $blockId): void
    {
        $block = $this->bookings->block($blockId) ?? throw new StateException('block_not_found');

        $this->withApartmentLock((int) $block['apartment_id'], function () use ($blockId): void {
            $block = $this->bookings->block($blockId) ?? throw new StateException('block_not_found');
            $this->bookings->deleteBlock($blockId);
            $this->audit->record('availability_block', $blockId, 'deleted', 'Blocco disponibilità rimosso', [
                'apartment_id' => (int) $block['apartment_id'],
                'start_date' => (string) $block['start_date'],
                'end_date' => (string) $block['end_date'],
                'reason_present' => $block['reason'] !== null && $block['reason'] !== '',
            ], null);
        });
    }

    /**
     * The booking fields shared by the manual form and the modification, validated the same way.
     *
     * @param array<string, mixed> $input
     * @return array{0: array<string, string>, 1: ?StayDates, 2: ?GuestCounts, 3: string, 4: string, 5: string, 6: string, 7: mixed}
     */
    private function validatedBookingFields(array $input): array
    {
        $errors = [];
        $stay = $guests = null;
        try {
            $stay = StayDates::fromStrings(self::str($input, 'check_in'), self::str($input, 'check_out'));
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }
        try {
            $guests = GuestCounts::from($input['adults'] ?? 1, $input['children'] ?? 0, $input['pets'] ?? 0);
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }
        $guestName = trim(self::str($input, 'guest_name'));
        $email = trim(self::str($input, 'email'));
        $phone = trim(self::str($input, 'phone'));
        $notes = trim(self::str($input, 'notes'));
        $total = $input['total_cents'] ?? null;
        if (!self::lengthBetween($guestName, 1, 200)) {
            $errors['guest_name'] = 'invalid_guest_name';
        }
        if ($email !== '' && !self::isValidEmail($email)) {
            $errors['email'] = 'invalid_email';
        }
        if (mb_strlen($phone) > 40) {
            $errors['phone'] = 'invalid_phone';
        }
        if (mb_strlen($notes) > 2000) {
            $errors['notes'] = 'notes_too_long';
        }
        if ($total !== null && $total !== '' && (self::intOrNull($total) === null || (int) $total < 0 || (int) $total > 100_000_000)) {
            $errors['total_cents'] = 'invalid_total';
        }
        return [$errors, $stay, $guests, $guestName, $email, $phone, $notes, $total];
    }

    // === Internals ==========================================================

    /**
     * Runs $fn in a transaction that first locks the apartment row. $fn receives the locked row.
     *
     * @template T
     * @param callable(array<string, mixed>): T $fn
     * @return T
     */
    private function withApartmentLock(int $apartmentId, callable $fn): mixed
    {
        return $this->transactional(function () use ($apartmentId, $fn) {
            $apartment = $this->apartments->lockForUpdate($apartmentId) ?? throw new StateException('apartment_not_found');
            return $fn($apartment);
        });
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function transactional(callable $fn): mixed
    {
        return $this->tx->run($fn);
    }

    /** @throws ConflictException */
    private function assertFree(int $apartmentId, StayDates $stay, bool $includeBlocks = true): void
    {
        $conflicts = $this->availability->conflicts($apartmentId, $stay, $includeBlocks);
        if ($conflicts !== []) {
            throw new ConflictException($conflicts);
        }
    }

    private static function newReference(): string
    {
        $reference = 'LV-';
        for ($i = 0; $i < 8; $i++) {
            $reference .= self::REFERENCE_ALPHABET[random_int(0, strlen(self::REFERENCE_ALPHABET) - 1)];
        }
        return $reference;
    }

    /** @param array<string, mixed> $input */
    private static function str(array $input, string $key): string
    {
        $value = $input[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    /** The minimum number of people of an apartment row: null when the rule is off or no number is set. @param array<string, mixed> $apartment */
    public static function minGuests(array $apartment): ?int
    {
        if ((int) ($apartment['min_guests_enabled'] ?? 0) !== 1 || $apartment['min_guests'] === null) {
            return null;
        }
        return (int) $apartment['min_guests'];
    }

    private static function intOrNull(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        return is_string($value) && preg_match('/^\d{1,10}$/', $value) ? (int) $value : null;
    }

    private static function lengthBetween(string $value, int $min, int $max): bool
    {
        $length = mb_strlen($value);
        return $length >= $min && $length <= $max;
    }

    public static function isValidEmail(string $email): bool
    {
        return $email !== '' && strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}
