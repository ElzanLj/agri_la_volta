<?php
/**
 * @var array<string, mixed> $booking
 * @var string $locale
 * @var string $subject
 * @var string $body
 * @var array<string, string> $errors
 * @var ?string $mailto
 * @var bool $hasEmail
 */

use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\invalid_attrs;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;

$id = (int) $booking['id'];
?>
<p><a href="<?= admin_link('prenotazioni', ['id' => $id]) ?>">← <?= e(__('Torna alla prenotazione', 'lavolta')) ?></a></p>

<p>
    <?= e(__('Questa è una bozza: non viene inviata automaticamente. Leggila, modificala e poi invia (oppure copia il testo).', 'lavolta')) ?>
    <?= e(__('Lingua:', 'lavolta')) ?>
    <a href="<?= admin_link('prenotazioni', ['id' => $id, 'view' => 'bozza', 'lingua' => 'it']) ?>"><?= e(__('italiano', 'lavolta')) ?></a> ·
    <a href="<?= admin_link('prenotazioni', ['id' => $id, 'view' => 'bozza', 'lingua' => 'en']) ?>"><?= e(__('inglese', 'lavolta')) ?></a>
    <?= e(__('(cambiare lingua ripristina il testo predefinito).', 'lavolta')) ?>
</p>
<p>
    <?= e(__('Destinatario:', 'lavolta')) ?>
<?php if ($hasEmail) : ?>
    <?= e((string) $booking['email']) ?>
<?php else : ?>
    <strong><?= e(__('nessun indirizzo email', 'lavolta')) ?></strong> — <?= e(__('copia il testo e invialo con un altro mezzo.', 'lavolta')) ?>
<?php endif; ?>
</p>

<?php if ($errors !== []) : ?>
<p class="alert alert-error" role="alert"><?= e(__('Correggi i campi evidenziati.', 'lavolta')) ?></p>
<?php endif; ?>

<form method="post" action="<?= esc_url(AdminUrl::page('prenotazioni', ['id' => $id, 'view' => 'bozza'])) ?>" class="form-narrow">
    <?= nonce_field('booking_draft', $id) ?>
    <input type="hidden" name="lavolta_form" value="draft">
    <input type="hidden" name="lingua" value="<?= e($locale) ?>">
    <div class="field">
        <label for="subject"><?= e(__('Oggetto', 'lavolta')) ?></label>
        <input type="text" id="subject" name="subject" maxlength="200" value="<?= e($subject) ?>" required<?= invalid_attrs($errors, 'subject', 'err-subject') ?>>
        <?= field_error($errors, 'subject', 'err-subject') ?>
    </div>
    <div class="field">
        <label for="body"><?= e(__('Testo', 'lavolta')) ?></label>
        <textarea id="body" name="body" rows="14" maxlength="10000" required<?= invalid_attrs($errors, 'body', 'err-body') ?>><?= "\n" . e($body) ?></textarea>
        <?= field_error($errors, 'body', 'err-body') ?>
    </div>
<?php if ($hasEmail) : ?>
    <button type="submit" class="button"><?= e(__('Invia email al cliente', 'lavolta')) ?></button>
<?php endif; ?>
</form>

<?php if ($mailto !== null) : ?>
<p><?= e(__('In alternativa:', 'lavolta')) ?> <a href="<?= esc_url($mailto) ?>"><?= e(__('apri nel programma di posta', 'lavolta')) ?></a> <?= e(__('(con il testo predefinito).', 'lavolta')) ?></p>
<?php endif; ?>
