<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Repository\AdminQueryRepository;
use LaVolta\Repository\OutboxRepository;
use LaVolta\Security\LoginThrottle;
use LaVolta\Security\RateLimiter;
use LaVolta\Support\BusinessDay;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Page;
use LaVolta\Wp\Admin\View;
use LaVolta\Wp\Plugin;

/** The dashboard of the farm. */
final class HomePage extends Page
{
    public function slug(): string
    {
        return AdminUrl::slug();
    }

    public function title(): string
    {
        return __('Home', 'lavolta');
    }

    public function render(): void
    {
        $db = Plugin::app()->db();
        View::render('dashboard', $this->title(), [
            'counts' => (new AdminQueryRepository($db))->dashboardCounts(BusinessDay::today()),
            'mail' => (new OutboxRepository($db))->countsByStatus(),
            'failedLogins' => (new LoginThrottle(new RateLimiter($db)))->failedInLastDay(),
        ]);
    }
}
