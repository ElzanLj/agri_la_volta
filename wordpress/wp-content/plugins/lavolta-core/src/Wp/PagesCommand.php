<?php

declare(strict_types=1);

namespace LaVolta\Wp;

use LaVolta\Wp\Front\Pages;
use Throwable;
use WP_CLI;

defined('ABSPATH') || exit;

/** Comandi "wp lavolta pages …": le 14 pagine dietro gli indirizzi fissi del sito. */
final class PagesCommand
{
    /**
     * Crea le pagine mancanti e ripara quelle cambiate; imposta la pagina iniziale.
     *
     * ## EXAMPLES
     *
     *     wp lavolta pages install
     */
    public function install(): void
    {
        try {
            $done = Pages::install();
            ContentConverter::run(false); // a page just created receives its texts; the others are left as they are
        } catch (Throwable $e) {
            WP_CLI::error($e->getMessage());
        }
        foreach ($done as $line) {
            WP_CLI::log($line);
        }
        WP_CLI::success(sprintf(__('Pagine a posto (modifiche: %d).', 'lavolta'), count($done)));
    }

    /**
     * Controlla le pagine senza modificare nulla; termina con codice 1 se trova problemi.
     *
     * ## EXAMPLES
     *
     *     wp lavolta pages check
     */
    public function check(): void
    {
        $problems = Pages::check();
        if ($problems === []) {
            WP_CLI::success(__('Le pagine sono a posto.', 'lavolta'));
            return;
        }
        foreach ($problems as $problem) {
            WP_CLI::warning($problem);
        }
        WP_CLI::halt(1);
    }
}
