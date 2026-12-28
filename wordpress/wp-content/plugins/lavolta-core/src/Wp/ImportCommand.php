<?php

declare(strict_types=1);

namespace LaVolta\Wp;

use LaVolta\Domain\ValidationException;
use LaVolta\Service\PageAdminService;
use LaVolta\Service\SiteSettingsService;
use LaVolta\Site\SiteSettings;
use LaVolta\Wp\Front\BlockContent;
use LaVolta\Wp\Front\Pages;
use RuntimeException;
use Throwable;
use WP_CLI;
use WP_Post;

defined('ABSPATH') || exit;

/**
 * Comandi "wp lavolta import …": i testi e i recapiti scritti nel vecchio sito (database a parte, sullo stesso server).
 *
 * The old database is only read. A value is taken when it differs from what the plugin's database was born with and
 * the field here has not been touched since; photographs are never taken.
 */
final class ImportCommand
{
    private const PAGE_FIELDS = ['title', 'intro', 'meta_title', 'meta_description'];

    /**
     * Importa dal vecchio sito i testi delle pagine e le impostazioni diversi da quelli iniziali. Scrive solo nei
     * campi che qui non sono stati modificati. Le foto non vengono mai importate. L'elenco mostra i nomi dei campi,
     * non i valori.
     *
     * ## OPTIONS
     *
     * [--database=<nome>]
     * : Database del vecchio sito. Predefinito: agriturismo.
     *
     * [--dry-run]
     * : Mostra che cosa farebbe, senza scrivere (è il comportamento predefinito).
     *
     * [--apply]
     * : Scrive.
     *
     * ## EXAMPLES
     *
     *     wp lavolta import legacy --dry-run
     *
     * @param list<string> $args
     * @param array<string, mixed> $options
     */
    public function legacy(array $args, array $options): void
    {
        $database = (string) ($options['database'] ?? 'agriturismo');
        $apply = !empty($options['apply']) && empty($options['dry-run']);
        if (preg_match('/^[A-Za-z0-9_]+\z/', $database) !== 1) {
            WP_CLI::error(__('Nome del database non valido.', 'lavolta'));
        }
        try {
            $lines = [...$this->pages($database, $apply), ...$this->settings($database, $apply)];
        } catch (Throwable $e) {
            WP_CLI::error($e->getMessage());
        }
        foreach ($lines as $line) {
            WP_CLI::log($line);
        }
        WP_CLI::success($apply ? __('Importazione eseguita.', 'lavolta') : __('Prova senza scrivere: nulla è stato modificato.', 'lavolta'));
    }

    /**
     * @return array{pages: array<string, array<string, mixed>>, sections: array<string, list<array<string, mixed>>>}
     *   the tables of the old site, in the shape of PageAdminService, without photographs
     */
    private function read(string $database): array
    {
        $db = Plugin::app()->db();
        // The name was checked against [A-Za-z0-9_]: it cannot close the quotes.
        $all = static fn (string $table): array => $db->query("SELECT * FROM `{$database}`.`{$table}`")->fetchAll();

        $pages = [];
        foreach ($all('pages') as $row) {
            $pages[(string) $row['page_key']] = ['is_draft' => (int) $row['is_draft'], 'hero_media_id' => null, 'has_photo' => $row['hero_media_id'] !== null];
        }
        foreach ($all('page_translations') as $row) {
            foreach (self::PAGE_FIELDS as $field) {
                $pages[(string) $row['page_key']][$field . '_' . $row['locale']] = (string) ($row[$field] ?? '');
            }
        }
        $translations = [];
        foreach ($all('page_section_translations') as $row) {
            $translations[(int) $row['section_id']][(string) $row['locale']] = $row;
        }
        $rows = $all('page_sections');
        usort($rows, static fn (array $a, array $b): int => [(int) $a['sort_order'], (int) $a['id']] <=> [(int) $b['sort_order'], (int) $b['id']]);
        $sections = [];
        foreach ($rows as $row) {
            $values = ['is_visible' => (int) $row['is_visible'], 'media_id' => null, 'link_url' => (string) ($row['link_url'] ?? '')];
            foreach (['it', 'en'] as $locale) {
                foreach (['title', 'body', 'link_text'] as $field) {
                    $values[$field . '_' . $locale] = (string) ($translations[(int) $row['id']][$locale][$field] ?? '');
                }
            }
            $sections[(string) $row['page_key']][] = ['values' => $values, 'has_photo' => $row['media_id'] !== null];
        }
        return ['pages' => $pages, 'sections' => $sections];
    }

    /** @return list<string> */
    private function pages(string $database, bool $apply): array
    {
        if ($apply) {
            ContentConverter::runOnce(); // the pages must hold the initial texts before anything is compared
        }
        $old = $this->read($database);
        $service = new PageAdminService(Plugin::app()->db());
        $ids = Pages::ids();
        $lines = [];
        $photos = 0;
        foreach (Pages::definitions() as $name => $definition) {
            [$key, $locale] = [$definition['key'], $definition['locale']];
            $post = get_post($ids[$name] ?? 0);
            $seed = $service->page($key);
            if (!$post instanceof WP_Post || $seed === null || !isset($old['pages'][$key])) {
                continue;
            }
            $converted = (string) get_post_meta($post->ID, ContentConverter::DONE_META, true) !== '';

            $seedSections = $service->sections($key);
            $photos += $old['pages'][$key]['has_photo'] && $locale === 'it' ? 1 : 0;
            foreach ($old['sections'][$key] ?? [] as $section) {
                $photos += $section['has_photo'] && $locale === 'it' ? 1 : 0;
            }
            // Photographs are left out of both sides: they are never taken.
            foreach ($seedSections as $i => $section) {
                $seedSections[$i]['values']['media_id'] = null;
            }
            $unused = [];
            $blank = clone $post;
            $blank->post_title = $definition['title'];
            $before = ContentConverter::plan($key, $locale, ['hero_media_id' => null] + $seed['values'], $seedSections, $blank, $definition['title'], $unused);
            $after = ContentConverter::plan($key, $locale, $old['pages'][$key] + $seed['values'], $old['sections'][$key] ?? [], $blank, $definition['title'], $unused);

            $plan = ['post' => [], 'meta' => [], 'photo' => 0];
            $take = [];
            $kept = [];
            $fields = [
                'titolo' => $key === 'home' ? ['meta', BlockContent::META_HEADING, ''] : ['post', 'post_title', $definition['title']],
                'introduzione' => ['post', 'post_excerpt', ''],
                'titolo per Google' => ['meta', BlockContent::META_TITLE, ''],
                'descrizione per Google' => ['meta', BlockContent::META_DESCRIPTION, ''],
                'bozza' => ['meta', BlockContent::META_DRAFT, ''],
            ];
            foreach ($fields as $label => [$where, $field, $default]) {
                $initial = $before[$where][$field] ?? $default;
                $wanted = $after[$where][$field] ?? $default;
                if ($initial === $wanted) {
                    continue;
                }
                $current = !$converted ? $initial : ($where === 'post' ? $post->$field : (string) get_post_meta($post->ID, $field, true));
                if ($current === $initial) {
                    $take[] = $label;
                    $plan[$where][$field] = $wanted;
                } elseif ($current !== $wanted) {
                    $kept[] = $label;
                }
            }
            $initial = BlockContent::sections($before['post']['post_content']);
            $wanted = BlockContent::sections($after['post']['post_content']);
            if ($initial !== $wanted) {
                $current = $converted ? BlockContent::sections($post->post_content) : $initial;
                // Without the photographs the owner may have added here.
                if ($current === $initial) {
                    $take[] = 'sezioni';
                    $plan['post']['post_content'] = $after['post']['post_content'];
                } elseif ($current !== $wanted) {
                    $kept[] = 'sezioni';
                }
            }
            if ($take !== []) {
                $lines[] = sprintf(__('%1$s: da importare %2$s.', 'lavolta'), $name, implode(', ', $take));
                if ($apply) {
                    ContentConverter::write($post->ID, $plan);
                }
            }
            if ($kept !== []) {
                $lines[] = sprintf(__('%1$s: già modificato qui, resta com\'è: %2$s.', 'lavolta'), $name, implode(', ', $kept));
            }
        }
        if ($photos > 0) {
            $lines[] = sprintf(__('Foto del vecchio sito usate nelle pagine: %d (non vengono importate).', 'lavolta'), $photos);
        }
        return $lines;
    }

    /** @return list<string> */
    private function settings(string $database, bool $apply): array
    {
        $db = Plugin::app()->db();
        $row = $db->query("SELECT * FROM `{$database}`.`site_settings` WHERE id = 1")->fetch();
        if (!is_array($row)) {
            return [];
        }
        $old = SiteSettings::fromArray($row)->toArray();
        $service = new SiteSettingsService($db);
        $now = $service->load();
        $values = $now['values'];
        $take = [];
        $kept = [];
        foreach (SiteSettings::FIELDS as $field) {
            if ($field === 'media_quota_mb' || $old[$field] === '' || $old[$field] === $values[$field]) {
                continue;
            }
            // Never written here: empty, or the notice still switched off with no text.
            $untouched = $field === 'notice_active' ? $values['notice_text_it'] === '' : $now['values'][$field] === '';
            if ($untouched) {
                $take[] = $field;
                $values[$field] = $old[$field];
            } else {
                $kept[] = $field;
            }
        }
        $lines = [];
        if ($take !== []) {
            $lines[] = sprintf(__('Impostazioni: da importare %s.', 'lavolta'), implode(', ', $take));
        }
        if ($kept !== []) {
            $lines[] = sprintf(__('Impostazioni: già compilate qui, restano com\'erano: %s.', 'lavolta'), implode(', ', $kept));
        }
        if ($apply && $take !== []) {
            try {
                $service->save($values, $now['version']);
            } catch (ValidationException $e) {
                throw new RuntimeException(sprintf(__('Impostazioni non importate, valori non validi nei campi: %s.', 'lavolta'), implode(', ', array_keys($e->errors()))));
            }
        }
        return $lines;
    }
}
