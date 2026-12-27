<?php
/**
 * A clearly marked placeholder while no verified photograph exists (the photographs come with phase WP 6).
 *
 * @var string $label what the picture shows (the apartment name, for instance)
 * @var string|null $class
 */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;
?>
<div class="photo-placeholder <?= e($class ?? '') ?>" role="img" aria-label="<?= e(t('photo.alt', ['name' => $label])) ?>">
    <span><?= e(t('photo.placeholder')) ?></span>
</div>
