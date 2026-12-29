<?php

declare(strict_types=1);

namespace LaVolta\Wp\Mail;

use LaVolta\Wp\Plugin;

/** Sends what is waiting in the queue: shared by "wp lavolta mail:send" and bin/send-queued-mail.php (cron). */
final class QueueRunner
{
    /** Option with the time of the last run: Site Health says when the cron has stopped. */
    public const LAST_RUN_OPTION = 'lavolta_mail_cron_last';

    private const BUDGET_SECONDS = 50.0;

    /** @return string one line saying what happened (numbers and outcomes only) */
    public static function run(int $limit): string
    {
        update_option(self::LAST_RUN_OPTION, time(), false);
        $outcomes = Plugin::app()->services()->notifications()->dispatchDue(min(999, max(1, $limit)), self::BUDGET_SECONDS);
        if ($outcomes === []) {
            return __('Nessuna email da inviare.', 'lavolta');
        }
        $summary = array_count_values($outcomes);
        ksort($summary);
        $parts = array_map(static fn (string $k, int $v): string => "$k: $v", array_keys($summary), $summary);
        return sprintf(__('Email elaborate: %1$d (%2$s)', 'lavolta'), count($outcomes), implode(', ', $parts));
    }
}
