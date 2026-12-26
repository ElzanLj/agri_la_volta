<?php
/**
 * Fields shared by the manual booking and the modification.
 *
 * @var array<string, string> $values
 * @var array<string, string> $errors
 * @var string $totalHint HTML, already escaped
 */

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\invalid_attrs;
use function LaVolta\Wp\Admin\old;

defined('ABSPATH') || exit;
?>
    <div class="field">
        <label for="check_in"><?= e(__('Arrivo', 'lavolta')) ?></label>
        <input type="date" id="check_in" name="check_in" value="<?= e(old($values, 'check_in')) ?>" required<?= invalid_attrs($errors, 'check_in', 'err-check_in') ?>>
        <?= field_error($errors, 'check_in', 'err-check_in') ?>
    </div>
    <div class="field">
        <label for="check_out"><?= e(__('Partenza', 'lavolta')) ?></label>
        <input type="date" id="check_out" name="check_out" value="<?= e(old($values, 'check_out')) ?>" required<?= invalid_attrs($errors, 'check_out', 'err-check_out') ?>>
        <?= field_error($errors, 'check_out', 'err-check_out') ?>
    </div>
    <div class="field">
        <label for="adults"><?= e(__('Adulti', 'lavolta')) ?></label>
        <input type="number" id="adults" name="adults" min="1" max="20" value="<?= e(old($values, 'adults', '2')) ?>" required<?= invalid_attrs($errors, 'adults', 'err-adults') ?>>
        <?= field_error($errors, 'adults', 'err-adults') ?>
        <?= field_error($errors, 'guests', 'err-guests') ?>
    </div>
    <div class="field">
        <label for="children"><?= e(__('Bambini', 'lavolta')) ?></label>
        <input type="number" id="children" name="children" min="0" max="20" value="<?= e(old($values, 'children', '0')) ?>"<?= invalid_attrs($errors, 'children', 'err-children') ?>>
        <?= field_error($errors, 'children', 'err-children') ?>
    </div>
    <div class="field">
        <label for="pets"><?= e(__('Animali', 'lavolta')) ?></label>
        <input type="number" id="pets" name="pets" min="0" max="10" value="<?= e(old($values, 'pets', '0')) ?>"<?= invalid_attrs($errors, 'pets', 'err-pets') ?>>
        <?= field_error($errors, 'pets', 'err-pets') ?>
    </div>
    <div class="field">
        <label for="guest_name"><?= e(__('Nome dell\'ospite', 'lavolta')) ?></label>
        <input type="text" id="guest_name" name="guest_name" maxlength="200" value="<?= e(old($values, 'guest_name')) ?>" required<?= invalid_attrs($errors, 'guest_name', 'err-guest_name') ?>>
        <?= field_error($errors, 'guest_name', 'err-guest_name') ?>
    </div>
    <div class="field">
        <label for="email"><?= e(__('Email (facoltativa)', 'lavolta')) ?></label>
        <input type="email" id="email" name="email" maxlength="254" value="<?= e(old($values, 'email')) ?>"<?= invalid_attrs($errors, 'email', 'err-email') ?>>
        <?= field_error($errors, 'email', 'err-email') ?>
    </div>
    <div class="field">
        <label for="phone"><?= e(__('Telefono (facoltativo)', 'lavolta')) ?></label>
        <input type="text" id="phone" name="phone" maxlength="40" value="<?= e(old($values, 'phone')) ?>"<?= invalid_attrs($errors, 'phone', 'err-phone') ?>>
        <?= field_error($errors, 'phone', 'err-phone') ?>
    </div>
    <div class="field">
        <label for="total"><?= e(__('Totale in euro (facoltativo)', 'lavolta')) ?></label>
        <input type="text" id="total" name="total" inputmode="decimal" value="<?= e(old($values, 'total')) ?>"<?= invalid_attrs($errors, 'total', 'err-total') ?>>
        <?= $totalHint ?>
        <?= field_error($errors, 'total', 'err-total') ?>
    </div>
    <div class="field">
        <label for="notes"><?= e(__('Note', 'lavolta')) ?></label>
        <textarea id="notes" name="notes" rows="3" maxlength="2000"<?= invalid_attrs($errors, 'notes', 'err-notes') ?>><?= "\n" . e(old($values, 'notes')) ?></textarea>
        <p class="hint" id="notes-hint"><?= e(__('Scrivi solo ciò che serve. Niente dati sanitari né dati di altre persone.', 'lavolta')) ?></p>
        <?= field_error($errors, 'notes', 'err-notes') ?>
    </div>
