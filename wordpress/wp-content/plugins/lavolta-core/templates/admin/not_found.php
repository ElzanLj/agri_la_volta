<?php
/** @var string $list slug of the list of this page */

use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;
?>
<p class="alert alert-error" role="alert"><?= e(__('Pagina non trovata.', 'lavolta')) ?></p>
<p><a href="<?= esc_url(admin_url('admin.php?page=' . $list)) ?>"><?= e(__('Torna all\'elenco', 'lavolta')) ?></a></p>
