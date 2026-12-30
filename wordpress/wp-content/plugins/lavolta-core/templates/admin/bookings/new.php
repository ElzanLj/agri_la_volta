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
use function LaVolta\Wp\Admin\error_summary;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;

$origins = array_diff_key(Labels::ORIGINS, ['website' => true]); // "website" is reserved for approved requests
$sections = ['sez-soggiorno' => __('Soggiorno', 'lavolta'), 'sez-ospite' => __('Ospite', 'lavolta'), 'sez-prezzo' => __('Prezzo', 'lavolta')];
?>
<p><a href="<?= admin_link('prenotazioni') ?>">← <?= e(__('Tutte le prenotazioni', 'lavolta')) ?></a></p>
<p class="a-why"><?= e(__('Per prenotazioni ricevute da telefono, email, agenzie o altri canali. Appena la registri, quelle notti risultano occupate nel calendario. All\'ospite non parte nessuna email.', 'lavolta')) ?></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?></p>
<?php endif; ?>
<?= error_summary($errors, '', ['total_cents' => null, 'guests' => 'adults']) ?>
<?php if ($suggestion !== null) : ?>
<p class="alert a-info" role="status"><?= e($suggestion) ?></p>
<?php endif; ?>
<?php if ($warnings !== []) : ?>
<?php View::part('bookings/_warnings', ['warnings' => $warnings, 'form' => 'manual-booking']); ?>
<?php endif; ?>

<nav class="a-toc" aria-label="<?= e(__('Parti del modulo', 'lavolta')) ?>">
    <ol>
<?php foreach ($sections as $anchor => $label) : ?>
        <li><a href="#<?= e($anchor) ?>"><?= e($label) ?></a></li>
<?php endforeach; ?>
    </ol>
</nav>

<form method="post" action="<?= esc_url(AdminUrl::page('prenotazioni', ['view' => 'nuova'])) ?>" class="form-wide" id="manual-booking">
    <?= nonce_field('booking_create') ?>
    <input type="hidden" name="lavolta_form" value="create">
    <?php /* Pressing Enter in a field registers the booking, as before: the first submit button of a form is the one Enter uses. */ ?>
    <button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true"><?= e(__('Registra la prenotazione', 'lavolta')) ?></button>

<?php View::part('bookings/_fields', ['values' => $values, 'errors' => $errors, 'totalHint' => '', 'apartments' => $apartments, 'origins' => $origins]); ?>

    <div class="a-savebar">
        <button type="submit" class="button"><?= e(__('Registra la prenotazione', 'lavolta')) ?></button>
        <span class="hint"><?= e(__('Le date vengono ricontrollate al salvataggio.', 'lavolta')) ?></span>
    </div>
</form>
