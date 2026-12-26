<?php

declare(strict_types=1);

namespace LaVolta\Wp;

use LaVolta\Wp\Mail\QueueRunner;
use WP_CLI;

/**
 * "wp lavolta mail:send". A class of its own: a method of Cli cannot carry the colon (the @subcommand annotation
 * of WP-CLI stops at it), so the command is registered with its full name (see Plugin::register()).
 */
final class MailSendCommand
{
    /**
     * Invia le email in coda e quelle da ritentare. Per il cron di sistema.
     *
     * ## OPTIONS
     *
     * [--limit=<numero>]
     * : Quante email al massimo in questa esecuzione.
     * ---
     * default: 20
     * ---
     *
     * ## EXAMPLES
     *
     *     wp lavolta mail:send --limit=20
     *
     * @param list<string> $args
     * @param array<string, string> $options
     */
    public function __invoke(array $args, array $options): void
    {
        $limit = (string) ($options['limit'] ?? '20');
        if (preg_match('/^[1-9]\d{0,2}\z/', $limit) !== 1) {
            WP_CLI::error(__('--limit deve essere un numero da 1 a 999.', 'lavolta'));
        }
        WP_CLI::success(QueueRunner::run((int) $limit));
    }
}
