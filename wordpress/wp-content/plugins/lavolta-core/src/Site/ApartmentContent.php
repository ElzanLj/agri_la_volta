<?php

declare(strict_types=1);

namespace LaVolta\Site;

use LaVolta\Media\MediaPaths;
use PDO;

/**
 * Adds the photos and the amenities to a list of apartments of the public pages with TWO queries, however many
 * apartments there are (no query per apartment).
 *
 *   'photos'         list of media rows, in gallery order, only those whose files exist (the first is the cover)
 *   'amenity_names'  list of strings in the language of the page: the catalogue amenities that are ACTIVE and assigned,
 *                    English name when there is one, otherwise the Italian one (a short label)
 */
final class ApartmentContent
{
    public function __construct(private PDO $db)
    {
    }

    /**
     * @param list<array<string, mixed>> $apartments rows with an 'id'
     * @return list<array<string, mixed>> the same rows plus 'photos' and 'amenity_names'
     */
    public function attach(array $apartments, string $locale): array
    {
        $ids = array_values(array_map(static fn (array $a): int => (int) $a['id'], $apartments));
        $photos = array_fill_keys($ids, []);
        $amenities = array_fill_keys($ids, []);

        if ($ids !== []) {
            $marks = implode(',', array_fill(0, count($ids), '?'));

            $stmt = $this->db->prepare(
                "SELECT p.apartment_id, m.* FROM {{apartment_photos}} p JOIN {{media}} m ON m.id = p.media_id
                  WHERE p.apartment_id IN ({$marks}) ORDER BY p.apartment_id, p.sort_order, p.id"
            );
            $stmt->execute($ids);
            foreach ($stmt->fetchAll() as $row) {
                if (MediaPaths::hasFiles($row)) {
                    $photos[(int) $row['apartment_id']][] = $row;
                }
            }

            $stmt = $this->db->prepare(
                "SELECT aa.apartment_id, a.name_it, a.name_en FROM {{apartment_amenities}} aa JOIN {{amenities}} a ON a.id = aa.amenity_id
                  WHERE aa.apartment_id IN ({$marks}) AND a.is_active = 1 ORDER BY a.sort_order, a.id"
            );
            $stmt->execute($ids);
            foreach ($stmt->fetchAll() as $row) {
                $english = trim((string) ($row['name_en'] ?? ''));
                $amenities[(int) $row['apartment_id']][] = ($locale === 'en' && $english !== '') ? $english : (string) $row['name_it'];
            }
        }

        foreach ($apartments as $i => $apartment) {
            $apartments[$i]['photos'] = $photos[(int) $apartment['id']];
            $apartments[$i]['amenity_names'] = $amenities[(int) $apartment['id']];
        }
        return $apartments;
    }

    /** Public path (with the installation prefix) of the cover's 1200 px variant, for og:image; null without a usable photo. */
    public static function coverPath(array $apartment): ?string
    {
        return self::cover($apartment)['path'] ?? null;
    }

    /**
     * The same variant with its size in pixels.
     *
     * @return ?array{path: string, width: int, height: int}
     */
    public static function cover(array $apartment): ?array
    {
        $cover = $apartment['photos'][0] ?? null;
        if (!is_array($cover)) {
            return null;
        }
        $widths = array_values(array_filter(array_map('intval', explode(',', (string) $cover['variant_widths']))));
        sort($widths);
        $pick = $widths[0] ?? 0;
        foreach ($widths as $width) {
            if ($width <= 1200) {
                $pick = $width;
            }
        }
        if ($pick <= 0) {
            return null;
        }
        return [
            'path' => MediaPaths::variantUrlPath((string) $cover['file_key'], $pick, 'jpg'),
            'width' => $pick,
            'height' => (int) round((int) $cover['height'] * $pick / max(1, (int) $cover['width'])),
        ];
    }
}
