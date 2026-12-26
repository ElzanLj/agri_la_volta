<?php
/**
 * @var list<array<string, mixed>> $apartments
 * @var ?string $notice
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;

$forms = [
    'richieste' => [__('Richieste', 'lavolta'), Labels::REQUEST_STATUSES, false],
    'prenotazioni' => [__('Prenotazioni', 'lavolta'), Labels::BOOKING_STATUSES, true],
];
?>
<p><?= e(__('File CSV con separatore «;», aperti da Excel, LibreOffice e Google Sheets. Contengono dati personali dei clienti: conservali con cura. Le celle che potrebbero essere lette come formule vengono precedute da un apostrofo (anche i numeri di telefono che iniziano con «+»).', 'lavolta')) ?></p>
<p><?= e(__('Prima di scaricare ti viene chiesta di nuovo la password: dopo averla scritta torni qui e scegli di nuovo cosa scaricare.', 'lavolta')) ?></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?></p>
<?php endif; ?>

<?php foreach ($forms as $kind => [$title, $statuses, $withOrigin]) : ?>
<h2><?= e($title) ?></h2>
<form method="post" action="<?= esc_url(AdminUrl::page('export')) ?>" class="filters">
    <?= nonce_field('export') ?>
    <input type="hidden" name="csv" value="<?= e($kind) ?>">
    <div class="field">
        <label for="<?= e($kind) ?>-stato"><?= e(__('Stato', 'lavolta')) ?></label>
        <select id="<?= e($kind) ?>-stato" name="stato">
            <option value=""><?= e(__('Tutti', 'lavolta')) ?></option>
<?php foreach ($statuses as $value => $label) : ?>
            <option value="<?= e($value) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="<?= e($kind) ?>-app"><?= e(__('Appartamento', 'lavolta')) ?></label>
        <select id="<?= e($kind) ?>-app" name="appartamento">
            <option value=""><?= e(__('Tutti', 'lavolta')) ?></option>
<?php foreach ($apartments as $a) : ?>
            <option value="<?= e((string) $a['id']) ?>"><?= e($a['name']) ?></option>
<?php endforeach; ?>
        </select>
    </div>
<?php if ($withOrigin) : ?>
    <div class="field">
        <label for="<?= e($kind) ?>-origine"><?= e(__('Origine', 'lavolta')) ?></label>
        <select id="<?= e($kind) ?>-origine" name="origine">
            <option value=""><?= e(__('Tutte', 'lavolta')) ?></option>
<?php foreach (Labels::ORIGINS as $value => $label) : ?>
            <option value="<?= e($value) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
        </select>
    </div>
<?php endif; ?>
    <div class="field">
        <label for="<?= e($kind) ?>-dal"><?= e(__('Soggiorni dal', 'lavolta')) ?></label>
        <input type="date" id="<?= e($kind) ?>-dal" name="dal">
    </div>
    <div class="field">
        <label for="<?= e($kind) ?>-al"><?= e(__('al (escluso)', 'lavolta')) ?></label>
        <input type="date" id="<?= e($kind) ?>-al" name="al">
    </div>
    <div class="field"><button type="submit" class="button"><?= e(__('Scarica CSV', 'lavolta')) ?></button></div>
</form>
<?php endforeach; ?>
