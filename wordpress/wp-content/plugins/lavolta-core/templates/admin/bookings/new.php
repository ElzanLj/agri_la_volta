<?php
/**
 * @var array<string, string> $values
 * @var array<string, string> $errors field => message
 * @var ?string $notice
 * @var list<array<string, mixed>> $apartments
 * @var array<string, string> $warnings unusual but allowed (the box "save anyway")
 * @var ?string $suggestion the total suggested by the price list (nothing was saved)
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\View;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\invalid_attrs;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;

defined('ABSPATH') || exit;

$origins = array_diff_key(Labels::ORIGINS, ['website' => true]); // "website" is reserved for approved requests
?>
<p><a href="<?= admin_link('prenotazioni') ?>">← <?= e(__('Tutte le prenotazioni', 'lavolta')) ?></a></p>
<p><?= e(__('Per prenotazioni ricevute da telefono, email, agenzie o altri canali. Occupa subito le date.', 'lavolta')) ?></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($errors !== []) : ?>
<p class="alert alert-error" role="alert"><?= e(__('Controlla i campi evidenziati.', 'lavolta')) ?></p>
<?php endif; ?>
<?php if ($suggestion !== null) : ?>
<p class="alert a-info" role="status"><?= e($suggestion) ?></p>
<?php endif; ?>
<?php if ($warnings !== []) : ?>
<?php View::part('bookings/_warnings', ['warnings' => $warnings, 'form' => 'manual-booking']); ?>
<?php endif; ?>

<form method="post" action="<?= esc_url(AdminUrl::page('prenotazioni', ['view' => 'nuova'])) ?>" class="form-narrow" id="manual-booking">
    <?= nonce_field('booking_create') ?>
    <input type="hidden" name="lavolta_form" value="create">

    <div class="field">
        <label for="apartment_id"><?= e(__('Appartamento', 'lavolta')) ?></label>
        <select id="apartment_id" name="apartment_id" required<?= invalid_attrs($errors, 'apartment_id', 'err-apartment_id') ?>>
            <option value=""><?= e(__('Scegli…', 'lavolta')) ?></option>
<?php foreach ($apartments as $a) : ?>
            <option value="<?= e((string) $a['id']) ?>"<?= old($values, 'apartment_id') === (string) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option>
<?php endforeach; ?>
        </select>
        <?= field_error($errors, 'apartment_id', 'err-apartment_id') ?>
    </div>

    <div class="field">
        <label for="origin"><?= e(__('Origine', 'lavolta')) ?></label>
        <select id="origin" name="origin" required<?= invalid_attrs($errors, 'origin', 'err-origin') ?>>
            <option value=""><?= e(__('Scegli…', 'lavolta')) ?></option>
<?php foreach ($origins as $value => $label) : ?>
            <option value="<?= e($value) ?>"<?= old($values, 'origin') === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
        </select>
        <?= field_error($errors, 'origin', 'err-origin') ?>
    </div>

<?php View::part('bookings/_fields', ['values' => $values, 'errors' => $errors, 'totalHint' => '']); ?>

    <p class="hint" id="suggest-hint"><?= e(__('Se non conosci il totale, il listino può suggerirlo (appartamento, date e persone devono essere già scritti). Poi puoi cambiare l\'importo.', 'lavolta')) ?></p>
    <p class="actions">
        <button type="submit" class="button"><?= e(__('Registra prenotazione', 'lavolta')) ?></button>
        <button type="submit" class="button button-secondary" name="suggest" value="1" formnovalidate aria-describedby="suggest-hint"><?= e(__('Calcola il totale dal listino', 'lavolta')) ?></button>
    </p>
</form>
