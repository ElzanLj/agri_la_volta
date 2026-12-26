<?php

declare(strict_types=1);

namespace LaVolta\Service;

use LaVolta\Database\RowVersion;
use LaVolta\Database\TransactionRunner;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\StateException;
use LaVolta\Domain\ValidationException;
use LaVolta\Support\AuditLog;
use LaVolta\Support\SafeUrl;
use PDO;

/**
 * The fixed pages of the public site and their text sections (Admin > Pagine, prompt 21).
 *
 * - The seven pages are rows inserted by the migration: a page is never created, renamed or deleted from here, and its URL
 *   lives in LaVolta\Site\Routes. Only home, farm, around, privacy and cookies take sections (contact and apartments: title,
 *   introduction and search-engine texts only).
 * - Every action names the page AND the section: a section of another page is "not found" (changing an id in a form can
 *   never touch another page).
 * - Page and section carry a row_version (optimistic lock): a second person saving an old form is refused.
 * - The texts are plain text. Limits are those of docs/CAMPI_CONTENUTI.md.
 */
final class PageAdminService
{
    public const PAGE_KEYS = ['home', 'farm', 'apartments', 'around', 'contact', 'privacy', 'cookies'];
    public const SECTION_PAGES = ['home', 'farm', 'around', 'privacy', 'cookies'];
    public const DRAFT_PAGES = ['privacy', 'cookies'];
    public const MAX_SECTIONS = 30;

    /**
     * Text the importer of migration 0013 puts at the start of a title: a proposal nobody has checked ("[DA VERIFICARE]", from the
     * old site) or a place to fill ("[DA SCRIVERE]"). A section whose Italian title still holds one can NOT be made visible, so
     * a proposal never reaches the public site by a forgotten click (prompt 22, D5). Writing the real title removes the block.
     */
    public const PROPOSAL_MARKERS = ['[DA VERIFICARE]', '[DA SCRIVERE]'];
    /** After this many days without a change a proposal is shown in red (the checklist of prompt 25 reuses the count). */
    public const PROPOSAL_OVERDUE_DAYS = 30;

    public const TITLE_MAX = 120;
    public const INTRO_MAX = 1000;
    public const META_TITLE_MAX = 120;
    public const META_DESCRIPTION_MAX = 300;
    public const BODY_MAX = 5000;
    public const LINK_TEXT_MAX = 60;

    /** Advice only (shown under the field, never an error). */
    public const META_TITLE_ADVISED = 60;
    public const META_DESCRIPTION_ADVISED = 155;

    private TransactionRunner $tx;
    private AuditLog $audit;

    public function __construct(private PDO $db)
    {
        $this->tx = new TransactionRunner($db);
        $this->audit = new AuditLog($db);
    }

    // === Reading ================================================================

    /** True when a title still holds a proposal marker (any letter case; the same match as the LIKE in proposals()). */
    public static function isProposal(string $title): bool
    {
        foreach (self::PROPOSAL_MARKERS as $marker) {
            if (mb_stripos($title, $marker) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * The proposals still to check or to write (sections whose Italian title holds a marker), shown or not: how many, and for how
     * many days the oldest has been left untouched. Nothing is ever deleted or changed because of the age.
     *
     * @return array{count: int, oldest_days: int, overdue: bool}
     */
    public function proposals(): array
    {
        $where = implode(' OR ', array_fill(0, count(self::PROPOSAL_MARKERS), 't.title LIKE ?'));
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) AS c, COALESCE(MAX(DATEDIFF(NOW(), s.updated_at)), 0) AS days
               FROM {{page_sections}} s JOIN {{page_section_translations}} t ON t.section_id = s.id AND t.locale = 'it'
              WHERE $where"
        );
        $stmt->execute(array_map(static fn (string $marker): string => '%' . $marker . '%', self::PROPOSAL_MARKERS));
        $row = $stmt->fetch();
        $days = (int) ($row['days'] ?? 0);
        return ['count' => (int) ($row['c'] ?? 0), 'oldest_days' => $days, 'overdue' => $days >= self::PROPOSAL_OVERDUE_DAYS];
    }

    /** @return list<array<string, mixed>> the seven pages in site order, with the Italian title written (if any) and the section counts */
    public function pages(): array
    {
        $rows = $this->db->query(
            'SELECT p.*, t.title AS title_it, t.meta_description AS meta_description_it,
                    (SELECT COUNT(*) FROM {{page_sections}} s WHERE s.page_key = p.page_key) AS sections,
                    (SELECT COUNT(*) FROM {{page_sections}} s WHERE s.page_key = p.page_key AND s.is_visible = 1) AS visible_sections
               FROM {{pages}} p LEFT JOIN {{page_translations}} t ON t.page_key = p.page_key AND t.locale = \'it\''
        )->fetchAll();
        $byKey = [];
        foreach ($rows as $row) {
            $byKey[(string) $row['page_key']] = $row;
        }
        $ordered = [];
        foreach (self::PAGE_KEYS as $key) {
            if (isset($byKey[$key])) {
                $ordered[] = $byKey[$key];
            }
        }
        return $ordered;
    }

    /** @return array<string, mixed>|null the page row plus 'values' (the form fields as stored) */
    public function page(string $key): ?array
    {
        if (!in_array($key, self::PAGE_KEYS, true)) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT * FROM {{pages}} WHERE page_key = ?');
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        $row['values'] = $this->pageValues($row, $this->translations($key));
        $row['takes_sections'] = in_array($key, self::SECTION_PAGES, true);
        return $row;
    }

    /** @return list<array<string, mixed>> the sections in order, each with its form 'values', its photograph ('media') and 'missing_en' */
    public function sections(string $key): array
    {
        $stmt = $this->db->prepare('SELECT * FROM {{page_sections}} WHERE page_key = ? ORDER BY sort_order, id');
        $stmt->execute([$key]);
        $sections = $stmt->fetchAll();
        if ($sections === []) {
            return [];
        }
        $ids = array_map(static fn (array $s): int => (int) $s['id'], $sections);
        $stmt = $this->db->prepare('SELECT * FROM {{page_section_translations}} WHERE section_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $stmt->execute($ids);
        $translations = [];
        foreach ($stmt->fetchAll() as $row) {
            $translations[(int) $row['section_id']][(string) $row['locale']] = $row;
        }
        $mediaIds = array_values(array_unique(array_filter(array_map(static fn (array $s): ?int => $s['media_id'] === null ? null : (int) $s['media_id'], $sections))));
        $media = [];
        if ($mediaIds !== []) {
            $stmt = $this->db->prepare('SELECT * FROM {{media}} WHERE id IN (' . implode(',', array_fill(0, count($mediaIds), '?')) . ')');
            $stmt->execute($mediaIds);
            foreach ($stmt->fetchAll() as $row) {
                $media[(int) $row['id']] = $row;
            }
        }
        foreach ($sections as $i => $section) {
            $values = $this->sectionValues($section, $translations[(int) $section['id']] ?? []);
            $sections[$i]['values'] = $values;
            $sections[$i]['media'] = $section['media_id'] === null ? null : ($media[(int) $section['media_id']] ?? null);
            $sections[$i]['missing_en'] = $this->missingEnglish($values);
        }
        return $sections;
    }

    /** @return array<string, mixed>|null the section row plus 'values', only if it belongs to THIS page */
    public function section(string $pageKey, int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM {{page_sections}} WHERE id = ? AND page_key = ?');
        $stmt->execute([$id, $pageKey]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT * FROM {{page_section_translations}} WHERE section_id = ?');
        $stmt->execute([$id]);
        $translations = [];
        foreach ($stmt->fetchAll() as $t) {
            $translations[(string) $t['locale']] = $t;
        }
        $row['values'] = $this->sectionValues($row, $translations);
        return $row;
    }

    /** @return list<array<string, mixed>> the photographs of the library, newest first, for the choice lists */
    public function mediaChoices(): array
    {
        return $this->db->query('SELECT id, alt_it FROM {{media}} ORDER BY id DESC')->fetchAll();
    }

    // === Page ===================================================================

    /**
     * @param array<string, mixed> $input title_it/en, intro_it/en, meta_title_it/en, meta_description_it/en, is_draft, hero_media_id
     * @return bool false when nothing changed
     * @throws ValidationException|StaleVersionException|StateException|BusyException
     */
    public function updatePage(string $key, array $input, int $expectedVersion): bool
    {
        if (!in_array($key, self::PAGE_KEYS, true)) {
            throw new StateException('page_not_found');
        }
        $clean = $this->validatePage($key, $input);
        return (bool) $this->tx->run(function () use ($key, $clean, $expectedVersion): bool {
            $stmt = $this->db->prepare('SELECT * FROM {{pages}} WHERE page_key = ? FOR UPDATE');
            $stmt->execute([$key]);
            $row = $stmt->fetch();
            if (!is_array($row)) {
                throw new StateException('page_not_found');
            }
            if ((int) $row['row_version'] !== $expectedVersion) {
                throw new StaleVersionException();
            }
            if ($clean['hero_media_id'] !== null) {
                $stmt = $this->db->prepare('SELECT 1 FROM {{media}} WHERE id = ?');
                $stmt->execute([$clean['hero_media_id']]);
                if ($stmt->fetchColumn() === false) {
                    throw new ValidationException(['hero_media_id' => 'media_not_found']);
                }
            }
            $old = $this->pageValues($row, $this->translations($key));
            $new = $this->storedPageValues($clean);
            if ($old === $new) {
                return false;
            }
            RowVersion::update($this->db, 'pages', 'page_key', $key, ['is_draft' => $clean['is_draft'], 'hero_media_id' => $clean['hero_media_id']], $expectedVersion);
            $upsert = $this->db->prepare(
                'INSERT INTO {{page_translations}} (page_key, locale, title, intro, meta_title, meta_description) VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE title = VALUES(title), intro = VALUES(intro), meta_title = VALUES(meta_title), meta_description = VALUES(meta_description)'
            );
            foreach (['it', 'en'] as $locale) {
                $upsert->execute([$key, $locale, $clean['title_' . $locale], $clean['intro_' . $locale], $clean['meta_title_' . $locale], $clean['meta_description_' . $locale]]);
            }
            $this->audit->record('page', (int) $row['id'], 'updated', 'Pagina modificata: ' . $key, ['page_key' => $key] + $old, ['page_key' => $key] + $new);
            return true;
        });
    }

    // === Sections ===============================================================

    /**
     * @param array<string, mixed> $input title_it/en, body_it/en, link_text_it/en, link_url, media_id, is_visible
     * @return int the new section id
     * @throws ValidationException|StateException|BusyException
     */
    public function addSection(string $pageKey, array $input): int
    {
        if (!in_array($pageKey, self::SECTION_PAGES, true)) {
            throw new StateException('page_no_sections');
        }
        $clean = $this->validateSection($input);
        return (int) $this->tx->run(function () use ($pageKey, $clean): int {
            $this->lockPage($pageKey);
            $this->assertMediaExists($clean['media_id']);
            $stmt = $this->db->prepare('SELECT COUNT(*), COALESCE(MAX(sort_order), 0) FROM {{page_sections}} WHERE page_key = ?');
            $stmt->execute([$pageKey]);
            [$count, $last] = array_map('intval', $stmt->fetch(PDO::FETCH_NUM));
            if ($count >= self::MAX_SECTIONS) {
                throw new StateException('sections_full');
            }
            $this->db->prepare('INSERT INTO {{page_sections}} (page_key, sort_order, is_visible, media_id, link_url) VALUES (?, ?, ?, ?, ?)')
                ->execute([$pageKey, $last + 10, $clean['is_visible'], $clean['media_id'], $clean['link_url']]);
            $id = (int) $this->db->lastInsertId();
            $this->writeSectionTranslations($id, $clean);
            $this->audit->record('page_section', $id, 'created', 'Sezione aggiunta alla pagina ' . $pageKey, null, ['page_key' => $pageKey] + $this->storedSectionValues($clean));
            return $id;
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return bool false when nothing changed
     * @throws ValidationException|StaleVersionException|StateException|BusyException
     */
    public function updateSection(string $pageKey, int $id, array $input, int $expectedVersion): bool
    {
        $clean = $this->validateSection($input);
        return (bool) $this->tx->run(function () use ($pageKey, $id, $clean, $expectedVersion): bool {
            $row = $this->lockSection($pageKey, $id);
            if ((int) $row['row_version'] !== $expectedVersion) {
                throw new StaleVersionException();
            }
            $this->assertMediaExists($clean['media_id']);
            $old = $this->sectionValues($row, $this->sectionTranslations($id));
            $new = $this->storedSectionValues($clean);
            if ($old === $new) {
                return false;
            }
            RowVersion::update($this->db, 'page_sections', 'id', $id, ['is_visible' => $clean['is_visible'], 'media_id' => $clean['media_id'], 'link_url' => $clean['link_url']], $expectedVersion);
            $this->writeSectionTranslations($id, $clean);
            $this->audit->record('page_section', $id, 'updated', 'Sezione modificata (pagina ' . $pageKey . ')', ['page_key' => $pageKey] + $old, ['page_key' => $pageKey] + $new);
            return true;
        });
    }

    /**
     * Shows or hides a section. Showing needs a title and some text or a photograph. Raises the section's version, so a form
     * opened before is refused.
     *
     * @throws ValidationException|StateException|BusyException
     */
    public function setVisible(string $pageKey, int $id, bool $visible): void
    {
        $this->tx->run(function () use ($pageKey, $id, $visible): void {
            $row = $this->lockSection($pageKey, $id);
            if ((int) $row['is_visible'] === (int) $visible) {
                return;
            }
            if ($visible) {
                $values = $this->sectionValues($row, $this->sectionTranslations($id));
                $errors = $this->visibilityErrors($values['title_it'], $values['body_it'], $row['media_id'] === null ? null : (int) $row['media_id']);
                if ($errors !== []) {
                    throw new ValidationException($errors);
                }
            }
            $this->db->prepare('UPDATE {{page_sections}} SET is_visible = ?, row_version = row_version + 1 WHERE id = ?')->execute([(int) $visible, $id]);
            $this->audit->record('page_section', $id, $visible ? 'shown' : 'hidden', 'Sezione ' . ($visible ? 'mostrata' : 'nascosta') . ' (pagina ' . $pageKey . ')');
        });
    }

    /** @param 'up'|'down' $direction @throws StateException|BusyException */
    public function move(string $pageKey, int $id, string $direction): void
    {
        $this->tx->run(function () use ($pageKey, $id, $direction): void {
            $this->lockPage($pageKey);
            $stmt = $this->db->prepare('SELECT id FROM {{page_sections}} WHERE page_key = ? ORDER BY sort_order, id');
            $stmt->execute([$pageKey]);
            $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            $position = array_search($id, $ids, true);
            if ($position === false) {
                throw new StateException('section_not_found'); // not a section of THIS page
            }
            $target = $direction === 'up' ? $position - 1 : $position + 1;
            if ($target < 0 || $target >= count($ids)) {
                return;
            }
            [$ids[$position], $ids[$target]] = [$ids[$target], $ids[$position]];
            $update = $this->db->prepare('UPDATE {{page_sections}} SET sort_order = ? WHERE id = ? AND page_key = ?');
            foreach ($ids as $index => $sectionId) {
                $update->execute([($index + 1) * 10, $sectionId, $pageKey]);
            }
            $this->audit->record('page_section', $id, 'moved', 'Sezione spostata ' . ($direction === 'up' ? 'su' : 'giù') . ' (pagina ' . $pageKey . ')');
        });
    }

    /** @throws StateException|BusyException */
    public function deleteSection(string $pageKey, int $id): void
    {
        $this->tx->run(function () use ($pageKey, $id): void {
            $row = $this->lockSection($pageKey, $id);
            $old = $this->sectionValues($row, $this->sectionTranslations($id));
            $this->db->prepare('DELETE FROM {{page_sections}} WHERE id = ? AND page_key = ?')->execute([$id, $pageKey]);
            $this->audit->record('page_section', $id, 'deleted', 'Sezione eliminata (pagina ' . $pageKey . ')', ['page_key' => $pageKey] + $old, null);
        });
    }

    /** @return list<string> where a photograph is used by pages ("Pagina Dintorni, sezione «Le terme»"), for Foto > Elimina */
    public function mediaUsages(int $mediaId): array
    {
        $names = ['home' => 'Home', 'farm' => 'L\'agriturismo', 'apartments' => 'Appartamenti', 'around' => 'Dintorni', 'contact' => 'Contatti', 'privacy' => 'Privacy', 'cookies' => 'Cookie'];
        $usages = [];
        $stmt = $this->db->prepare('SELECT page_key FROM {{pages}} WHERE hero_media_id = ?');
        $stmt->execute([$mediaId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $key) {
            $usages[] = 'Pagina ' . ($names[$key] ?? $key) . ' (foto principale)';
        }
        $stmt = $this->db->prepare(
            'SELECT s.id, s.page_key, t.title FROM {{page_sections}} s LEFT JOIN {{page_section_translations}} t ON t.section_id = s.id AND t.locale = \'it\'
              WHERE s.media_id = ? ORDER BY s.page_key, s.sort_order, s.id'
        );
        $stmt->execute([$mediaId]);
        foreach ($stmt->fetchAll() as $row) {
            $title = trim((string) ($row['title'] ?? ''));
            $usages[] = 'Pagina ' . ($names[$row['page_key']] ?? $row['page_key']) . ', sezione ' . ($title === '' ? 'senza titolo' : '«' . $title . '»');
        }
        return $usages;
    }

    // === Internals ==============================================================

    /** @return array<string, mixed> @throws StateException */
    private function lockPage(string $key): array
    {
        $stmt = $this->db->prepare('SELECT * FROM {{pages}} WHERE page_key = ? FOR UPDATE');
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new StateException('page_not_found');
        }
        return $row;
    }

    /** @return array<string, mixed> the section, locked, only if it belongs to the page @throws StateException */
    private function lockSection(string $pageKey, int $id): array
    {
        $stmt = $this->db->prepare('SELECT * FROM {{page_sections}} WHERE id = ? AND page_key = ? FOR UPDATE');
        $stmt->execute([$id, $pageKey]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new StateException('section_not_found');
        }
        return $row;
    }

    /** @throws ValidationException */
    private function assertMediaExists(?int $mediaId): void
    {
        if ($mediaId === null) {
            return;
        }
        $stmt = $this->db->prepare('SELECT 1 FROM {{media}} WHERE id = ?');
        $stmt->execute([$mediaId]);
        if ($stmt->fetchColumn() === false) {
            throw new ValidationException(['media_id' => 'media_not_found']);
        }
    }

    /** @return array<string, array<string, mixed>> locale => row */
    private function translations(string $key): array
    {
        $stmt = $this->db->prepare('SELECT * FROM {{page_translations}} WHERE page_key = ?');
        $stmt->execute([$key]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(string) $row['locale']] = $row;
        }
        return $out;
    }

    /** @return array<string, array<string, mixed>> */
    private function sectionTranslations(int $id): array
    {
        $stmt = $this->db->prepare('SELECT * FROM {{page_section_translations}} WHERE section_id = ?');
        $stmt->execute([$id]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(string) $row['locale']] = $row;
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, array<string, mixed>> $translations
     * @return array<string, string|int|null> the page as stored: '' for an empty text
     */
    private function pageValues(array $row, array $translations): array
    {
        $values = ['is_draft' => (int) $row['is_draft'], 'hero_media_id' => $row['hero_media_id'] === null ? null : (int) $row['hero_media_id']];
        foreach (['it', 'en'] as $locale) {
            foreach (['title', 'intro', 'meta_title', 'meta_description'] as $field) {
                $values[$field . '_' . $locale] = (string) ($translations[$locale][$field] ?? '');
            }
        }
        return $values;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, array<string, mixed>> $translations
     * @return array<string, string|int|null>
     */
    private function sectionValues(array $row, array $translations): array
    {
        $values = [
            'is_visible' => (int) $row['is_visible'],
            'media_id' => $row['media_id'] === null ? null : (int) $row['media_id'],
            'link_url' => (string) ($row['link_url'] ?? ''),
        ];
        foreach (['it', 'en'] as $locale) {
            foreach (['title', 'body', 'link_text'] as $field) {
                $values[$field . '_' . $locale] = (string) ($translations[$locale][$field] ?? '');
            }
        }
        return $values;
    }

    /** @param array<string, mixed> $values @return list<string> the fields filled in Italian that have no English text */
    private function missingEnglish(array $values): array
    {
        $missing = [];
        foreach (['title', 'body', 'link_text'] as $field) {
            if ($values[$field . '_it'] !== '' && $values[$field . '_en'] === '') {
                $missing[] = $field;
            }
        }
        return $missing;
    }

    /**
     * @param array<string, mixed> $clean
     * @return array<string, string|int|null> as pageValues() returns it
     */
    private function storedPageValues(array $clean): array
    {
        $values = ['is_draft' => $clean['is_draft'], 'hero_media_id' => $clean['hero_media_id']];
        foreach (['it', 'en'] as $locale) {
            foreach (['title', 'intro', 'meta_title', 'meta_description'] as $field) {
                $values[$field . '_' . $locale] = (string) ($clean[$field . '_' . $locale] ?? '');
            }
        }
        return $values;
    }

    /**
     * @param array<string, mixed> $clean
     * @return array<string, string|int|null> as sectionValues() returns it
     */
    private function storedSectionValues(array $clean): array
    {
        $values = ['is_visible' => $clean['is_visible'], 'media_id' => $clean['media_id'], 'link_url' => (string) ($clean['link_url'] ?? '')];
        foreach (['it', 'en'] as $locale) {
            foreach (['title', 'body', 'link_text'] as $field) {
                $values[$field . '_' . $locale] = (string) ($clean[$field . '_' . $locale] ?? '');
            }
        }
        return $values;
    }

    /** @param array<string, mixed> $clean */
    private function writeSectionTranslations(int $id, array $clean): void
    {
        $upsert = $this->db->prepare(
            'INSERT INTO {{page_section_translations}} (section_id, locale, title, body, link_text) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE title = VALUES(title), body = VALUES(body), link_text = VALUES(link_text)'
        );
        foreach (['it', 'en'] as $locale) {
            $upsert->execute([$id, $locale, $clean['title_' . $locale], $clean['body_' . $locale], $clean['link_text_' . $locale]]);
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed> text fields are string|null (null = empty)
     * @throws ValidationException
     */
    private function validatePage(string $key, array $input): array
    {
        $errors = [];
        $clean = [];
        $limits = ['title' => self::TITLE_MAX, 'intro' => self::INTRO_MAX, 'meta_title' => self::META_TITLE_MAX, 'meta_description' => self::META_DESCRIPTION_MAX];
        foreach (['it', 'en'] as $locale) {
            foreach ($limits as $field => $max) {
                $name = $field . '_' . $locale;
                $clean[$name] = $this->line($input[$name] ?? null, $max, $name, $errors, $field . '_too_long');
            }
        }
        $clean['is_draft'] = in_array($key, self::DRAFT_PAGES, true) && filter_var($input['is_draft'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;

        $hero = is_string($input['hero_media_id'] ?? null) ? trim($input['hero_media_id']) : '';
        $clean['hero_media_id'] = null;
        if ($hero !== '') {
            if ($key !== 'home' || preg_match('/^[1-9]\d{0,9}\z/', $hero) !== 1) {
                $errors['hero_media_id'] = 'media_not_found';
            } else {
                $clean['hero_media_id'] = (int) $hero;
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return $clean;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws ValidationException
     */
    private function validateSection(array $input): array
    {
        $errors = [];
        $clean = [];
        foreach (['it', 'en'] as $locale) {
            $clean['title_' . $locale] = $this->line($input['title_' . $locale] ?? null, self::TITLE_MAX, 'title_' . $locale, $errors, 'title_too_long');
            $clean['body_' . $locale] = $this->block($input['body_' . $locale] ?? null, self::BODY_MAX, 'body_' . $locale, $errors);
            $clean['link_text_' . $locale] = $this->line($input['link_text_' . $locale] ?? null, self::LINK_TEXT_MAX, 'link_text_' . $locale, $errors, 'link_text_too_long');
        }

        $url = is_string($input['link_url'] ?? null) ? trim($input['link_url']) : '';
        $clean['link_url'] = $url === '' ? null : $url;
        if ($url !== '' && !SafeUrl::isValidHttps($url)) {
            $errors['link_url'] = 'invalid_url';
        }
        // The link is "all or nothing": address and Italian text together; the English text only with an address.
        if ($url !== '' && !isset($errors['link_url']) && $clean['link_text_it'] === null && !isset($errors['link_text_it'])) {
            $errors['link_text_it'] = 'link_incomplete';
        }
        if ($url === '' && $clean['link_text_it'] !== null) {
            $errors['link_url'] = 'link_incomplete';
        }
        if ($url === '' && $clean['link_text_en'] !== null) {
            $errors['link_text_en'] = 'link_incomplete';
        }

        $media = is_string($input['media_id'] ?? null) ? trim($input['media_id']) : '';
        $clean['media_id'] = null;
        if ($media !== '') {
            if (preg_match('/^[1-9]\d{0,9}\z/', $media) !== 1) {
                $errors['media_id'] = 'media_not_found';
            } else {
                $clean['media_id'] = (int) $media;
            }
        }

        $clean['is_visible'] = filter_var($input['is_visible'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        if ($clean['is_visible'] === 1) {
            $errors += $this->visibilityErrors((string) ($clean['title_it'] ?? ''), (string) ($clean['body_it'] ?? ''), $clean['media_id']);
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return $clean;
    }

    /** @return array<string, string> a visible section needs an Italian title and some text or a photograph */
    private function visibilityErrors(string $titleIt, string $bodyIt, ?int $mediaId): array
    {
        $errors = [];
        if ($titleIt === '') {
            $errors['title_it'] = 'section_title_required';
        } elseif (self::isProposal($titleIt)) {
            $errors['title_it'] = 'section_proposal';
        }
        if ($bodyIt === '' && $mediaId === null) {
            $errors['body_it'] = 'section_content_required';
        }
        return $errors;
    }

    /**
     * A one-line text: control characters removed, white space collapsed; null when empty.
     *
     * @param array<string, string> $errors
     */
    private function line(mixed $value, int $max, string $name, array &$errors, string $tooLong): ?string
    {
        $text = $this->cleanText($value, $name, $errors);
        if ($text === null) {
            return null;
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($text) > $max) {
            $errors[$name] = $tooLong;
        }
        return $text === '' ? null : $text;
    }

    /**
     * A long text: line breaks normalised to \n, control characters removed, trailing spaces of each line removed; null when empty.
     *
     * @param array<string, string> $errors
     */
    private function block(mixed $value, int $max, string $name, array &$errors): ?string
    {
        $text = $this->cleanText($value, $name, $errors);
        if ($text === null) {
            return null;
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = trim(implode("\n", array_map('rtrim', explode("\n", $text))));
        if (mb_strlen($text) > $max) {
            $errors[$name] = 'body_too_long';
        }
        return $text === '' ? null : $text;
    }

    /** @param array<string, string> $errors */
    private function cleanText(mixed $value, string $name, array &$errors): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            $errors[$name] = 'invalid_text';
            return null;
        }
        if (!mb_check_encoding($value, 'UTF-8')) {
            $errors[$name] = 'invalid_text';
            return null;
        }
        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
    }
}
