<?php
/**
 * Comparison of the apartments, built from their data (nothing is typed twice). On a phone the table scrolls
 * sideways inside its own container.
 *
 * @var list<array<string, mixed>> $apartments
 */

use LaVolta\Domain\Money;
use LaVolta\Site\Locale;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$locale = Locale::current();
/** A cell: the escaped text, or a dash with a hidden "not stated" for screen readers. */
$cell = static function (?string $text): string {
    return ($text === null || $text === '')
        ? '<span aria-hidden="true">—</span><span class="visually-hidden">' . e(t('compare.not_given')) . '</span>'
        : e($text);
};
?>
<section aria-labelledby="compare-h" class="compare">
    <h2 id="compare-h"><?= e(t('compare.title')) ?></h2>
    <div class="table-wrap" role="region" aria-labelledby="compare-h" tabindex="0">
        <table>
            <caption class="visually-hidden"><?= e(t('compare.caption')) ?></caption>
            <thead>
                <tr>
                    <th scope="col"><?= e(t('compare.apartment')) ?></th>
                    <th scope="col"><?= e(t('compare.guests')) ?></th>
                    <th scope="col"><?= e(t('compare.bedrooms')) ?></th>
                    <th scope="col"><?= e(t('compare.beds')) ?></th>
                    <th scope="col"><?= e(t('compare.pets')) ?></th>
                    <th scope="col"><?= e(t('compare.floor')) ?></th>
                    <th scope="col"><?= e(t('compare.amenities')) ?></th>
                    <th scope="col"><?= e(t('compare.price')) ?></th>
                </tr>
            </thead>
            <tbody>
<?php foreach ($apartments as $apartment): ?>
<?php
    $pets = $apartment['max_pets'] === null ? null : ((int) $apartment['max_pets'] === 0 ? t('compare.pets_no') : t('compare.pets_up_to', ['n' => (string) (int) $apartment['max_pets']]));
    $price = $apartment['indicative_price_cents'] === null ? null : Money::format((int) $apartment['indicative_price_cents'], $locale);
?>
                <tr>
                    <th scope="row"><a href="<?= e(lurl('apartment', ['slug' => (string) $apartment['slug']])) ?>"><?= e((string) $apartment['name']) ?></a></th>
                    <td><?= $cell($apartment['max_guests'] === null ? null : (string) (int) $apartment['max_guests']) ?></td>
                    <td><?= $cell($apartment['bedrooms'] === null ? null : (string) (int) $apartment['bedrooms']) ?></td>
                    <td><?= $cell($apartment['beds'] === null ? null : (string) (int) $apartment['beds']) ?></td>
                    <td><?= $cell($pets) ?></td>
                    <td><?= $cell((string) ($apartment['floor'] ?? '')) ?></td>
                    <td><?= $cell(implode(', ', array_slice($apartment['amenity_names'], 0, 3))) ?></td>
                    <td><?= $cell($price) ?></td>
                </tr>
<?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
