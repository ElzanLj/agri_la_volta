<?php
/**
 * Nearby dates with the same number of nights that would work. Plain links to the same list.
 *
 * @var list<array{url: string, dates: string, shift: string}> $alternatives
 */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;
?>
<section class="notice" aria-labelledby="alt-h">
    <h2 id="alt-h"><?= e(t('alt.title')) ?></h2>
    <p><?= e(t('alt.intro')) ?></p>
    <ul class="plain-list">
<?php foreach ($alternatives as $alternative): ?>
        <li><a href="<?= e($alternative['url']) ?>"><?= e($alternative['dates']) ?></a> <span class="muted">(<?= e($alternative['shift']) ?>)</span></li>
<?php endforeach; ?>
    </ul>
</section>
