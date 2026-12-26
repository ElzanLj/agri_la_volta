<?php
/**
 * @var array{page: int, pages: int, total: int} $pagination
 * @var \LaVolta\Repository\ListFilters $filters
 * @var string $page name of the page for admin_link ("richieste", ...)
 */

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;
$link = static fn (int $number): string => admin_link($page, $filters->queryParams() + ['pagina' => (string) $number]);
?>
<p class="pagination">
    <?= e(sprintf(__('%1$d risultati · pagina %2$d di %3$d', 'lavolta'), $pagination['total'], $pagination['page'], $pagination['pages'])) ?>
<?php if ($pagination['page'] > 1) : ?>
    · <a href="<?= $link($pagination['page'] - 1) ?>"><?= e(__('precedente', 'lavolta')) ?></a>
<?php endif; ?>
<?php if ($pagination['page'] < $pagination['pages']) : ?>
    · <a href="<?= $link($pagination['page'] + 1) ?>"><?= e(__('successiva', 'lavolta')) ?></a>
<?php endif; ?>
</p>
