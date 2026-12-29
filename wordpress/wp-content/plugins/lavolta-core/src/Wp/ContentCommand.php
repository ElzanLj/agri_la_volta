<?php

declare(strict_types=1);

namespace LaVolta\Wp;

use Throwable;
use WP_CLI;

defined('ABSPATH') || exit;

/** Comandi "wp lavolta content …": i testi delle pagine nell'editor di WordPress. */
final class ContentCommand
{
    /**
     * Scrive il contenuto iniziale del sito (testi del mock-up approvato) nelle pagine che nessuno ha modificato.
     * Ripetibile: una pagina modificata dal pannello resta com'è.
     *
     * ## OPTIONS
     *
     * [--dry-run]
     * : Mostra che cosa farebbe, senza scrivere nulla.
     *
     * ## EXAMPLES
     *
     *     wp lavolta content mockup --dry-run
     *
     * @param list<string> $args
     * @param array<string, mixed> $options
     */
    public function mockup(array $args, array $options): void
    {
        $dryRun = !empty($options['dry-run']);
        try {
            $done = ContentSeeder::run($dryRun);
        } catch (Throwable $e) {
            WP_CLI::error($e->getMessage());
        }
        foreach ($done as $line) {
            WP_CLI::log($line);
        }
        WP_CLI::success($dryRun ? __('Prova senza scrivere: nulla è stato modificato.', 'lavolta') : __('Contenuto iniziale a posto.', 'lavolta'));
    }

    /**
     * Copia i testi delle tabelle del plugin nelle pagine di WordPress, una volta sola per pagina. Non sovrascrive
     * mai una pagina che ha già un contenuto.
     *
     * ## OPTIONS
     *
     * [--dry-run]
     * : Mostra che cosa farebbe, senza scrivere nulla.
     *
     * ## EXAMPLES
     *
     *     wp lavolta content convert --dry-run
     *
     * @param list<string> $args
     * @param array<string, mixed> $options
     */
    public function convert(array $args, array $options): void
    {
        $dryRun = !empty($options['dry-run']);
        try {
            $done = ContentConverter::run($dryRun);
        } catch (Throwable $e) {
            WP_CLI::error($e->getMessage());
        }
        foreach ($done as $line) {
            WP_CLI::log($line);
        }
        WP_CLI::success($dryRun ? __('Prova senza scrivere: nulla è stato modificato.', 'lavolta') : __('Testi delle pagine a posto.', 'lavolta'));
    }
}
