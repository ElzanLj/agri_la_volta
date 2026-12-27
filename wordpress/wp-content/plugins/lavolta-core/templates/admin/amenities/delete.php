<?php
/**
 * @var array<string, mixed> $row
 * @var list<string> $usedBy names of the apartments that have the amenity
 */

use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;

$id = (int) $row['id'];
?>
<?php if ($usedBy !== []) : ?>
<p class="alert alert-error" role="alert"><?= e(sprintf(__('Questo servizio è assegnato a: %s. Toglilo da quegli appartamenti prima di eliminarlo, oppure disattivalo: non comparirà più sul sito ma resta nell\'elenco.', 'lavolta'), implode(', ', $usedBy))) ?></p>
<p><a class="button" href="<?= esc_url(AdminUrl::page('servizi')) ?>"><?= e(__('Torna ai servizi', 'lavolta')) ?></a></p>
<?php else : ?>
<p><?= e(__('Il servizio non è assegnato a nessun appartamento. Eliminandolo sparisce dall\'elenco.', 'lavolta')) ?> <strong><?= e(__('Non si può annullare.', 'lavolta')) ?></strong></p>
<form method="post" action="<?= esc_url(AdminUrl::page('servizi', ['id' => $id, 'view' => 'elimina'])) ?>">
    <?= nonce_field('amenity_delete', $id) ?>
    <input type="hidden" name="lavolta_form" value="amenity_delete">
    <button type="submit" class="button button-danger"><?= e(__('Sì, elimina il servizio', 'lavolta')) ?></button>
    <a class="button button-secondary" href="<?= esc_url(AdminUrl::page('servizi')) ?>"><?= e(__('No, torna indietro', 'lavolta')) ?></a>
</form>
<?php endif; ?>
