<?php
/**
 * A photograph of the library, or a clearly marked placeholder while there is none.
 *
 * @var string $label what the picture shows (the apartment name, for instance)
 * @var string|null $class
 * @var array<string, mixed>|null $media a row of the photo library; its description is the alternative text
 * @var bool|null $eager true for the first picture of the page (high priority); the others load lazily
 * @var string|null $sizes
 */

use LaVolta\Site\ImageSet;
use LaVolta\Site\Locale;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

if (($media ?? null) !== null) {
    // The markup is built, and escaped, by ImageSet.
    echo ImageSet::pictureFromMedia($media, Locale::current(), !empty($eager), $class ?? '', $sizes ?? null);
    return;
}
?>
<div class="photo-placeholder <?= e($class ?? '') ?>" role="img" aria-label="<?= e(t('photo.alt', ['name' => $label])) ?>">
    <span><?= e(t('photo.placeholder')) ?></span>
</div>
