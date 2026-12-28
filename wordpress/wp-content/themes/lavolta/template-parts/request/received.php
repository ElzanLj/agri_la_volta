<?php
/**
 * After the sending (mockup view "ok").
 *
 * @var ?string $reference only of a request that exists and was just made
 */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;
?>
<p class="notice" role="status"><?= e(t('flow.received.lead')) ?></p>
<?php if ($reference !== null): ?>
<p><?= e(t('flow.received.reference')) ?>: <strong><?= e($reference) ?></strong></p>
<?php endif; ?>
<p><?= e(t('flow.received.next')) ?></p>
<p><?= e(t('flow.not_a_booking')) ?></p>
<p><a class="button" href="<?= e(lurl('home')) ?>"><?= e(t('error.home')) ?></a></p>
