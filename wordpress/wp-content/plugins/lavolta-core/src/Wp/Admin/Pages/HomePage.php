<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Admin\CalendarMonth;
use LaVolta\Repository\AdminQueryRepository;
use LaVolta\Repository\ContactMessageRepository;
use LaVolta\Repository\OutboxRepository;
use LaVolta\Security\LoginThrottle;
use LaVolta\Security\RateLimiter;
use LaVolta\Support\BusinessDay;
use LaVolta\Support\ProductionCheck;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Page;
use LaVolta\Wp\Admin\View;
use LaVolta\Wp\Plugin;

/**
 * «Oggi»: what the manager has to do today and who arrives. Reading only (no button that writes: confirming or
 * refusing a request happens on its page, which shows the price check and the e-mail first). Every "today" is the
 * farm's date (BusinessDay), never the date of PHP or of the database. About ten queries, none per row.
 */
final class HomePage extends Page
{
    /** Requests and messages shown here; the rest is one click away. */
    private const REQUESTS_SHOWN = 5;
    private const MESSAGES_SHOWN = 3;
    /** Arrivals and departures: today and the next 6 days. */
    private const DAYS_AHEAD = 7;

    public function slug(): string
    {
        return AdminUrl::slug();
    }

    public function title(): string
    {
        return __('Oggi', 'lavolta');
    }

    public function render(): void
    {
        $db = Plugin::app()->db();
        $today = BusinessDay::today();
        $queries = new AdminQueryRepository($db);
        $outbox = new OutboxRepository($db);
        $mail = $outbox->countsByStatus();

        View::render('dashboard', $this->title(), [
            'today' => $today,
            'waiting' => $queries->waitingCounts($today),
            'requests' => $queries->pendingRequestsByArrival($today, self::REQUESTS_SHOWN),
            'expired' => $queries->expiredPendingCount($today),
            'messages' => (new ContactMessageRepository($db))->recent(self::MESSAGES_SHOWN),
            'movements' => $queries->movements($today, CalendarMonth::addDays($today, self::DAYS_AHEAD)),
            'days' => array_map(static fn (int $i): string => CalendarMonth::addDays($today, $i), range(0, self::DAYS_AHEAD - 1)),
            'tonight' => $queries->occupancyOn($today),
            'future' => $queries->futureCounts($today),
            'failedMail' => $mail['failed'] ?? 0,
            'stalledMail' => $outbox->stalledCount(ProductionCheck::QUEUE_STALLED_MINUTES),
            'failedLogins' => (new LoginThrottle(new RateLimiter($db)))->failedInLastDay(),
        ]);
    }
}
