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
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\row_version_field;

defined('ABSPATH') || exit;

$id = (int) $row['id'];
$totalHint = '<p class="hint" id="total-hint">' . e(__('Cambiare le date non ricalcola il totale: se serve, aggiornalo tu.', 'lavolta'));
if (Menu::has('simulatore')) {
    $totalHint .= ' <a href="' . admin_link('simulatore', [
        'check_in' => old($values, 'check_in'), 'check_out' => old($values, 'check_out'), 'adults' => old($values, 'adults', '2'),
        'children' => old($values, 'children', '0'), 'pets' => old($values, 'pets', '0'),
    ]) . '">' . e(__('Cosa darebbe il listino', 'lavolta')) . '</a>';
}
$totalHint .= '</p>';
?>
<p><a href="<?= admin_link('prenotazioni', ['id' => $id]) ?>">← <?= e(__('Torna alla prenotazione', 'lavolta')) ?></a></p>
<p class="a-why"><strong><?= e(__('A cosa serve:', 'lavolta')) ?></strong> <?= e(sprintf(__('per cambiare date, numero di ospiti, totale o dati dell\'ospite senza cancellare e ricreare la prenotazione. Il sistema ricontrolla che le nuove date siano libere. L\'appartamento resta %s. Non parte nessuna email.', 'lavolta'), (string) $row['apartment_name'])) ?></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale) : ?> <a href="<?= admin_link('prenotazioni', ['id' => $id, 'view' => 'modifica']) ?>"><?= e(__('Ricarica i valori attuali', 'lavolta')) ?></a>.<?php endif; ?></p>
<?php endif; ?>
<?php if ($errors !== []) : ?>
<p class="alert alert-error" role="alert"><?= e(__('Controlla i campi evidenziati.', 'lavolta')) ?></p>
<?php endif; ?>
<?php if ($warnings !== []) : ?>
<?php View::part('bookings/_warnings', ['warnings' => $warnings, 'form' => 'booking-edit']); ?>
<?php endif; ?>

<form method="post" action="<?= esc_url(AdminUrl::page('prenotazioni', ['id' => $id, 'view' => 'modifica'])) ?>" class="form-narrow" id="booking-edit">
    <?= nonce_field('booking_update', $id) ?>
    <input type="hidden" name="lavolta_form" value="update">
    <?= row_version_field($version) ?>

<?php View::part('bookings/_fields', ['values' => $values, 'errors' => $errors, 'totalHint' => $totalHint]); ?>

    <button type="submit" class="button"><?= e(__('Salva le modifiche', 'lavolta')) ?></button>
</form>
