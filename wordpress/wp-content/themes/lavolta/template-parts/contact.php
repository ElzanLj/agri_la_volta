<?php
/** Contacts. */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$page = ViewData::page();
?>
<div class="wrap narrow">
    <h1><?= e(ViewData::title()) ?></h1>
<?php if ($page['intro'] !== ''): ?>
    <p class="lead"><?= e($page['intro']) ?></p>
<?php endif; ?>
<?php if (ViewData::contacts()->isEmpty() && ViewData::settings()->externalLinks() === []): ?>
    <p class="notice"><?= e(t('contact.pending')) ?></p>
<?php else: ?>
<?php part('_contacts'); ?>
<?php endif; ?>
    <p><a class="button" href="<?= e(lurl('request')) ?>"><?= e(t('nav.request')) ?></a></p>
</div>
