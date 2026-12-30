<?php
/**
 * Fields shared by the manual booking and the modification, in three sections: Soggiorno · Ospite · Prezzo.
 * Only the new booking chooses apartment and origin and can ask the price list for the total.
 *
 * @var array<string, string> $values
 * @var array<string, string> $errors
 * @var string $totalHint HTML, already escaped: what is added to the explanation of the total (edit: link to the simulator)
 * @var ?list<array<string, mixed>> $apartments the new booking: apartments to choose from (null when editing)
 * @var array<string, string> $origins the new booking: channels the booking may come from
 */

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_attrs;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\field_hint;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\optional_mark;

defined('ABSPATH') || exit;

$apartments ??= null;
$origins ??= [];
$isNew = $apartments !== null;
// The number of adults carries its own error and the one about the whole group (capacity).
$peopleErrors = trim((isset($errors['adults']) ? 'err-adults' : '') . (isset($errors['guests']) ? ' err-guests' : ''));
?>
    <section class="a-section" id="sez-soggiorno" aria-labelledby="sez-soggiorno-h">
        <h2 id="sez-soggiorno-h"><?= e(__('Soggiorno', 'lavolta')) ?></h2>
<?php if ($isNew) : ?>
        <div class="field">
            <label for="apartment_id"><?= e(__('Appartamento', 'lavolta')) ?></label>
            <select id="apartment_id" name="apartment_id" required<?= field_attrs($errors, 'apartment_id', 'err-apartment_id') ?>>
                <option value=""><?= e(__('Scegli…', 'lavolta')) ?></option>
<?php foreach ($apartments as $a) : ?>
                <option value="<?= e((string) $a['id']) ?>"<?= old($values, 'apartment_id') === (string) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option>
<?php endforeach; ?>
            </select>
            <?= field_error($errors, 'apartment_id', 'err-apartment_id') ?>
        </div>
        <div class="field">
            <label for="origin"><?= e(__('Da dove arriva la prenotazione', 'lavolta')) ?></label>
            <?= field_hint('hint-origin', __('Il canale con cui l\'ospite ha prenotato. Serve a voi per gli elenchi e i filtri; il cliente non lo vede.', 'lavolta'), __('Telefono, se l\'ospite ha chiamato.', 'lavolta')) ?>
            <select id="origin" name="origin" required<?= field_attrs($errors, 'origin', 'err-origin', 'hint-origin') ?>>
                <option value=""><?= e(__('Scegli…', 'lavolta')) ?></option>
<?php foreach ($origins as $value => $label) : ?>
                <option value="<?= e($value) ?>"<?= old($values, 'origin') === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
            </select>
            <?= field_error($errors, 'origin', 'err-origin') ?>
        </div>
<?php endif; ?>
        <div class="field-row">
            <div class="field">
                <label for="check_in"><?= e(__('Arrivo', 'lavolta')) ?></label>
                <?= field_hint('hint-check_in', __('Il giorno in cui l\'ospite arriva: è la prima notte occupata.', 'lavolta')) ?>
                <input type="date" id="check_in" name="check_in" value="<?= e(old($values, 'check_in')) ?>" required<?= field_attrs($errors, 'check_in', 'err-check_in', 'hint-check_in') ?>>
                <?= field_error($errors, 'check_in', 'err-check_in') ?>
            </div>
            <div class="field">
                <label for="check_out"><?= e(__('Partenza', 'lavolta')) ?></label>
                <?= field_hint('hint-check_out', __('Il giorno in cui l\'ospite se ne va: quella notte resta libera per chi arriva.', 'lavolta'), __('dal 10/06 al 14/06 sono 4 notti.', 'lavolta')) ?>
                <input type="date" id="check_out" name="check_out" value="<?= e(old($values, 'check_out')) ?>" required<?= field_attrs($errors, 'check_out', 'err-check_out', 'hint-check_out') ?>>
                <?= field_error($errors, 'check_out', 'err-check_out') ?>
            </div>
        </div>
        <div class="field-row">
            <div class="field">
                <label for="adults"><?= e(__('Adulti', 'lavolta')) ?></label>
                <?= field_hint('hint-adults', __('Almeno 1, al massimo 20.', 'lavolta')) ?>
                <input type="number" id="adults" name="adults" min="1" max="20" value="<?= e(old($values, 'adults', '2')) ?>" required<?= field_attrs($peopleErrors === '' ? [] : ['adults' => ''], 'adults', $peopleErrors, 'hint-adults') ?>>
                <?= field_error($errors, 'adults', 'err-adults') ?>
                <?= field_error($errors, 'guests', 'err-guests') ?>
            </div>
            <div class="field">
                <label for="children"><?= e(__('Bambini', 'lavolta')) ?></label>
                <?= field_hint('hint-children', __('Scrivi 0 se non ce ne sono.', 'lavolta')) ?>
                <input type="number" id="children" name="children" min="0" max="20" value="<?= e(old($values, 'children', '0')) ?>"<?= field_attrs($errors, 'children', 'err-children', 'hint-children') ?>>
                <?= field_error($errors, 'children', 'err-children') ?>
            </div>
            <div class="field">
                <label for="pets"><?= e(__('Animali', 'lavolta')) ?></label>
                <?= field_hint('hint-pets', __('Scrivi 0 se non ce ne sono. Al massimo 10.', 'lavolta')) ?>
                <input type="number" id="pets" name="pets" min="0" max="10" value="<?= e(old($values, 'pets', '0')) ?>"<?= field_attrs($errors, 'pets', 'err-pets', 'hint-pets') ?>>
                <?= field_error($errors, 'pets', 'err-pets') ?>
            </div>
        </div>
    </section>

    <section class="a-section" id="sez-ospite" aria-labelledby="sez-ospite-h">
        <h2 id="sez-ospite-h"><?= e(__('Ospite', 'lavolta')) ?></h2>
        <div class="field">
            <label for="guest_name"><?= e(__('Nome dell\'ospite', 'lavolta')) ?></label>
            <?= field_hint('hint-guest_name', __('Nome e cognome di chi ha prenotato: compare nel calendario e negli elenchi.', 'lavolta'), __('Mario Rossi', 'lavolta')) ?>
            <input type="text" id="guest_name" name="guest_name" maxlength="200" value="<?= e(old($values, 'guest_name')) ?>" required<?= field_attrs($errors, 'guest_name', 'err-guest_name', 'hint-guest_name') ?>>
            <?= field_error($errors, 'guest_name', 'err-guest_name') ?>
        </div>
        <div class="field">
            <label for="email"><?= e(__('Email', 'lavolta')) ?><?= optional_mark() ?></label>
            <?= field_hint('hint-email', __('Serve per scrivere all\'ospite dalla pagina della prenotazione, per esempio se la cancellate. Salvando non parte nessuna email.', 'lavolta')) ?>
            <input type="email" id="email" name="email" maxlength="254" value="<?= e(old($values, 'email')) ?>"<?= field_attrs($errors, 'email', 'err-email', 'hint-email') ?>>
            <?= field_error($errors, 'email', 'err-email') ?>
        </div>
        <div class="field">
            <label for="phone"><?= e(__('Telefono', 'lavolta')) ?><?= optional_mark() ?></label>
            <?= field_hint('hint-phone', __('Per chiamare l\'ospite. Massimo 40 caratteri.', 'lavolta'), '+39 333 1234567') ?>
            <input type="text" id="phone" name="phone" maxlength="40" value="<?= e(old($values, 'phone')) ?>"<?= field_attrs($errors, 'phone', 'err-phone', 'hint-phone') ?>>
            <?= field_error($errors, 'phone', 'err-phone') ?>
        </div>
        <div class="field">
            <label for="notes"><?= e(__('Note', 'lavolta')) ?><?= optional_mark() ?></label>
            <?= field_hint('notes-hint', __('Il sito non le mostra, ma se l\'ospite chiede i suoi dati personali le riceve anche lui. Scrivi solo ciò che serve. Niente dati sanitari né dati di altre persone.', 'lavolta'), __('arrivo previsto in serata', 'lavolta')) ?>
            <textarea id="notes" name="notes" rows="3" maxlength="2000"<?= field_attrs($errors, 'notes', 'err-notes', 'notes-hint') ?>><?= "\n" . e(old($values, 'notes')) ?></textarea>
            <?= field_error($errors, 'notes', 'err-notes') ?>
        </div>
    </section>

    <section class="a-section" id="sez-prezzo" aria-labelledby="sez-prezzo-h">
        <h2 id="sez-prezzo-h"><?= e(__('Prezzo', 'lavolta')) ?></h2>
        <div class="field">
            <label for="total"><?= e(__('Totale in euro', 'lavolta')) ?><?= optional_mark() ?></label>
            <p class="hint" id="total-hint"><?= e(__('Quanto paga l\'ospite per tutto il soggiorno. Lascialo vuoto se non lo sapete ancora.', 'lavolta')) ?><?= $totalHint !== '' ? ' ' . $totalHint : '' ?><span class="a-example"><?= e(__('Esempio: 480 oppure 480,50', 'lavolta')) ?></span></p>
            <input type="text" id="total" name="total" inputmode="decimal" value="<?= e(old($values, 'total')) ?>"<?= field_attrs($errors, 'total', 'err-total', 'total-hint') ?>>
            <?= field_error($errors, 'total', 'err-total') ?>
        </div>
<?php if ($isNew) : ?>
        <p class="hint" id="suggest-hint"><?= e(__('Se non conosci il totale, il listino può suggerirlo: appartamento, date e persone devono essere già scritti. Non salva nulla; poi puoi cambiare l\'importo.', 'lavolta')) ?></p>
        <p class="actions">
            <button type="submit" class="button button-secondary" name="suggest" value="1" formnovalidate aria-describedby="suggest-hint"><?= e(__('Calcola il totale dal listino', 'lavolta')) ?></button>
        </p>
<?php endif; ?>
    </section>
