<?php
/**
 * Modification of a confirmed booking (prompt 23). The apartment cannot be changed here: to move a stay to another apartment,
 * cancel it and register a new one.
 *
 * @var array<string, mixed> $row the booking as stored
 * @var array<string, string> $values
 * @var int $version the row_version the form was opened on
 * @var array<string, string> $errors
 * @var ?string $notice
 * @var bool $stale somebody else saved this booking meanwhile
 * @var array<string, string> $warnings unusual but allowed (the box "save anyway")
 */

use App\Http\Admin\Labels;

$id = (int) $row['id'];
?>
<h1>Modifica prenotazione n. <?= e((string) $id) ?></h1>
<p><a href="<?= e(url('/admin/prenotazioni/' . $id)) ?>">← Torna alla prenotazione</a></p>
<p class="a-why"><strong>A cosa serve:</strong> per cambiare date, numero di ospiti, totale o dati dell'ospite senza cancellare e ricreare la prenotazione. Il sistema ricontrolla che le nuove date siano libere. L'appartamento resta <strong><?= e((string) $row['apartment_name']) ?></strong>. Non parte nessuna email.</p>

<?php if ($notice !== null): ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale): ?> <a href="<?= e(url('/admin/prenotazioni/' . $id . '/modifica')) ?>">Ricarica i valori attuali</a>.<?php endif; ?></p>
<?php endif; ?>
<?php if ($errors !== []): ?>
<p class="alert alert-error" role="alert">Controlla i campi evidenziati.</p>
<?php endif; ?>
<?php if ($warnings !== []): ?>
<div class="notice" role="alert" id="warnings">
    <p><strong>Attenzione, non è stato salvato nulla.</strong></p>
    <ul>
<?php foreach ($warnings as $message): ?>
        <li><?= e($message) ?></li>
<?php endforeach; ?>
    </ul>
    <div class="field field-check">
        <input type="checkbox" id="confirm_warnings" name="confirm_warnings" value="1" form="booking-edit">
        <label for="confirm_warnings">Ho capito, salva comunque</label>
    </div>
</div>
<?php endif; ?>

<form method="post" action="<?= e(url('/admin/prenotazioni/' . $id . '/modifica')) ?>" class="form-narrow" id="booking-edit">
    <?= csrf_field() ?>
    <?= row_version_field($version) ?>

    <div class="field">
        <label for="check_in">Arrivo</label>
        <input type="date" id="check_in" name="check_in" value="<?= e(old($values, 'check_in')) ?>" required<?= invalid_attrs($errors, 'check_in', 'err-check_in') ?>>
        <?= field_error($errors, 'check_in', 'err-check_in') ?>
    </div>
    <div class="field">
        <label for="check_out">Partenza</label>
        <input type="date" id="check_out" name="check_out" value="<?= e(old($values, 'check_out')) ?>" required<?= invalid_attrs($errors, 'check_out', 'err-check_out') ?>>
        <?= field_error($errors, 'check_out', 'err-check_out') ?>
    </div>
    <div class="field">
        <label for="adults">Adulti</label>
        <input type="number" id="adults" name="adults" min="1" max="20" value="<?= e(old($values, 'adults', '2')) ?>" required<?= invalid_attrs($errors, 'adults', 'err-adults') ?>>
        <?= field_error($errors, 'adults', 'err-adults') ?>
        <?= field_error($errors, 'guests', 'err-guests') ?>
    </div>
    <div class="field">
        <label for="children">Bambini</label>
        <input type="number" id="children" name="children" min="0" max="20" value="<?= e(old($values, 'children', '0')) ?>"<?= invalid_attrs($errors, 'children', 'err-children') ?>>
        <?= field_error($errors, 'children', 'err-children') ?>
    </div>
    <div class="field">
        <label for="pets">Animali</label>
        <input type="number" id="pets" name="pets" min="0" max="10" value="<?= e(old($values, 'pets', '0')) ?>"<?= invalid_attrs($errors, 'pets', 'err-pets') ?>>
        <?= field_error($errors, 'pets', 'err-pets') ?>
    </div>
    <div class="field">
        <label for="guest_name">Nome dell'ospite</label>
        <input type="text" id="guest_name" name="guest_name" maxlength="200" value="<?= e(old($values, 'guest_name')) ?>" required<?= invalid_attrs($errors, 'guest_name', 'err-guest_name') ?>>
        <?= field_error($errors, 'guest_name', 'err-guest_name') ?>
    </div>
    <div class="field">
        <label for="email">Email (facoltativa)</label>
        <input type="email" id="email" name="email" maxlength="254" value="<?= e(old($values, 'email')) ?>"<?= invalid_attrs($errors, 'email', 'err-email') ?>>
        <?= field_error($errors, 'email', 'err-email') ?>
    </div>
    <div class="field">
        <label for="phone">Telefono (facoltativo)</label>
        <input type="text" id="phone" name="phone" maxlength="40" value="<?= e(old($values, 'phone')) ?>"<?= invalid_attrs($errors, 'phone', 'err-phone') ?>>
        <?= field_error($errors, 'phone', 'err-phone') ?>
    </div>
    <div class="field">
        <label for="total">Totale in euro (facoltativo)</label>
        <input type="text" id="total" name="total" inputmode="decimal" value="<?= e(old($values, 'total')) ?>" aria-describedby="total-hint"<?= invalid_attrs($errors, 'total', 'err-total') ?>>
        <p class="hint" id="total-hint">Cambiare le date non ricalcola il totale: se serve, aggiornalo tu (il <a href="<?= e(url('/admin/simulatore?check_in=' . urlencode(old($values, 'check_in')) . '&check_out=' . urlencode(old($values, 'check_out')) . '&adults=' . urlencode(old($values, 'adults', '2')) . '&children=' . urlencode(old($values, 'children', '0')) . '&pets=' . urlencode(old($values, 'pets', '0')))) ?>">simulatore</a> mostra cosa darebbe il listino).</p>
        <?= field_error($errors, 'total', 'err-total') ?>
    </div>
    <div class="field">
        <label for="notes">Note</label>
        <textarea id="notes" name="notes" rows="3" maxlength="2000"<?= invalid_attrs($errors, 'notes', 'err-notes') ?>><?= e(old($values, 'notes')) ?></textarea>
        <p class="hint" id="notes-hint">Scrivi solo ciò che serve. Niente dati sanitari né dati di altre persone.</p>
        <?= field_error($errors, 'notes', 'err-notes') ?>
    </div>

    <button type="submit" class="button">Salva le modifiche</button>
</form>
