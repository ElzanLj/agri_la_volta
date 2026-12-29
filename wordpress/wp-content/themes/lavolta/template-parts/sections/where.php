<?php
/** Address and map. Written once on the contact page. @var array<string, mixed> $section @var string|null $id */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\asset;
use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$id = $id ?? 'where-title';
$contacts = ViewData::contacts();
$maps = $contacts->mapsLink();
$image = ViewData::settingPhoto('map_media_id');
?>
<section class="where anchor" id="dove" aria-labelledby="<?= e($id) ?>">
    <div>
        <h2 id="<?= e($id) ?>"><?= e((string) $section['title']) ?></h2>
<?php if ($contacts->address !== ''): ?>
        <p><?= nl2br(e($contacts->address)) ?></p>
<?php endif; ?>
<?php if ($maps !== null): ?>
        <p><a class="line-link" href="<?= e($maps) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('map.open')) ?></a></p>
<?php endif; ?>
    </div>
    <div class="where-map">
<?php if ($image !== null): ?>
        <div class="map"><?php part('_photo', ['label' => (string) $section['title'], 'media' => $image, 'sizes' => '(min-width: 56rem) 540px, 100vw']); ?></div>
<?php else: ?>
        <div class="map">
            <img src="<?= e(asset('map.svg')) ?>" width="920" height="760" alt="<?= e(t('map.alt')) ?>" loading="lazy" decoding="async">
            <span class="town" aria-hidden="true">Salsomaggiore Terme</span>
            <span class="here" aria-hidden="true"><b><?= e(t('brand.short')) ?></b></span>
        </div>
        <small><?= e(t('map.credit')) ?> © <a href="<?= e(ViewData::MAP_CREDIT_URL) ?>" target="_blank" rel="noopener noreferrer">OpenStreetMap</a></small>
<?php endif; ?>
    </div>
</section>
