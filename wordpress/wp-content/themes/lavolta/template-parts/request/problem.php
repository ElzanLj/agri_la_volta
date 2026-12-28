<?php
/**
 * The request could not be sent.
 *
 * @var string $message
 */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;
?>
<p class="alert-error" role="alert"><?= e($message) ?></p>
<p class="actions">
    <a class="button" href="<?= e(lurl('request')) ?>"><?= e(t('form.change_search')) ?></a>
    <a class="button button-secondary" href="<?= e(lurl('contact')) ?>"><?= e(t('contact.title')) ?></a>
</p>
