<?php
/** Contact details and links, only what the owner has filled in (contact page and request page). */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$contacts = ViewData::contacts();
$externalLinks = ViewData::settings()->externalLinks();
$whatsapp = ViewData::whatsapp();
$phoneHref = $contacts->phoneHref();
$mobileHref = $contacts->mobileHref();
if ($contacts->isEmpty() && $externalLinks === []) {
    return;
}
?>
<div class="panel">
    <dl class="details">
<?php if ($contacts->phone !== ''): ?>
        <dt><?= e(t('contact.phone')) ?></dt>
        <dd><?php if ($phoneHref !== null): ?><a href="<?= e($phoneHref) ?>"><?= e($contacts->phone) ?></a><?php else: ?><?= e($contacts->phone) ?><?php endif; ?></dd>
<?php endif; ?>
<?php if ($contacts->mobile !== ''): ?>
        <dt><?= e(t('contact.mobile')) ?></dt>
        <dd><?php if ($mobileHref !== null): ?><a href="<?= e($mobileHref) ?>"><?= e($contacts->mobile) ?></a><?php else: ?><?= e($contacts->mobile) ?><?php endif; ?></dd>
<?php endif; ?>
<?php if ($contacts->hasPhone() && $contacts->phoneHours !== ''): ?>
        <dt><?= e(t('contact.hours')) ?></dt>
        <dd><?= e($contacts->phoneHours) ?></dd>
<?php endif; ?>
<?php if ($contacts->email !== ''): ?>
        <dt><?= e(t('contact.email')) ?></dt>
        <dd><a href="mailto:<?= e($contacts->email) ?>"><?= e($contacts->email) ?></a></dd>
<?php endif; ?>
<?php if ($contacts->address !== ''): ?>
        <dt><?= e(t('contact.address')) ?></dt>
        <dd><?= nl2br(e($contacts->address)) ?></dd>
<?php endif; ?>
    </dl>
<?php if ($contacts->mapsLink() !== null): ?>
    <p><a href="<?= e($contacts->mapsLink()) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('contact.map')) ?></a></p>
<?php endif; ?>
<?php if ($whatsapp !== null): ?>
    <p><a class="button button-secondary" href="<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('contact.whatsapp_cta')) ?></a> <?= e(t('contact.whatsapp_hint')) ?></p>
<?php endif; ?>
<?php if ($externalLinks !== []): ?>
    <ul class="plain-list">
<?php foreach ($externalLinks as $linkKey => $linkUrl): ?>
        <li><a href="<?= e($linkUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('link.' . $linkKey)) ?></a></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
</div>
