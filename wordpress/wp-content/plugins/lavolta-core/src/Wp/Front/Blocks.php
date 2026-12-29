<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

defined('ABSPATH') || exit;

/**
 * The three blocks of the plugin, for what a section repeats: photographs of a gallery, services, places around.
 * Each keeps its values as attributes (a list), has no HTML of its own and prints nothing: the public site reads
 * the attributes as data (BlockContent). The interface is one script, loaded in the editor only, without a build.
 */
final class Blocks
{
    public const PHOTOS = 'lavolta/photos';
    public const SERVICES = 'lavolta/services';
    public const PLACES = 'lavolta/places';

    private const SCRIPT = 'lavolta-editor-blocks';

    public static function register(): void
    {
        add_action('init', [self::class, 'registerTypes']);
        add_filter('block_categories_all', [self::class, 'category']);
    }

    public static function registerTypes(): void
    {
        $file = dirname(__DIR__, 3) . '/assets/editor-blocks.js';
        wp_register_script(self::SCRIPT, plugins_url('assets/editor-blocks.js', dirname(__DIR__, 3) . '/lavolta-core.php'), ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-core-data'], (string) filemtime($file), true);
        wp_localize_script(self::SCRIPT, 'lavoltaBlocks', self::texts());

        $supports = ['html' => false, 'reusable' => false, 'inserter' => false, 'customClassName' => false, 'contentRole' => true];
        foreach ([
            self::PHOTOS => [__('Foto della galleria', 'lavolta'), 'ids'],
            self::SERVICES => [__('Servizi', 'lavolta'), 'items'],
            self::PLACES => [__('Luoghi da vedere', 'lavolta'), 'items'],
        ] as $name => [$title, $attribute]) {
            register_block_type($name, [
                'api_version' => 3,
                'title' => $title,
                'category' => 'lavolta',
                'attributes' => [$attribute => ['type' => 'array', 'default' => [], 'role' => 'content']],
                'supports' => $supports,
                'editor_script_handles' => [self::SCRIPT],
                'render_callback' => '__return_empty_string',
            ]);
        }
    }

    /**
     * @param list<array<string, mixed>> $categories
     * @return list<array<string, mixed>>
     */
    public static function category(array $categories): array
    {
        return [...$categories, ['slug' => 'lavolta', 'title' => __('La Volta', 'lavolta')]];
    }

    /** The block as written in a page. @param array<string, mixed> $attributes */
    public static function markup(string $name, array $attributes): string
    {
        return '<!-- wp:' . $name . ' ' . ($attributes === [] ? '' : serialize_block_attributes($attributes) . ' ') . '/-->';
    }

    /** @return array<string, string|int> */
    private static function texts(): array
    {
        return [
            'photos' => __('Foto della galleria', 'lavolta'),
            'services' => __('Servizi', 'lavolta'),
            'places' => __('Luoghi da vedere', 'lavolta'),
            'choosePhotos' => __('Scegli le foto', 'lavolta'),
            'choosePhoto' => __('Scegli la foto', 'lavolta'),
            'removePhoto' => __('Togli la foto', 'lavolta'),
            'add' => __('Aggiungi', 'lavolta'),
            'remove' => __('Togli', 'lavolta'),
            'up' => __('Sposta su', 'lavolta'),
            'down' => __('Sposta giù', 'lavolta'),
            'name' => __('Nome', 'lavolta'),
            'text' => __('Testo', 'lavolta'),
            'where' => __('Dove si trova', 'lavolta'),
            'activity' => __('Cosa si fa', 'lavolta'),
            'minutes' => __('Minuti in auto (vuoto: non compare)', 'lavolta'),
            'km' => __('Chilometri (vuoto: non compare)', 'lavolta'),
            'maxPhotos' => SectionKinds::MAX_PHOTOS,
            'maxServices' => SectionKinds::MAX_SERVICES,
            'maxPlaces' => SectionKinds::MAX_PLACES,
        ];
    }
}
