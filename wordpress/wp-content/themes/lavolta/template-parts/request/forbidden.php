<?php
/** A refused form: another site, or a token that is not ours. */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;
?>
<p class="notice"><?= e(t('error.forbidden')) ?></p>
