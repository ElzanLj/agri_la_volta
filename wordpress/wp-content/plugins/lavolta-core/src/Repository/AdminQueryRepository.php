<?php

declare(strict_types=1);

namespace LaVolta\Repository;

use PDO;

/** Read-only queries behind the admin lists, calendar, audit log and exports. No writes, no business rules. */
final class AdminQueryRepository
{
    private const EXPORT_LIMIT = 20000;

    public function __construct(private PDO $db)
    {
    }

    // --- dashboard ---------------------------------------------------------

    /**
     * The small figures at the bottom of «Oggi», in one query: confirmed bookings not finished yet (departure today
     * or later, as the default view of the bookings) and closed dates with a night from today on.
     *
     * @return array{upcoming: int, blocks: int}
     */
    public function futureCounts(string $today): array
    {
        $stmt = $this->db->prepare(
            "SELECT (SELECT COUNT(*) FROM {{bookings}} WHERE status = 'confirmed' AND check_out >= ?) AS upcoming,"
            . ' (SELECT COUNT(*) FROM {{availability_blocks}} WHERE end_date > ?) AS blocks'
        );
        $stmt->execute([$today, $today]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return ['upcoming' => (int) ($row['upcoming'] ?? 0), 'blocks' => (int) ($row['blocks'] ?? 0)];
    }

    /**
     * Requests to answer, the nearest arrival first: pending and arrival not passed (the expired ones are counted
     * apart, see expiredPendingCount()).
     *
     * @return list<array<string, mixed>>
     */
    public function pendingRequestsByArrival(string $today, int $limit): array
    {
        return $this->all(
            "SELECT r.id, r.reference, r.check_in, r.check_out, r.adults, r.children, r.pets, r.first_name, r.last_name,
                    r.email, r.phone, r.quoted_total_cents, r.created_at, a.name AS apartment_name
             FROM {{booking_requests}} r JOIN {{apartments}} a ON a.id = r.apartment_id
             WHERE r.status = 'pending' AND r.check_in >= ?
             ORDER BY r.check_in, r.created_at, r.id LIMIT " . max(1, $limit),
            [$today],
        );
    }

    /** Pending requests whose arrival has passed: they can only be refused. */
    public function expiredPendingCount(string $today): int
    {
        return (int) $this->scalar("SELECT COUNT(*) FROM {{booking_requests}} WHERE status = 'pending' AND check_in < ?", [$today]);
    }

    /**
     * Arrivals and departures of confirmed bookings in [$from, $to), by day; on the same day the departures come
     * first (the apartment is freed in the morning), then by apartment.
     *
     * @return list<array<string, mixed>> kind ("arrival"|"departure"), day, booking fields, apartment_name
     */
    public function movements(string $from, string $to): array
    {
        $columns = 'b.id, b.check_in, b.check_out, b.adults, b.children, b.pets, b.guest_name, b.phone, a.name AS apartment_name, a.sort_order';
        return $this->all(
            "SELECT 'arrival' AS kind, b.check_in AS day, {$columns}
             FROM {{bookings}} b JOIN {{apartments}} a ON a.id = b.apartment_id
             WHERE b.status = 'confirmed' AND b.check_in >= ? AND b.check_in < ?
             UNION ALL
             SELECT 'departure', b.check_out, {$columns}
             FROM {{bookings}} b JOIN {{apartments}} a ON a.id = b.apartment_id
             WHERE b.status = 'confirmed' AND b.check_out >= ? AND b.check_out < ?
             ORDER BY day, kind DESC, sort_order, id",
            [$from, $to, $from, $to],
        );
    }

    /**
     * The night that starts on $date, apartment by apartment: the confirmed booking that holds it (if any) and
     * whether closed dates cover it.
     *
     * @return list<array{id: int, name: string, booking_id: ?int, guest_name: ?string, closed: bool}>
     */
    public function occupancyOn(string $date): array
    {
        $rows = $this->all(
            "SELECT a.id, a.name,
                    (SELECT b.id FROM {{bookings}} b WHERE b.apartment_id = a.id AND b.status = 'confirmed' AND b.check_in <= ? AND b.check_out > ? ORDER BY b.id LIMIT 1) AS booking_id,
                    (SELECT b.guest_name FROM {{bookings}} b WHERE b.apartment_id = a.id AND b.status = 'confirmed' AND b.check_in <= ? AND b.check_out > ? ORDER BY b.id LIMIT 1) AS guest_name,
                    EXISTS (SELECT 1 FROM {{availability_blocks}} k WHERE k.apartment_id = a.id AND k.start_date <= ? AND k.end_date > ?) AS closed
             FROM {{apartments}} a ORDER BY a.sort_order, a.id",
            [$date, $date, $date, $date, $date, $date],
        );
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'booking_id' => $r['booking_id'] === null ? null : (int) $r['booking_id'],
            'guest_name' => $r['guest_name'] === null ? null : (string) $r['guest_name'],
            'closed' => (int) $r['closed'] === 1,
        ], $rows);
    }
    /**
     * What is waiting for the manager, in one query (the counters of the menu, on every screen of the panel):
     * requests still pending whose arrival has not passed, and messages not handled yet.
     *
     * @return array{requests: int, messages: int}
     */
    public function waitingCounts(string $today): array
    {
        $stmt = $this->db->prepare(
            "SELECT (SELECT COUNT(*) FROM {{booking_requests}} WHERE status = 'pending' AND check_in >= ?) AS requests,"
            . " (SELECT COUNT(*) FROM {{contact_messages}} WHERE status = 'new') AS messages"
        );
        $stmt->execute([$today]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return ['requests' => (int) ($row['requests'] ?? 0), 'messages' => (int) ($row['messages'] ?? 0)];
    }

    // --- requests ----------------------------------------------------------

    /** @return list<array<string, mixed>> */
    public function requests(ListFilters $f, bool $paginate = true): array
    {
        [$where, $params] = $this->requestWhere($f);
        $sql = 'SELECT r.*, a.name AS apartment_name FROM {{booking_requests}} r JOIN {{apartments}} a ON a.id = r.apartment_id'
            . $where . ' ORDER BY r.created_at DESC, r.id DESC'
            . ($paginate ? ' LIMIT ' . ListFilters::PER_PAGE . ' OFFSET ' . $f->offset() : ' LIMIT ' . self::EXPORT_LIMIT);
        return $this->all($sql, $params);
    }

    public function countRequests(ListFilters $f): int
    {
        [$where, $params] = $this->requestWhere($f);
        return (int) $this->scalar('SELECT COUNT(*) FROM {{booking_requests}} r' . $where, $params);
    }

    /**
     * Rows per status with the other filters of the list (apartment, period): the counters of the views.
     *
     * @return array<string, int> status => rows
     */
    public function requestCountsByStatus(ListFilters $f): array
    {
        [$where, $params] = $this->requestWhere($f, false);
        $rows = $this->all('SELECT r.status, COUNT(*) AS n FROM {{booking_requests}} r' . $where . ' GROUP BY r.status', $params);
        return array_map('intval', array_column($rows, 'n', 'status'));
    }

    /** @return array<string, mixed>|null */
    public function request(int $id): ?array
    {
        return $this->all(
            'SELECT r.*, a.name AS apartment_name FROM {{booking_requests}} r JOIN {{apartments}} a ON a.id = r.apartment_id WHERE r.id = ?',
            [$id],
        )[0] ?? null;
    }

    /** @return array<string, mixed>|null the booking created from a request, if any */
    public function bookingOfRequest(int $requestId): ?array
    {
        return $this->all('SELECT * FROM {{bookings}} WHERE booking_request_id = ?', [$requestId])[0] ?? null;
    }

    // --- bookings ----------------------------------------------------------

    /** @return list<array<string, mixed>> */
    public function bookings(ListFilters $f, bool $paginate = true, ?string $today = null): array
    {
        [$where, $params] = $this->bookingWhere($f, $today);
        // Stays not finished yet: the nearest first. Every other view: the latest first.
        $order = $f->period === 'future' ? ' ORDER BY b.check_in, b.id' : ' ORDER BY b.check_in DESC, b.id DESC';
        $sql = 'SELECT b.*, a.name AS apartment_name, r.reference AS request_reference
                FROM {{bookings}} b JOIN {{apartments}} a ON a.id = b.apartment_id
                LEFT JOIN {{booking_requests}} r ON r.id = b.booking_request_id'
            . $where . $order
            . ($paginate ? ' LIMIT ' . ListFilters::PER_PAGE . ' OFFSET ' . $f->offset() : ' LIMIT ' . self::EXPORT_LIMIT);
        return $this->all($sql, $params);
    }

    public function countBookings(ListFilters $f, ?string $today = null): int
    {
        [$where, $params] = $this->bookingWhere($f, $today);
        return (int) $this->scalar('SELECT COUNT(*) FROM {{bookings}} b' . $where, $params);
    }

    /**
     * The counters of the views of the bookings, with the other filters of the list, in one query.
     *
     * @return array{future: int, past: int, cancelled: int, all: int}
     */
    public function bookingViewCounts(ListFilters $f, string $today): array
    {
        [$where, $params] = $this->bookingWhere($f, null, false);
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(b.status = 'confirmed' AND b.check_out >= ?), 0) AS future,
                    COALESCE(SUM(b.status = 'confirmed' AND b.check_out < ?), 0) AS past,
                    COALESCE(SUM(b.status = 'cancelled'), 0) AS cancelled, COUNT(*) AS total
             FROM {{bookings}} b" . $where
        );
        $stmt->execute([$today, $today, ...$params]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return ['future' => (int) ($row['future'] ?? 0), 'past' => (int) ($row['past'] ?? 0), 'cancelled' => (int) ($row['cancelled'] ?? 0), 'all' => (int) ($row['total'] ?? 0)];
    }

    /** @return array<string, mixed>|null */
    public function booking(int $id): ?array
    {
        return $this->all(
            'SELECT b.*, a.name AS apartment_name, r.reference AS request_reference
             FROM {{bookings}} b JOIN {{apartments}} a ON a.id = b.apartment_id
             LEFT JOIN {{booking_requests}} r ON r.id = b.booking_request_id WHERE b.id = ?',
            [$id],
        )[0] ?? null;
    }

    // --- blocks, calendar --------------------------------------------------

    /**
     * Closed dates, newest first; optionally of one apartment and/or sharing a night with [$from, $to).
     *
     * @return list<array<string, mixed>>
     */
    public function blocks(?int $apartmentId = null, ?string $from = null, ?string $to = null, ?string $period = null, ?string $today = null): array
    {
        [$clauses, $params] = $this->blockClauses($apartmentId, $from, $to);
        if ($period !== null && $today !== null) {
            $clauses[] = $period === 'future' ? 'k.end_date > ?' : 'k.end_date <= ?';
            $params[] = $today;
        }
        return $this->all(
            'SELECT k.*, a.name AS apartment_name FROM {{availability_blocks}} k JOIN {{apartments}} a ON a.id = k.apartment_id'
            . ($clauses === [] ? '' : ' WHERE ' . implode(' AND ', $clauses))
            // The next ones first when only the closed dates still to come are shown.
            . ($period === 'future' ? ' ORDER BY k.start_date, k.id' : ' ORDER BY k.start_date DESC, k.id DESC') . ' LIMIT 500',
            $params,
        );
    }

    /**
     * The counters of the views of the closed dates (still to come = a night from today on), with the filters.
     *
     * @return array{future: int, past: int, all: int}
     */
    public function blockViewCounts(?int $apartmentId, ?string $from, ?string $to, string $today): array
    {
        [$clauses, $params] = $this->blockClauses($apartmentId, $from, $to);
        $stmt = $this->db->prepare(
            'SELECT COALESCE(SUM(k.end_date > ?), 0) AS future, COUNT(*) AS total FROM {{availability_blocks}} k'
            . ($clauses === [] ? '' : ' WHERE ' . implode(' AND ', $clauses))
        );
        $stmt->execute([$today, ...$params]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $future = (int) ($row['future'] ?? 0);
        $all = (int) ($row['total'] ?? 0);
        return ['future' => $future, 'past' => $all - $future, 'all' => $all];
    }

    /** @return array{list<string>, list<mixed>} */
    private function blockClauses(?int $apartmentId, ?string $from, ?string $to): array
    {
        $clauses = [];
        $params = [];
        if ($apartmentId !== null) {
            $clauses[] = 'k.apartment_id = ?';
            $params[] = $apartmentId;
        }
        if ($from !== null && $to !== null) {
            $clauses[] = 'k.start_date < ? AND k.end_date > ?';
            $params[] = $to;
            $params[] = $from;
        }
        return [$clauses, $params];
    }

    /**
     * Pending requests sharing a night with [$start, $end) whose arrival has not passed (an expired request can only
     * be refused: it holds nothing on the calendar).
     *
     * @return list<array<string, mixed>>
     */
    public function requestsInRange(string $start, string $end, string $today): array
    {
        return $this->all(
            "SELECT id, apartment_id, check_in, check_out, first_name, last_name, reference FROM {{booking_requests}}
             WHERE status = 'pending' AND check_in >= ? AND check_in < ? AND check_out > ?",
            [$today, $end, $start],
        );
    }

    /**
     * What occupies one apartment in [$start, $end): confirmed bookings and blocks, as [from, to) pairs in date order.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function busyIntervals(int $apartmentId, string $start, string $end): array
    {
        $rows = $this->all(
            "SELECT check_in AS f, check_out AS t FROM {{bookings}} WHERE status = 'confirmed' AND apartment_id = ? AND check_in < ? AND check_out > ?
             UNION ALL
             SELECT start_date, end_date FROM {{availability_blocks}} WHERE apartment_id = ? AND start_date < ? AND end_date > ?
             ORDER BY f",
            [$apartmentId, $end, $start, $apartmentId, $end, $start],
        );
        return array_map(static fn (array $r): array => [(string) $r['f'], (string) $r['t']], $rows);
    }

    /** @return list<array<string, mixed>> confirmed bookings sharing a night with [$start, $end) */
    public function bookingsInRange(string $start, string $end): array
    {
        return $this->all(
            "SELECT id, apartment_id, check_in, check_out, guest_name FROM {{bookings}}
             WHERE status = 'confirmed' AND check_in < ? AND check_out > ?",
            [$end, $start],
        );
    }

    /** @return list<array<string, mixed>> */
    public function blocksInRange(string $start, string $end): array
    {
        return $this->all(
            'SELECT id, apartment_id, start_date, end_date, reason FROM {{availability_blocks}} WHERE start_date < ? AND end_date > ?',
            [$end, $start],
        );
    }

    // --- apartments --------------------------------------------------------

    /** @return list<array<string, mixed>> */
    public function apartments(): array
    {
        return $this->all('SELECT * FROM {{apartments}} ORDER BY sort_order, id');
    }

    /** @return array<string, mixed>|null */
    public function apartment(int $id): ?array
    {
        return $this->all('SELECT * FROM {{apartments}} WHERE id = ?', [$id])[0] ?? null;
    }

    /** @return array<string, array<string, mixed>> locale => translation row */
    public function apartmentTranslations(int $id): array
    {
        $rows = $this->all('SELECT * FROM {{apartment_translations}} WHERE apartment_id = ?', [$id]);
        return array_column($rows, null, 'locale');
    }

    // --- pricing -----------------------------------------------------------

    /** @return list<array<string, mixed>> all rate periods of an apartment, inactive ones included */
    public function ratesOf(int $apartmentId): array
    {
        return $this->all('SELECT * FROM {{seasonal_rates}} WHERE apartment_id = ? ORDER BY start_date, id', [$apartmentId]);
    }

    /** @return array<string, mixed>|null */
    public function rate(int $id): ?array
    {
        return $this->all('SELECT * FROM {{seasonal_rates}} WHERE id = ?', [$id])[0] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function rule(int $id): ?array
    {
        return $this->all('SELECT * FROM {{pricing_rules}} WHERE id = ?', [$id])[0] ?? null;
    }

    /** @return list<array<string, mixed>> rules for one apartment plus the global ones */
    public function rulesOf(int $apartmentId): array
    {
        return $this->all(
            'SELECT * FROM {{pricing_rules}} WHERE apartment_id IS NULL OR apartment_id = ? ORDER BY sort_order, id',
            [$apartmentId],
        );
    }

    // --- audit log ---------------------------------------------------------

    /** @return list<array<string, mixed>> */
    public function audit(ListFilters $f): array
    {
        [$where, $params] = $this->auditWhere($f);
        return $this->all(
            'SELECT * FROM {{audit_log}}' . $where . ' ORDER BY id DESC LIMIT ' . ListFilters::PER_PAGE . ' OFFSET ' . $f->offset(),
            $params,
        );
    }

    public function countAudit(ListFilters $f): int
    {
        [$where, $params] = $this->auditWhere($f);
        return (int) $this->scalar('SELECT COUNT(*) FROM {{audit_log}}' . $where, $params);
    }

    // --- internals ---------------------------------------------------------

    /** @return array{string, list<mixed>} */
    private function requestWhere(ListFilters $f, bool $withStatus = true): array
    {
        $clauses = [];
        $params = [];
        if ($withStatus && $f->status !== null) {
            $clauses[] = 'r.status = ?';
            $params[] = $f->status;
        }
        if ($f->apartmentId !== null) {
            $clauses[] = 'r.apartment_id = ?';
            $params[] = $f->apartmentId;
        }
        $this->periodClause('r', $f, $clauses, $params);
        return [$clauses === [] ? '' : ' WHERE ' . implode(' AND ', $clauses), $params];
    }

    /** @return array{string, list<mixed>} */
    private function bookingWhere(ListFilters $f, ?string $today, bool $withView = true): array
    {
        $clauses = [];
        $params = [];
        if ($withView && $f->status !== null) {
            $clauses[] = 'b.status = ?';
            $params[] = $f->status;
        }
        if ($withView && $f->period !== null) {
            if ($today === null) {
                throw new \LogicException('A period of the bookings needs today');
            }
            // Not finished yet = departure today or later (a guest leaving today is still to be seen off).
            $clauses[] = $f->period === 'future' ? 'b.check_out >= ?' : 'b.check_out < ?';
            $params[] = $today;
        }
        if ($f->apartmentId !== null) {
            $clauses[] = 'b.apartment_id = ?';
            $params[] = $f->apartmentId;
        }
        if ($f->origin !== null) {
            $clauses[] = 'b.origin = ?';
            $params[] = $f->origin;
        }
        $this->periodClause('b', $f, $clauses, $params);
        return [$clauses === [] ? '' : ' WHERE ' . implode(' AND ', $clauses), $params];
    }

    /** Stays that share a night with the period [from, to); either end may be open. */
    private function periodClause(string $alias, ListFilters $f, array &$clauses, array &$params): void
    {
        if ($f->from !== null) {
            $clauses[] = "{$alias}.check_out > ?";
            $params[] = $f->from;
        }
        if ($f->to !== null) {
            $clauses[] = "{$alias}.check_in < ?";
            $params[] = $f->to;
        }
    }

    /** @return array{string, list<mixed>} */
    private function auditWhere(ListFilters $f): array
    {
        return $f->entity === null ? ['', []] : [' WHERE entity_type = ?', [$f->entity]];
    }

    /** @return list<array<string, mixed>> */
    private function all(string $sql, array $params = []): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    private function scalar(string $sql, array $params = []): mixed
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }
}
