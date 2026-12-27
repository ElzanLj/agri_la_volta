<?php
/** Closing of every page: company details, contacts, links. */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$settings = ViewData::settings();
$contacts = ViewData::contacts();
$whatsapp = ViewData::whatsapp();
$phoneHref = $contacts->phoneHref();
$mobileHref = $contacts->mobileHref();
$externalLinks = $settings->externalLinks();
?>
</main>
<footer class="site-footer">
    <div class="wrap footer-grid">
        <div>
            <h2><?= e(ViewData::SITE_NAME) ?></h2>
<?php if ($contacts->address !== ''): ?>
            <p><?= nl2br(e($contacts->address)) ?></p>
<?php endif; ?>
<?php if ($settings->hasCompanyDetails()): ?>
            <p>
<?php if ($settings->get('company_name') !== ''): ?>
                <?= e($settings->get('company_name')) ?><br>
<?php endif; ?>
<?php if ($settings->get('vat_number') !== ''): ?>
                <?= e(t('footer.vat')) ?> <?= e($settings->get('vat_number')) ?><br>
<?php endif; ?>
<?php if ($settings->get('rea_number') !== ''): ?>
                <?= e(t('footer.rea')) ?> <?= e($settings->get('rea_number')) ?>
<?php endif; ?>
            </p>
<?php endif; ?>
        </div>
<?php if (!$contacts->isEmpty() || $externalLinks !== []): ?>
        <div>
            <h2><?= e(t('footer.contacts')) ?></h2>
            <ul class="plain-list">
<?php if ($contacts->phone !== ''): ?>
                <li><?= e(t('contact.phone')) ?>: <?php if ($phoneHref !== null): ?><a href="<?= e($phoneHref) ?>"><?= e($contacts->phone) ?></a><?php else: ?><?= e($contacts->phone) ?><?php endif; ?></li>
<?php endif; ?>
<?php if ($contacts->mobile !== ''): ?>
                <li><?= e(t('contact.mobile')) ?>: <?php if ($mobileHref !== null): ?><a href="<?= e($mobileHref) ?>"><?= e($contacts->mobile) ?></a><?php else: ?><?= e($contacts->mobile) ?><?php endif; ?></li>
<?php endif; ?>
<?php if ($contacts->hasPhone() && $contacts->phoneHours !== ''): ?>
                <li><?= e(t('contact.phone_hours', ['hours' => $contacts->phoneHours])) ?></li>
<?php endif; ?>
<?php if ($contacts->email !== ''): ?>
                <li><?= e(t('contact.email')) ?>: <a href="mailto:<?= e($contacts->email) ?>"><?= e($contacts->email) ?></a></li>
<?php endif; ?>
<?php if ($whatsapp !== null): ?>
                <li><a href="<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('contact.whatsapp_cta')) ?></a></li>
<?php endif; ?>
<?php foreach ($externalLinks as $linkKey => $linkUrl): ?>
                <li><a href="<?= e($linkUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('link.' . $linkKey)) ?></a></li>
<?php endforeach; ?>
            </ul>
        </div>
<?php endif; ?>
        <div>
            <ul class="plain-list">
                <li><a href="<?= e(lurl('request')) ?>"><?= e(t('nav.request')) ?></a></li>
                <li><a href="<?= e(lurl('privacy')) ?>"><?= e(t('nav.privacy')) ?></a></li>
                <li><a href="<?= e(lurl('cookies')) ?>"><?= e(t('nav.cookies')) ?></a></li>
            </ul>
        </div>
    </div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
