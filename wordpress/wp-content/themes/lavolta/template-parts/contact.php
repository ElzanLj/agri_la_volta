<?php
/** Contacts. */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$page = ViewData::page();
$where = ViewData::where();
$enquiry = ViewData::enquiry();
?>
<div class="wrap narrow page-head">
    <h1><?= e(ViewData::title()) ?></h1>
<?php if ($page['intro'] !== ''): ?>
    <p class="lead"><?= e($page['intro']) ?></p>
<?php endif; ?>
<?php if ($enquiry !== null): ?>
<?php /* The page is headed "Scriveteci" already: the form needs no second heading. */ ?>
    <div class="anchor" id="scrivici">
<?php part('_enquiry_form', ['form' => $enquiry['form']]); ?>
    </div>
<?php endif; ?>
<?php if (ViewData::contacts()->isEmpty() && ViewData::settings()->externalLinks() === []): ?>
    <p class="notice"><?= e(t('contact.pending')) ?></p>
<?php else: ?>
<?php part('_contacts'); ?>
<?php endif; ?>
    <p><a class="button button-secondary" href="<?= e(lurl('request')) ?>"><?= e(t('nav.check')) ?></a></p>
</div>
<?php if ($where !== null): ?>
<?php part('sections/where', ['section' => $where, 'id' => 'contact-where']); ?>
<?php endif; ?>
