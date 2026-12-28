<?php

declare(strict_types=1);

namespace LaVolta\Wp;

use LaVolta\Database\PrefixedPdo;
use LaVolta\Service\ConsistencyChecker;
use LaVolta\Support\BusinessDay;
use LaVolta\Support\Paths;
use LaVolta\Wp\Media\Library;
use Throwable;
use WP_CLI;

/** Comandi "wp lavolta …" del plugin La Volta. */
final class Cli
{
    /**
     * Applica le migrazioni del database non ancora eseguite.
     *
     * ## EXAMPLES
     *
     *     wp lavolta migrate
     */
    public function migrate(): void
    {
        try {
            $ran = Plugin::install();
        } catch (Throwable $e) {
            WP_CLI::error($e->getMessage());
        }
        foreach ($ran as $version) {
            WP_CLI::log($version);
        }
        WP_CLI::success(sprintf(__('Migrazioni applicate: %d.', 'lavolta'), count($ran)));
    }

    /**
     * Mostra lo stato del database del plugin, senza modificare nulla.
     *
     * ## EXAMPLES
     *
     *     wp lavolta status
     */
    public function status(): void
    {
        global $wpdb;

        $migrations = PrefixedPdo::tableName($wpdb->prefix, 'schema_migrations');
        $hasMigrations = $this->tableExists($migrations);
        $status = $hasMigrations ? Plugin::migrator()->status() : [];
        foreach ($status as $version => $applied) {
            WP_CLI::log($version . ': ' . ($applied ? __('applicata', 'lavolta') : __('da applicare', 'lavolta')));
        }

        $present = 0;
        foreach (PrefixedPdo::TABLES as $name) {
            $present += $this->tableExists(PrefixedPdo::tableName($wpdb->prefix, $name)) ? 1 : 0;
        }
        WP_CLI::log(sprintf(__('Tabelle presenti: %1$d di %2$d (prefisso %3$slavolta_).', 'lavolta'), $present, count(PrefixedPdo::TABLES), $wpdb->prefix));
        WP_CLI::log(sprintf(__('Versione registrata: %s', 'lavolta'), (string) get_option(Plugin::VERSION_OPTION, '-')));

        $app = Plugin::app();
        WP_CLI::log(sprintf(__('Ambiente: %s', 'lavolta'), $app->config->environment()));
        WP_CLI::log(sprintf(__('Fuso orario del plugin: %1$s (oggi è il %2$s)', 'lavolta'), BusinessDay::timezone()->getName(), BusinessDay::today()));
        WP_CLI::log(sprintf(__('Cartella privata: %s', 'lavolta'), Paths::storage()));
    }

    /**
     * Controlla la coerenza dei dati (sovrapposizioni, richieste senza prenotazione, email bloccate, file delle foto)
     * e il sito pubblico (indirizzi, pagine, tema, drop-in del database, visibilità ai motori di ricerca).
     * Non modifica nulla; termina con codice 1 se trova problemi (la sola visibilità è un avviso).
     *
     * ## EXAMPLES
     *
     *     wp lavolta doctor
     */
    public function doctor(): void
    {
        try {
            if (in_array(false, Plugin::migrator()->status(), true)) {
                WP_CLI::error(__('Ci sono migrazioni da applicare: eseguire prima "wp lavolta migrate".', 'lavolta'));
            }
            $problems = [...(new ConsistencyChecker(Plugin::app()->db()))->run(), ...(new Library())->problems()];
        } catch (WP_CLI\ExitException $e) {
            throw $e;
        } catch (Throwable $e) {
            WP_CLI::error($e->getMessage());
        }

        $broken = false;
        foreach (SiteChecks::all() as $check) {
            if (!$check['ok']) {
                WP_CLI::warning($check['message']);
                $broken = $broken || $check['critical'];
            }
        }
        if ($problems === [] && !$broken) {
            WP_CLI::success(__('Nessuna incoerenza trovata.', 'lavolta'));
            return;
        }
        foreach ($problems as $problem) {
            WP_CLI::warning($problem['message']);
            foreach ($problem['items'] as $item) {
                WP_CLI::log('  - ' . $item);
            }
        }
        WP_CLI::halt(1);
    }

    private function tableExists(string $table): bool
    {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== null;
    }
}
