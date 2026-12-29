<?php
/** After a message of "Scriveteci": a plain thank you, the same for everyone. */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;
?>
<p class="notice" role="status"><?= e(t('enquiry.sent.lead')) ?></p>
<p><a class="button" href="<?= e(lurl('home')) ?>"><?= e(t('error.home')) ?></a></p>
