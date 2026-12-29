<?php
/** Closing of every page: address, contacts, company details, mark and name; labels of the photograph viewer. */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$settings = ViewData::settings();
$contacts = ViewData::contacts();
$whatsapp = ViewData::whatsapp();
$phones = array_filter([['contact.phone', $contacts->phone, $contacts->phoneHref()], ['contact.mobile', $contacts->mobile, $contacts->mobileHref()]], static fn (array $p): bool => $p[1] !== '');
$externalLinks = $settings->externalLinks();
$mark = ViewData::settingPhoto('footer_mark_media_id');
?>
</main>
<footer class="site-footer">
    <div class="footer-grid">
        <div>
<?php if ($contacts->address !== ''): ?>
            <p><?= nl2br(e($contacts->address)) ?></p>
<?php endif; ?>
        </div>
        <div>
<?php if (!$contacts->isEmpty() || $externalLinks !== []): ?>
            <h2 class="visually-hidden"><?= e(t('footer.contacts')) ?></h2>
            <ul>
<?php foreach ($phones as [$label, $number, $href]): ?>
                <li><?php if ($href !== null): ?><a href="<?= e($href) ?>"><span class="visually-hidden"><?= e(t($label)) ?>: </span><?= e($number) ?></a><?php else: ?><?= e(t($label)) ?>: <?= e($number) ?><?php endif; ?></li>
<?php endforeach; ?>
<?php if ($contacts->hasPhone() && $contacts->phoneHours !== ''): ?>
                <li><?= e(t('contact.phone_hours', ['hours' => $contacts->phoneHours])) ?></li>
<?php endif; ?>
<?php if ($contacts->email !== ''): ?>
                <li><a href="mailto:<?= e($contacts->email) ?>"><?= e($contacts->email) ?></a></li>
<?php endif; ?>
<?php if ($whatsapp !== null): ?>
                <li><a href="<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('contact.whatsapp_cta')) ?></a></li>
<?php endif; ?>
<?php foreach ($externalLinks as $linkKey => $linkUrl): ?>
                <li><a href="<?= e($linkUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('link.' . $linkKey)) ?></a></li>
<?php endforeach; ?>
            </ul>
<?php endif; ?>
        </div>
        <div>
<?php if ($settings->get('company_name') !== ''): ?>
            <p><?= e($settings->get('company_name')) ?></p>
<?php endif; ?>
<?php if ($settings->get('vat_number') !== '' || $settings->get('rea_number') !== ''): ?>
            <p><?php if ($settings->get('vat_number') !== ''): ?><?= e(t('footer.vat')) ?> <?= e($settings->get('vat_number')) ?><?php endif; ?><?= $settings->get('vat_number') !== '' && $settings->get('rea_number') !== '' ? ', ' : '' ?><?php if ($settings->get('rea_number') !== ''): ?><?= e(t('footer.rea')) ?> <?= e($settings->get('rea_number')) ?><?php endif; ?></p>
<?php endif; ?>
<?php if ($settings->get('cin_code') !== ''): ?>
            <p><?= e(t('footer.cin')) ?> <?= e($settings->get('cin_code')) ?></p>
<?php endif; ?>
            <ul>
                <li><a href="<?= e(lurl('privacy')) ?>"><?= e(t('nav.privacy')) ?></a></li>
                <li><a href="<?= e(lurl('cookies')) ?>"><?= e(t('nav.cookies')) ?></a></li>
            </ul>
        </div>
        <div>
<?php if ($mark !== null): ?>
<?php part('_photo', ['label' => ViewData::SITE_NAME, 'media' => $mark, 'class' => 'footer-mark', 'sizes' => '150px']); ?>
<?php endif; ?>
        </div>
    </div>
    <p class="signature"><?= e(t('brand.short')) ?></p>
</footer>
<div hidden data-viewer data-title="<?= e(t('viewer.title')) ?>" data-close="<?= e(t('viewer.close')) ?>" data-previous="<?= e(t('viewer.previous')) ?>" data-following="<?= e(t('viewer.next')) ?>"></div>
<?php wp_footer(); ?>
</body>
</html>
