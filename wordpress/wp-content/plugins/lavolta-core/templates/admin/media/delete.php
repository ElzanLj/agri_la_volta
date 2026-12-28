<?php
/**
 * @var array<string, mixed> $row
 * @var list<string> $usages places where the photograph is used
 */

use LaVolta\Site\ImageSet;
use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;
?>
<div class="media-thumb"><?= ImageSet::pictureFromMedia($row, 'it', false, 'media-photo', '24rem') ?></div>
<p><?= e((string) $row['alt_it']) ?></p>

<?php if ($usages !== []) : ?>
<p class="alert alert-error" role="alert"><?= e(sprintf(__('Questa foto è in uso (%s): toglila da lì prima di eliminarla.', 'lavolta'), implode(', ', $usages))) ?></p>
<p><a class="button" href="<?= esc_url(AdminUrl::page('foto')) ?>"><?= e(__('Torna alle foto', 'lavolta')) ?></a></p>
<?php else : ?>
<p><?= e(__('Verranno eliminati la foto e tutte le sue versioni dal sito.', 'lavolta')) ?> <strong><?= e(__('Non si può annullare.', 'lavolta')) ?></strong> <?= e(__('Il file originale che hai sul telefono o sul computer non viene toccato.', 'lavolta')) ?></p>
<form method="post" action="<?= esc_url(AdminUrl::page('foto', ['id' => (int) $row['id']])) ?>">
    <?= nonce_field('media_delete', (int) $row['id']) ?>
    <input type="hidden" name="lavolta_form" value="media_delete">
    <button type="submit" class="button button-danger"><?= e(__('Sì, elimina la foto', 'lavolta')) ?></button>
    <a class="button button-secondary" href="<?= esc_url(AdminUrl::page('foto')) ?>"><?= e(__('No, torna indietro', 'lavolta')) ?></a>
</form>
<?php endif; ?>
