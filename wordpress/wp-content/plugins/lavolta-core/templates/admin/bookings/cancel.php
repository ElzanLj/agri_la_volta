<?php
/**
 * @var array<string, mixed> $row
 * @var string $reason
 * @var array<string, string> $errors
 * @var ?string $notice
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\invalid_attrs;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;

$id = (int) $row['id'];
?>
<p><a href="<?= admin_link('prenotazioni', ['id' => $id]) ?>">← <?= e(__('Torna alla prenotazione', 'lavolta')) ?></a></p>

<p>
    <?= e($row['guest_name']) ?> · <?= e($row['apartment_name']) ?> ·
    <?= e(sprintf(__('dal %1$s al %2$s', 'lavolta'), Labels::date($row['check_in']), Labels::date($row['check_out']))) ?>
</p>
<p><?= e(__('Le date torneranno disponibili. L\'email di cancellazione al cliente sarà una bozza modificabile e non viene inviata automaticamente.', 'lavolta')) ?></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?></p>
<?php endif; ?>

<form method="post" action="<?= esc_url(AdminUrl::page('prenotazioni', ['id' => $id, 'view' => 'cancella'])) ?>" class="form-narrow">
    <?= nonce_field('booking_cancel', $id) ?>
    <input type="hidden" name="lavolta_form" value="cancel">
    <div class="field">
        <label for="motivo"><?= e(__('Motivo (facoltativo, solo uso interno)', 'lavolta')) ?></label>
        <textarea id="motivo" name="motivo" rows="3" maxlength="1000"<?= isset($errors['motivo']) ? invalid_attrs($errors, 'motivo', 'err-motivo') : ' aria-describedby="motivo-aiuto"' ?>><?= e($reason) ?></textarea>
        <p class="hint" id="motivo-aiuto"><?= e(__('Scrivi solo ciò che serve. Niente dati sanitari né dati di altre persone.', 'lavolta')) ?></p>
        <?= field_error($errors, 'motivo', 'err-motivo') ?>
    </div>
    <button type="submit" class="button"><?= e(__('Conferma la cancellazione', 'lavolta')) ?></button>
    <a href="<?= admin_link('prenotazioni', ['id' => $id]) ?>"><?= e(__('Annulla', 'lavolta')) ?></a>
</form>
