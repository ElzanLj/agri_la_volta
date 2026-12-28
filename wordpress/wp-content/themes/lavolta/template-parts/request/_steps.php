<?php
/** @var int $step current step, 1 to 4 */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;
?>
<nav class="steps" aria-label="<?= e(t('flow.step.label')) ?>">
    <ol>
<?php for ($i = 1; $i <= 4; $i++): ?>
        <li<?= $i < $step ? ' class="done"' : '' ?><?= $i === $step ? ' aria-current="step"' : '' ?>><?= e(t('flow.step.' . $i)) ?></li>
<?php endfor; ?>
    </ol>
</nav>
