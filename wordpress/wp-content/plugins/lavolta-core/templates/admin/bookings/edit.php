<?php
/**
 * Modification of a confirmed booking. The apartment cannot be changed here: to move a stay to another
 * apartment, cancel it and register a new one.
 *
 * @var array<string, mixed> $row the booking as stored
 * @var array<string, string> $values
 * @var int $version the row_version the form was opened on
 * @var array<string, string> $errors
 * @var ?string $notice
 * @var bool $stale somebody else saved this booking meanwhile
 * @var array<string, string> $warnings unusual but allowed (the box "save anyway")
 */

use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Menu;
use LaVolta\Wp\Admin\View;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\error_summary;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\row_version_field;

defined('ABSPATH') || exit;

$id = (int) $row['id'];
// Added to the explanation of the total (the paragraph "total-hint" of _fields).
$totalHint = e(__('Cambiare le date non ricalcola il totale: se serve, aggiornalo tu.', 'lavolta'));
if (Menu::has('simulatore')) {
    $totalHint .= ' <a href="' . admin_link('simulatore', [
        'check_in' => old($values, 'check_in'), 'check_out' => old($values, 'check_out'), 'adults' => old($values, 'adults', '2'),
        'children' => old($values, 'children', '0'), 'pets' => old($values, 'pets', '0'),
    ]) . '">' . e(__('Cosa darebbe il listino', 'lavolta')) . '</a>';
}
$sections = ['sez-soggiorno' => __('Soggiorno', 'lavolta'), 'sez-ospite' => __('Ospite', 'lavolta'), 'sez-prezzo' => __('Prezzo', 'lavolta')];
?>
<p><a href="<?= admin_link('prenotazioni', ['id' => $id]) ?>">← <?= e(__('Torna alla prenotazione', 'lavolta')) ?></a></p>
<p class="a-why"><strong><?= e(__('A cosa serve:', 'lavolta')) ?></strong> <?= e(sprintf(__('per cambiare date, numero di ospiti, totale o dati dell\'ospite senza cancellare e ricreare la prenotazione. Il sistema ricontrolla che le nuove date siano libere. L\'appartamento resta %s. Non parte nessuna email.', 'lavolta'), (string) $row['apartment_name'])) ?></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale) : ?> <a href="<?= admin_link('prenotazioni', ['id' => $id, 'view' => 'modifica']) ?>"><?= e(__('Ricarica i valori attuali', 'lavolta')) ?></a>.<?php endif; ?></p>
<?php endif; ?>
<?= error_summary($errors, '', ['total_cents' => null, 'guests' => 'adults']) ?>
<?php if ($warnings !== []) : ?>
<?php View::part('bookings/_warnings', ['warnings' => $warnings, 'form' => 'booking-edit']); ?>
<?php endif; ?>

<nav class="a-toc" aria-label="<?= e(__('Parti del modulo', 'lavolta')) ?>">
    <ol>
<?php foreach ($sections as $anchor => $label) : ?>
        <li><a href="#<?= e($anchor) ?>"><?= e($label) ?></a></li>
<?php endforeach; ?>
    </ol>
</nav>

<form method="post" action="<?= esc_url(AdminUrl::page('prenotazioni', ['id' => $id, 'view' => 'modifica'])) ?>" class="form-wide" id="booking-edit">
    <?= nonce_field('booking_update', $id) ?>
    <input type="hidden" name="lavolta_form" value="update">
    <?= row_version_field($version) ?>

<?php View::part('bookings/_fields', ['values' => $values, 'errors' => $errors, 'totalHint' => $totalHint]); ?>

    <div class="a-savebar">
        <button type="submit" class="button"><?= e(__('Salva le modifiche', 'lavolta')) ?></button>
        <span class="hint"><?= e(__('Le date vengono ricontrollate al salvataggio.', 'lavolta')) ?></span>
    </div>
</form>
