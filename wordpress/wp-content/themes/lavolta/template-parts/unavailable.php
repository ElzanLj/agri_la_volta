<?php
/** "Back soon" (503): the database of the plugin does not answer. The contacts come from the settings cache. */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$contacts = ViewData::contacts();
$phoneHref = $contacts->phoneHref();
$mobileHref = $contacts->mobileHref();
?>
<div class="wrap center-page">
    <h1><?= e(t('unavailable.title')) ?></h1>
    <p><?= e(t('unavailable.message')) ?></p>
<?php if ($contacts->hasPhone() || $contacts->email !== ''): ?>
    <p><?= e(t('unavailable.contacts')) ?></p>
    <ul class="plain-list">
<?php if ($contacts->phone !== ''): ?>
        <li><?= e(t('contact.phone')) ?>: <?php if ($phoneHref !== null): ?><a href="<?= e($phoneHref) ?>"><?= e($contacts->phone) ?></a><?php else: ?><?= e($contacts->phone) ?><?php endif; ?></li>
<?php endif; ?>
<?php if ($contacts->mobile !== ''): ?>
        <li><?= e(t('contact.mobile')) ?>: <?php if ($mobileHref !== null): ?><a href="<?= e($mobileHref) ?>"><?= e($contacts->mobile) ?></a><?php else: ?><?= e($contacts->mobile) ?><?php endif; ?></li>
<?php endif; ?>
<?php if ($contacts->email !== ''): ?>
        <li><?= e(t('contact.email')) ?>: <a href="mailto:<?= e($contacts->email) ?>"><?= e($contacts->email) ?></a></li>
<?php endif; ?>
    </ul>
<?php endif; ?>
</div>
