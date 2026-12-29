<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Admin\ErrorMessages;
use LaVolta\Service\PageAdminService;
use LaVolta\Support\AuditLog;
use LaVolta\Wp\Media\Library;
use LaVolta\Wp\Plugin;
use Throwable;
use WP_Error;
use WP_Post;
use WP_REST_Request;

defined('ABSPATH') || exit;

/**
 * The rules on what the editor saves in the fixed pages (the limits of PageAdminService), and the history entry
 * "Pagina X modificata". The editor saves through the REST API, which answers with the message; every other way
 * (quick edit, revisions, WP-CLI) keeps the content that was there when the new one breaks a rule.
 */
final class BlockRules
{
    /** page key => name in messages and history */
    public const NAMES = ['home' => 'Home', 'farm' => 'L\'agriturismo', 'apartments' => 'Appartamenti', 'around' => 'Dintorni', 'contact' => 'Contatti', 'privacy' => 'Privacy', 'cookies' => 'Cookie'];

    /** True while the converter writes the pages: it copies what was already validated, and records it once. */
    public static bool $converting = false;

    /** @var array<int, true> pages already recorded in this request */
    private static array $recorded = [];

    public static function register(): void
    {
        add_filter('rest_pre_insert_page', [self::class, 'checkRest'], 10, 2);
        add_filter('wp_insert_post_data', [self::class, 'keepValidContent'], 100, 2);
        add_action('post_updated', [self::class, 'recordPost'], 10, 3);
        add_action('added_post_meta', [self::class, 'recordMeta'], 10, 3);
        add_action('updated_post_meta', [self::class, 'recordMeta'], 10, 3);
        add_action('deleted_post_meta', [self::class, 'recordMeta'], 10, 3);
    }

    /**
     * @return list<string> what is wrong with the content of a page, in Italian; empty when it can be saved
     */
    public static function errors(string $key, string $content): array
    {
        $blocks = array_values(array_filter(
            parse_blocks($content),
            static fn (array $b): bool => $b['blockName'] !== null || trim((string) $b['innerHTML']) !== '',
        ));
        if ($blocks === []) {
            return [];
        }
        $kinds = SectionKinds::PAGES[$key] ?? [];
        if ($kinds === []) {
            return [ErrorMessages::forCode('page_no_sections')];
        }
        $errors = [];
        if (count($blocks) > PageAdminService::MAX_SECTIONS) {
            $errors[] = 'Una pagina può avere al massimo ' . PageAdminService::MAX_SECTIONS . ' sezioni.';
        }
        $number = 0;
        $apartments = 0;
        foreach ($blocks as $block) {
            if (!BlockContent::isSection($block)) {
                $errors[] = 'Tutto il contenuto deve stare dentro una sezione: aggiungila con «Sezione» e togli i blocchi fuori.';
                continue;
            }
            $number++;
            $kind = SectionKinds::of((string) ($block['attrs']['className'] ?? ''));
            if (!in_array($kind, $kinds, true)) {
                $errors[] = 'Sezione ' . $number . ': questo tipo di sezione non è ammesso in questa pagina.';
                continue;
            }
            $apartments += (int) ($kind === 'apartments');
            foreach (self::sectionErrors($block, $kind) as $error) {
                $errors[] = 'Sezione ' . $number . ': ' . $error;
            }
        }
        if ($apartments > 1) {
            $errors[] = 'La sezione degli appartamenti può comparire una volta sola.';
        }
        return array_values(array_unique($errors));
    }

    /**
     * @param mixed $post the post about to be written (stdClass), or an error already found
     * @return mixed
     */
    public static function checkRest($post, WP_REST_Request $request)
    {
        // An autosave of a published page is a revision: nothing of it is public.
        if (is_wp_error($post) || str_ends_with($request->get_route(), '/autosaves') || !isset($post->ID)) {
            return $post;
        }
        $page = Pages::definitionFor((int) $post->ID);
        if ($page === null) {
            return $post;
        }
        $errors = isset($post->post_content) ? self::errors($page['key'], (string) $post->post_content) : [];
        if (isset($post->post_title) && mb_strlen(trim((string) $post->post_title)) > PageAdminService::TITLE_MAX) {
            $errors[] = ErrorMessages::forCode('title_too_long');
        }
        if (isset($post->post_excerpt) && mb_strlen(trim((string) $post->post_excerpt)) > PageAdminService::INTRO_MAX) {
            $errors[] = ErrorMessages::forCode('intro_too_long');
        }
        $photo = (int) $request->get_param('featured_media');
        if ($photo > 0 && !in_array($page['key'], BlockContent::HERO_PAGES, true)) {
            $errors[] = 'La foto principale si imposta solo nella home e nella pagina della storia.';
        } elseif ($photo > 0 && (string) get_post_meta($photo, Library::META, true) === '') {
            $errors[] = ErrorMessages::forCode('media_not_found');
        }
        if ($errors === []) {
            if (isset($post->post_content)) {
                $post->post_content = SectionComments::named((string) $post->post_content);
            }
            return $post;
        }
        return new WP_Error('lavolta_content', 'Non salvato. ' . implode(' ', $errors), ['status' => 400]);
    }

    /**
     * @param array<string, mixed> $data slashed
     * @param array<string, mixed> $postarr
     * @return array<string, mixed>
     */
    public static function keepValidContent(array $data, array $postarr): array
    {
        $id = (int) ($postarr['ID'] ?? 0);
        $page = self::$converting ? null : Pages::definitionFor($id);
        if ($page === null) {
            return $data;
        }
        $new = wp_unslash((string) $data['post_content']);
        $old = (string) get_post_field('post_content', $id, 'raw');
        if ($new !== $old && self::errors($page['key'], $new) !== []) {
            Plugin::app()->logger->warning('Content of a page refused by the rules', ['page' => $page['key']]);
            $data['post_content'] = wp_slash($old);
        }
        return $data;
    }

    public static function recordPost(int $id, WP_Post $after, WP_Post $before): void
    {
        $old = [];
        $new = [];
        foreach (['post_title' => 'title', 'post_excerpt' => 'intro', 'post_content' => 'content'] as $field => $name) {
            if ($after->$field !== $before->$field) {
                $old[$name] = $before->$field;
                $new[$name] = $after->$field;
            }
        }
        if ($new !== []) {
            self::record($id, $old, $new);
        }
    }

    /**
     * @param int|array<int> $metaId
     */
    public static function recordMeta($metaId, int $id, string $key): void
    {
        $watched = [BlockContent::META_TITLE, BlockContent::META_DESCRIPTION, BlockContent::META_DRAFT, BlockContent::META_HEADING, BlockContent::META_KICKER, '_thumbnail_id'];
        if (in_array($key, $watched, true)) {
            self::record($id, null, [$key => get_post_meta($id, $key, true)]);
        }
    }

    /**
     * @param array<string, mixed>|null $old
     * @param array<string, mixed> $new
     */
    private static function record(int $id, ?array $old, array $new): void
    {
        $page = self::$converting || isset(self::$recorded[$id]) ? null : Pages::definitionFor($id);
        if ($page === null) {
            return;
        }
        self::$recorded[$id] = true;
        $where = ['page_key' => $page['key'], 'locale' => $page['locale']];
        try {
            (new AuditLog(Plugin::app()->db()))->record(
                'page',
                (int) array_search($page['key'], PageAdminService::PAGE_KEYS, true) + 1, // the ids of the table of the pages
                'updated',
                'Pagina ' . self::NAMES[$page['key']] . ($page['locale'] === 'it' ? '' : ' (inglese)') . ' modificata',
                $old === null ? null : $where + $old,
                $where + $new,
            );
        } catch (Throwable $e) {
            Plugin::app()->logger->error('Change of a page not recorded', ['exception' => $e]);
        }
    }

    /** The blocks a section of a kind may hold, besides its title and its paragraphs. */
    private const EXTRA_BLOCKS = [
        SectionKinds::PLAIN => ['core/list', 'core/image', 'core/buttons'],
        'welcome' => [],
        'gallery' => [Blocks::PHOTOS],
        'apartments' => [],
        'services' => [Blocks::SERVICES],
        'band' => ['core/image', 'core/buttons'],
        'feature' => ['core/image', 'core/buttons'],
        'mosaic' => ['core/group'],
        'where' => [],
        'places' => ['core/image', Blocks::PLACES],
    ];

    /**
     * @param array<string, mixed> $section
     * @return list<string>
     */
    private static function sectionErrors(array $section, string $kind): array
    {
        $errors = [];
        $count = [];
        $tiles = 0;
        $blocks = [$section];
        while ($blocks !== []) {
            $block = array_shift($blocks);
            $visibility = $block['attrs']['metadata']['blockVisibility'] ?? null;
            if ($visibility !== null && !is_bool($visibility)) {
                $errors[] = 'Un blocco si può nascondere solo del tutto, non per singoli schermi.';
            }
            $tile = self::isTile($block);
            $isSection = $block === $section;
            foreach ($block['innerBlocks'] as $inner) {
                $allowed = match (true) {
                    $isSection => ['core/heading', 'core/paragraph', ...self::EXTRA_BLOCKS[$kind]],
                    $tile => ['core/heading', 'core/paragraph', 'core/image'],
                    $block['blockName'] === 'core/list' => ['core/list-item'],
                    $block['blockName'] === 'core/buttons' => ['core/button'],
                    default => [],
                };
                if (!in_array($inner['blockName'], $allowed, true) || ($isSection && $inner['blockName'] === 'core/group' && !self::isTile($inner))) {
                    $errors[] = match (true) {
                        $block['blockName'] === 'core/list-item' => 'Gli elenchi dentro un elenco non sono ammessi.',
                        $kind === SectionKinds::PLAIN => 'Contiene un blocco non ammesso (sono ammessi: titolo, paragrafo, elenco, una foto e un pulsante).',
                        default => 'Contiene un blocco non ammesso in questo tipo di sezione.',
                    };
                    continue;
                }
                if (self::isTile($inner)) {
                    $tiles++;
                } elseif (!$tile) {
                    $count[$inner['blockName']] = ($count[$inner['blockName']] ?? 0) + 1;
                }
                $blocks[] = $inner;
            }
            if ($block['blockName'] === 'core/heading' && (int) ($block['attrs']['level'] ?? 2) !== 2 && (int) ($block['attrs']['level'] ?? 2) !== 3) {
                $errors[] = 'Il titolo della sezione deve essere di livello 2 (H2).';
            }
            if ($block['blockName'] === 'core/image') {
                $photo = (int) ($block['attrs']['id'] ?? 0);
                $chosen = $photo > 0 || str_contains((string) $block['innerHTML'], 'src=');
                if ($chosen && !self::isPhotograph($photo)) {
                    $errors[] = self::NOT_OURS;
                }
            }
            $errors = [...$errors, ...self::attributeErrors($block)];
        }
        // The title of a section is level 2; that of a tile of the mosaic level 3.
        foreach ($section['innerBlocks'] as $inner) {
            if ($inner['blockName'] === 'core/heading' && (int) ($inner['attrs']['level'] ?? 2) !== 2) {
                $errors[] = 'Il titolo della sezione deve essere di livello 2 (H2).';
            }
        }
        if (($count['core/heading'] ?? 0) > 1) {
            $errors[] = 'Ha più di un titolo: ogni sezione ne ha uno solo.';
        }
        if (($count['core/image'] ?? 0) > 1 || ($count['core/buttons'] ?? 0) > 1 || self::buttonCount($section) > 1) {
            $errors[] = 'Al massimo una foto e un pulsante per sezione.';
        }
        foreach ([Blocks::PHOTOS, Blocks::SERVICES, Blocks::PLACES] as $name) {
            if (($count[$name] ?? 0) > 1) {
                $errors[] = 'Ogni elenco (foto, servizi, luoghi) compare una volta sola nella sezione.';
            }
        }
        if ($tiles > SectionKinds::MAX_TILES) {
            $errors[] = 'Al massimo ' . SectionKinds::MAX_TILES . ' riquadri.';
        }
        return [...$errors, ...self::textErrors($section, $kind)];
    }

    private const NOT_OURS = 'Le foto si scelgono dalla libreria del sito (caricate da Sito › Foto).';

    private static function isPhotograph(mixed $attachment): bool
    {
        return is_int($attachment) && $attachment > 0 && (string) get_post_meta($attachment, Library::META, true) !== '';
    }

    /** @param array<string, mixed> $block */
    private static function isTile(array $block): bool
    {
        return ($block['blockName'] ?? null) === 'core/group'
            && BlockContent::hasClass((string) ($block['attrs']['className'] ?? ''), BlockContent::TILE_CLASS);
    }

    /** @param array<string, mixed> $section */
    private static function buttonCount(array $section): int
    {
        $number = 0;
        foreach ($section['innerBlocks'] as $inner) {
            if ($inner['blockName'] === 'core/buttons') {
                $number += count($inner['innerBlocks']);
            }
        }
        return $number;
    }

    /**
     * What the blocks of the plugin hold: numbers, lengths, photographs of the library.
     *
     * @param array<string, mixed> $block
     * @return list<string>
     */
    private static function attributeErrors(array $block): array
    {
        $name = $block['blockName'];
        if (!in_array($name, [Blocks::PHOTOS, Blocks::SERVICES, Blocks::PLACES], true)) {
            return [];
        }
        $errors = [];
        $list = $block['attrs'][$name === Blocks::PHOTOS ? 'ids' : 'items'] ?? [];
        $max = [Blocks::PHOTOS => SectionKinds::MAX_PHOTOS, Blocks::SERVICES => SectionKinds::MAX_SERVICES, Blocks::PLACES => SectionKinds::MAX_PLACES][$name];
        if (!is_array($list)) {
            return ['I valori di un elenco non sono leggibili.'];
        }
        if (count($list) > $max) {
            $errors[] = 'Un elenco ha troppe voci (massimo ' . $max . ').';
        }
        foreach ($list as $item) {
            if ($name === Blocks::PHOTOS) {
                if (!self::isPhotograph($item)) {
                    $errors[] = self::NOT_OURS;
                }
                continue;
            }
            if (!is_array($item)) {
                $errors[] = 'I valori di un elenco non sono leggibili.';
                continue;
            }
            $limits = $name === Blocks::SERVICES
                ? ['name' => ['Il nome di un servizio', SectionKinds::SERVICE_NAME_MAX], 'text' => ['Il testo di un servizio', SectionKinds::SERVICE_TEXT_MAX]]
                : [
                    'name' => ['Il nome di un luogo', SectionKinds::PLACE_NAME_MAX], 'where' => ['«Dove si trova»', SectionKinds::PLACE_WHERE_MAX],
                    'activity' => ['«Cosa si fa»', SectionKinds::PLACE_ACTIVITY_MAX], 'text' => ['Il testo di un luogo', SectionKinds::PLACE_TEXT_MAX],
                ];
            foreach ($limits as $field => [$label, $length]) {
                if (mb_strlen(BlockContent::plain($item[$field] ?? '')) > $length) {
                    $errors[] = $label . ' supera i ' . $length . ' caratteri.';
                }
            }
            if ($name === Blocks::PLACES) {
                foreach (['minutes' => ['I minuti in auto', SectionKinds::PLACE_MINUTES_MAX], 'km' => ['I chilometri', SectionKinds::PLACE_KM_MAX]] as $field => [$label, $length]) {
                    $value = $item[$field] ?? null;
                    if ($value !== null && (!is_int($value) || $value < 0 || $value > $length)) {
                        $errors[] = $label . ' devono essere un numero da 0 a ' . $length . '.';
                    }
                }
                if (isset($item['photo']) && !self::isPhotograph($item['photo'])) {
                    $errors[] = self::NOT_OURS;
                }
            }
        }
        return array_values(array_unique($errors));
    }

    /**
     * Limits and what a section must have to be shown, on the same data the public site reads.
     *
     * @param array<string, mixed> $block
     * @return list<string>
     */
    private static function textErrors(array $block, string $kind): array
    {
        $section = BlockContent::sections(serialize_block($block))[0];
        $errors = [];
        foreach ([$section, ...$section['tiles']] as $part) {
            if (mb_strlen($part['title']) > PageAdminService::TITLE_MAX) {
                $errors[] = ErrorMessages::forCode('title_too_long');
            }
            $body = implode("\n\n", array_map(
                static fn (array $b): string => ($b['type'] === 'ul' ? '- ' : '') . implode($b['type'] === 'ul' ? "\n- " : "\n", $b['lines']),
                $part['blocks'],
            ));
            if (mb_strlen($body) > PageAdminService::BODY_MAX) {
                $errors[] = ErrorMessages::forCode('body_too_long');
            }
        }
        if (mb_strlen($section['kicker']) > SectionKinds::KICKER_MAX) {
            $errors[] = 'L\'occhiello supera i ' . SectionKinds::KICKER_MAX . ' caratteri.';
        }
        if (mb_strlen($section['note']) > SectionKinds::NOTE_MAX) {
            $errors[] = 'La frase in evidenza supera i ' . SectionKinds::NOTE_MAX . ' caratteri.';
        }
        if (mb_strlen($section['link_text']) > PageAdminService::LINK_TEXT_MAX) {
            $errors[] = ErrorMessages::forCode('link_text_too_long');
        }
        if ($section['link_url'] !== '' && !SectionKinds::isLink($section['link_url'])) {
            $errors[] = ErrorMessages::forCode('invalid_url');
        }
        if (($section['link_url'] === '') !== ($section['link_text'] === '')) {
            $errors[] = ErrorMessages::forCode('link_incomplete');
        }
        if (!$section['hidden']) {
            if ($section['title'] === '') {
                $errors[] = 'Una sezione visibile ha bisogno di un titolo (oppure nascondila).';
            } elseif (PageAdminService::isProposal($section['title'])) {
                $errors[] = ErrorMessages::forCode('section_proposal');
            }
            $empty = match ($kind) {
                SectionKinds::PLAIN, 'welcome', 'band', 'feature' => $section['blocks'] === [] && $section['image'] === 0,
                'services', 'places' => $section['items'] === [],
                default => false, // apartments, where, gallery (empty until photographs are chosen) and mosaic are complete with their title
            };
            if ($empty) {
                $errors[] = 'Una sezione visibile ha bisogno di un testo o di una foto (oppure nascondila).';
            }
        }
        return $errors;
    }
}
