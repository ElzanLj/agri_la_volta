<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Site\Locale;
use LaVolta\Site\Routes;
use LaVolta\Site\Text;
use LaVolta\Wp\Capability;
use RuntimeException;
use WP_Post;

defined('ABSPATH') || exit;

/**
 * The 14 WordPress pages behind the fixed addresses (seven pages, two languages). A page is recognised by its
 * meta (key + language), never by its id or title; the translation is the same key in the other language.
 * Their address, parent and status cannot be changed, and they cannot be trashed: the public URLs stay the same.
 */
final class Pages
{
    public const KEY_META = '_lavolta_page_key';
    public const LOCALE_META = '_lavolta_locale';

    /** page key => text key of the title given to a new page */
    private const TITLES = [
        'home' => 'nav.home',
        'farm' => 'farm.title',
        'apartments' => 'apartments.title',
        'around' => 'around.title',
        'contact' => 'contact.title',
        'privacy' => 'privacy.title',
        'cookies' => 'cookies.title',
    ];

    private const STATUSES = ['publish', 'draft', 'pending', 'private', 'future', 'trash'];

    public static function register(): void
    {
        add_filter('wp_insert_post_data', [self::class, 'keepAddress'], 99, 2);
        add_filter('pre_trash_post', [self::class, 'refuseRemoval'], 10, 2);
        add_filter('pre_delete_post', [self::class, 'refuseRemoval'], 10, 2);
        add_filter('map_meta_cap', [self::class, 'noDeleteCapability'], 10, 4);
        add_filter('map_meta_cap', [self::class, 'onlyTheManagerEdits'], 10, 4);
        add_filter('pre_update_option_show_on_front', [self::class, 'keepShowOnFront'], 10, 2);
        add_filter('pre_update_option_page_on_front', [self::class, 'keepPageOnFront'], 10, 2);
        add_filter('pre_update_option_wp_page_for_privacy_policy', [self::class, 'keepPrivacyPage'], 10, 2);
    }

    /**
     * Parents before children.
     *
     * @return array<string, array{key: string, locale: string, slug: string, parent: ?string, title: string}> "key|locale" => definition
     */
    public static function definitions(): array
    {
        $definitions = [];
        foreach (array_keys(self::TITLES) as $key) {
            foreach (Locale::SUPPORTED as $locale) {
                $segments = explode('/', trim(Routes::path($key, $locale), '/'));
                $slug = (string) end($segments);
                $definitions[$key . '|' . $locale] = [
                    'key' => $key,
                    'locale' => $locale,
                    // The Italian home page is "/" as the front page; its own slug is never shown.
                    'slug' => $slug === '' ? 'home' : $slug,
                    'parent' => count($segments) > 1 ? 'home|' . $locale : null,
                    'title' => Text::get(self::TITLES[$key], $locale),
                ];
            }
        }
        return $definitions;
    }

    /**
     * The pages that carry the meta. When two carry the same key and language, the oldest is the page.
     *
     * @return array<string, int> "key|locale" => post id
     */
    public static function ids(): array
    {
        $ids = [];
        foreach (self::marked() as $id => $name) {
            $ids[$name] ??= $id;
        }
        return $ids;
    }

    /** @return array<int, string> post id => "key|locale", oldest first */
    private static function marked(): array
    {
        $posts = get_posts([
            'post_type' => 'page',
            'post_status' => self::STATUSES,
            'meta_key' => self::KEY_META,
            'numberposts' => -1,
            'orderby' => 'ID',
            'order' => 'ASC',
            'suppress_filters' => true,
        ]);
        $marked = [];
        foreach ($posts as $post) {
            $marked[$post->ID] = self::nameOf($post->ID);
        }
        return $marked;
    }

    private static function nameOf(int $id): string
    {
        return get_post_meta($id, self::KEY_META, true) . '|' . get_post_meta($id, self::LOCALE_META, true);
    }

    /** @return array{key: string, locale: string, slug: string, parent: ?string, title: string}|null when $id is one of the 14 pages */
    public static function definitionFor(int $id): ?array
    {
        if ($id <= 0 || (string) get_post_meta($id, self::KEY_META, true) === '') {
            return null;
        }
        $name = self::nameOf($id);
        return (self::ids()[$name] ?? 0) === $id ? (self::definitions()[$name] ?? null) : null;
    }

    /**
     * Creates what is missing and repairs what differs. The title and the content of an existing page are not
     * touched. Safe to run again.
     *
     * @return list<string> what was done
     * @throws RuntimeException
     */
    public static function install(): array
    {
        $done = [];
        foreach (self::marked() as $id => $name) {
            // A second page with the same meta loses the meta, not its content.
            if ((self::ids()[$name] ?? 0) !== $id) {
                delete_post_meta($id, self::KEY_META);
                delete_post_meta($id, self::LOCALE_META);
                $done[] = sprintf(__('Doppione scollegato: pagina %1$d (%2$s).', 'lavolta'), $id, $name);
            }
        }

        foreach (self::definitions() as $name => $page) {
            $ids = self::ids();
            $parent = $page['parent'] === null ? 0 : ($ids[$page['parent']] ?? 0);
            $id = $ids[$name] ?? self::adopt($page['slug'], $parent);
            if ($id === 0) {
                $created = wp_insert_post([
                    'post_type' => 'page',
                    'post_status' => 'publish',
                    'post_name' => $page['slug'],
                    'post_parent' => $parent,
                    'post_title' => $page['title'],
                    'meta_input' => [self::KEY_META => $page['key'], self::LOCALE_META => $page['locale']],
                ], true);
                if (is_wp_error($created)) {
                    throw new RuntimeException($created->get_error_message());
                }
                $done[] = sprintf(__('Pagina creata: %s.', 'lavolta'), $name);
                continue;
            }
            if (!isset($ids[$name])) {
                update_post_meta($id, self::KEY_META, $page['key']);
                update_post_meta($id, self::LOCALE_META, $page['locale']);
                $done[] = sprintf(__('Pagina esistente collegata: %s.', 'lavolta'), $name);
            }
            if (self::differences($id, $page, $parent) === []) {
                continue;
            }
            if (get_post_status($id) === 'trash') {
                wp_untrash_post($id);
            }
            $updated = wp_update_post([
                'ID' => $id,
                'post_status' => 'publish',
                'post_name' => $page['slug'],
                'post_parent' => $parent,
                'post_password' => '',
            ], true);
            if (is_wp_error($updated)) {
                throw new RuntimeException($updated->get_error_message());
            }
            $done[] = sprintf(__('Pagina riparata: %s.', 'lavolta'), $name);
        }

        $home = self::ids()['home|' . Locale::DEFAULT];
        update_option('show_on_front', 'page');
        update_option('page_on_front', $home);
        update_option('page_for_posts', 0);
        self::setPrivacyPage();
        return $done;
    }

    /** WordPress (the login form, the privacy tools) points at the Italian privacy page of the site. */
    public static function setPrivacyPage(): void
    {
        $id = self::ids()['privacy|' . Locale::DEFAULT] ?? 0;
        if ($id > 0 && (int) get_option('wp_page_for_privacy_policy') !== $id) {
            update_option('wp_page_for_privacy_policy', $id);
        }
    }

    /**
     * @param mixed $value
     * @param mixed $old
     * @return mixed
     */
    public static function keepPrivacyPage($value, $old)
    {
        return self::ids()['privacy|' . Locale::DEFAULT] ?? $value;
    }

    /** An unmarked page already at the address would take it away from ours: it becomes ours. */
    private static function adopt(string $slug, int $parent): int
    {
        $found = get_posts([
            'post_type' => 'page',
            'post_status' => self::STATUSES,
            'name' => $slug,
            'post_parent' => $parent,
            'numberposts' => 1,
            'suppress_filters' => true,
        ]);
        return $found === [] || (string) get_post_meta($found[0]->ID, self::KEY_META, true) !== '' ? 0 : $found[0]->ID;
    }

    /**
     * @param array{slug: string} $page
     * @return list<string> the fields of the stored page that are not as they must be
     */
    private static function differences(int $id, array $page, int $parent): array
    {
        $post = get_post($id);
        if (!$post instanceof WP_Post) {
            return ['ID'];
        }
        $expected = ['post_status' => 'publish', 'post_name' => $page['slug'], 'post_parent' => $parent, 'post_password' => ''];
        return array_keys(array_filter($expected, static fn ($value, $field): bool => $post->$field !== $value, ARRAY_FILTER_USE_BOTH));
    }

    /** True when one of the 14 pages is not there at all (cheap: asked at every visit of the admin). */
    public static function missing(): bool
    {
        return array_diff_key(self::definitions(), self::ids()) !== [];
    }

    /** @return list<string> problems, without changing anything */
    public static function check(): array
    {
        $problems = [];
        $ids = self::ids();
        foreach (self::marked() as $id => $name) {
            if (($ids[$name] ?? 0) !== $id) {
                $problems[] = sprintf(__('Doppione: pagina %1$d (%2$s).', 'lavolta'), $id, $name);
            }
        }
        foreach (self::definitions() as $name => $page) {
            if (!isset($ids[$name])) {
                $problems[] = sprintf(__('Pagina mancante: %s.', 'lavolta'), $name);
                continue;
            }
            $parent = $page['parent'] === null ? 0 : ($ids[$page['parent']] ?? 0);
            $fields = self::differences($ids[$name], $page, $parent);
            if ($fields !== []) {
                $problems[] = sprintf(__('Pagina da riparare: %1$s (%2$s).', 'lavolta'), $name, implode(', ', $fields));
            }
        }
        if (get_option('show_on_front') !== 'page' || (int) get_option('page_on_front') !== ($ids['home|' . Locale::DEFAULT] ?? -1)) {
            $problems[] = __('La pagina iniziale non è impostata sulla home italiana.', 'lavolta');
        }
        return $problems;
    }

    // === The locks ==============================================================

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $postarr
     * @return array<string, mixed>
     */
    public static function keepAddress(array $data, array $postarr): array
    {
        $page = self::definitionFor((int) ($postarr['ID'] ?? 0));
        if ($page === null) {
            return $data;
        }
        $data['post_type'] = 'page';
        $data['post_status'] = 'publish';
        $data['post_name'] = $page['slug'];
        $data['post_parent'] = $page['parent'] === null ? 0 : (self::ids()[$page['parent']] ?? 0);
        $data['post_password'] = '';
        return $data;
    }

    /**
     * @param mixed $result
     * @return mixed false to refuse
     */
    public static function refuseRemoval($result, $post)
    {
        return $post instanceof WP_Post && self::definitionFor($post->ID) !== null ? false : $result;
    }

    /**
     * Takes away the "Trash" links of the admin (WP-CLI does not check capabilities: see refuseRemoval()).
     *
     * @param list<string> $caps
     * @param list<mixed> $args
     * @return list<string>
     */
    public static function noDeleteCapability(array $caps, string $cap, int $userId, array $args): array
    {
        if (($cap === 'delete_post' || $cap === 'delete_page') && isset($args[0]) && self::definitionFor((int) (is_object($args[0]) ? $args[0]->ID : $args[0])) !== null) {
            return ['do_not_allow'];
        }
        return $caps;
    }

    /**
     * The texts of the site are the manager's: who may edit other pages does not edit these.
     *
     * @param list<string> $caps
     * @param list<mixed> $args
     * @return list<string>
     */
    public static function onlyTheManagerEdits(array $caps, string $cap, int $userId, array $args): array
    {
        if (($cap === 'edit_post' || $cap === 'edit_page') && isset($args[0]) && self::definitionFor((int) (is_object($args[0]) ? $args[0]->ID : $args[0])) !== null) {
            $caps[] = Capability::MANAGE;
        }
        return $caps;
    }

    /**
     * @param mixed $value
     * @param mixed $old
     * @return mixed
     */
    public static function keepShowOnFront($value, $old)
    {
        return isset(self::ids()['home|' . Locale::DEFAULT]) ? 'page' : $value;
    }

    /**
     * @param mixed $value
     * @param mixed $old
     * @return mixed
     */
    public static function keepPageOnFront($value, $old)
    {
        return self::ids()['home|' . Locale::DEFAULT] ?? $value;
    }
}
