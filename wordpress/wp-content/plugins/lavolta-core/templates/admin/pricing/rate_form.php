<?php
/**
 * @var ?int $id
 * @var array<string, string> $values
 * @var array<string, string> $errors
 * @var ?string $notice
 * @var list<array<string, mixed>> $apartments
 * @var int $version the row_version the form was opened on (editing)
 * @var bool $stale somebody else saved this record meanwhile
 * @var array<string, string> $warnings by field: unusual but allowed (the box "save anyway")
 */

use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\row_version_field;

defined('ABSPATH') || exit;

// Each field is described by its hint, and by its error when there is one.
$attrs = static function (string $field) use ($errors): string {
    return ' aria-describedby="hint-' . e($field) . (isset($errors[$field]) ? ' err-' . e($field) : '') . '"'
        . (isset($errors[$field]) ? ' aria-invalid="true"' : '');
};

$apartmentId = old($values, 'apartment_id');
$action = $id === null
    ? AdminUrl::page('listino', ['view' => 'nuova-tariffa', 'appartamento' => $apartmentId])
    : AdminUrl::page('listino', ['view' => 'tariffa', 'id' => $id]);
?>
<p><a href="<?= esc_url(AdminUrl::page('listino', ['appartamento' => $apartmentId])) ?>"><?= e(__('← Listino', 'lavolta')) ?></a></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale && $id !== null) : ?> <a href="<?= esc_url($action) ?>"><?= e(__('Ricarica i valori attuali', 'lavolta')) ?></a>.<?php endif; ?></p>
<?php endif; ?>
<?php if ($errors !== []) : ?>
<p class="alert alert-error" role="alert"><?= e(__('Controlla i campi evidenziati.', 'lavolta')) ?></p>
<?php endif; ?>

<details class="a-guide">
    <summary><?= e(__('Cos\'è una tariffa', 'lavolta')) ?></summary>
    <p><?= e(__('Una tariffa dice quanto costa una notte in un appartamento in un certo periodo. Per coprire l\'anno crea più tariffe una dopo l\'altra (per esempio bassa stagione, luglio, agosto). Le persone in più, i bambini, gli animali e la pulizia si aggiungono a parte con le «regole aggiuntive».', 'lavolta')) ?></p>
</details>

<form method="post" action="<?= esc_url($action) ?>" class="form-narrow">
    <?= $id === null ? nonce_field('rate_create') : nonce_field('rate_update', $id) ?>
    <input type="hidden" name="lavolta_form" value="<?= $id === null ? 'rate_create' : 'rate_update' ?>">
<?php if ($id !== null) : ?>
    <?= row_version_field($version) ?>
<?php endif; ?>
<?php if ($warnings !== []) : ?>
    <div class="lv-notice" role="alert" id="warnings">
        <p><strong><?= e(__('Attenzione, non è stato salvato nulla.', 'lavolta')) ?></strong></p>
        <ul>
<?php foreach ($warnings as $message) : ?>
            <li><?= e($message) ?></li>
<?php endforeach; ?>
        </ul>
        <div class="field field-check">
            <input type="checkbox" id="confirm_warnings" name="confirm_warnings" value="1">
            <label for="confirm_warnings"><?= e(__('Ho controllato, salva comunque', 'lavolta')) ?></label>
        </div>
    </div>
<?php endif; ?>

<?php if ($id === null) : ?>
    <div class="field">
        <label for="apartment_id"><?= e(__('Appartamento', 'lavolta')) ?></label>
        <select id="apartment_id" name="apartment_id" required<?= $attrs('apartment_id') ?>>
<?php foreach ($apartments as $a) : ?>
            <option value="<?= e((string) $a['id']) ?>"<?= $apartmentId === (string) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option>
<?php endforeach; ?>
        </select>
        <p class="hint" id="hint-apartment_id"><?= e(__('La tariffa vale solo per questo appartamento. Per usarla anche sugli altri, dopo il salvataggio usa «Copia periodi» nel listino.', 'lavolta')) ?></p>
        <?= field_error($errors, 'apartment_id', 'err-apartment_id') ?>
    </div>
<?php else : ?>
    <input type="hidden" name="apartment_id" value="<?= e($apartmentId) ?>">
<?php endif; ?>

    <div class="field">
        <label for="label_it"><?= e(__('Nome del periodo (italiano)', 'lavolta')) ?></label>
        <input type="text" id="label_it" name="label_it" maxlength="100" value="<?= e(old($values, 'label_it')) ?>" required<?= $attrs('label_it') ?>>
        <p class="hint" id="hint-label_it"><?= e(__('Serve a riconoscere il periodo, per esempio «Bassa stagione», «Luglio» o «Ferragosto».', 'lavolta')) ?></p>
        <?= field_error($errors, 'label_it', 'err-label_it') ?>
    </div>
    <div class="field">
        <label for="label_en"><?= e(__('Nome del periodo (inglese, facoltativo)', 'lavolta')) ?></label>
        <input type="text" id="label_en" name="label_en" maxlength="100" value="<?= e(old($values, 'label_en')) ?>"<?= $attrs('label_en') ?>>
        <p class="hint" id="hint-label_en"><?= e(__('Lo stesso nome in inglese, per le pagine inglesi del sito.', 'lavolta')) ?></p>
        <?= field_error($errors, 'label_en', 'err-label_en') ?>
    </div>
    <div class="field">
        <label for="start_date"><?= e(__('Dal', 'lavolta')) ?></label>
        <input type="date" id="start_date" name="start_date" value="<?= e(old($values, 'start_date')) ?>" required<?= $attrs('start_date') ?>>
        <p class="hint" id="hint-start_date"><?= e(__('La prima notte del periodo.', 'lavolta')) ?></p>
        <?= field_error($errors, 'start_date', 'err-start_date') ?>
    </div>
    <div class="field">
        <label for="end_date"><?= e(__('Al (escluso)', 'lavolta')) ?></label>
        <input type="date" id="end_date" name="end_date" value="<?= e(old($values, 'end_date')) ?>" required<?= $attrs('end_date') ?>>
        <p class="hint" id="hint-end_date"><?= e(__('Il giorno dopo l\'ultima notte. Esempio: per tutto luglio scrivi dal 1 luglio al 1 agosto. Così il periodo successivo può iniziare proprio il 1 agosto senza sovrapporsi.', 'lavolta')) ?></p>
        <?= field_error($errors, 'end_date', 'err-end_date') ?>
    </div>
    <div class="field">
        <label for="nightly_rate"><?= e(__('Prezzo a notte (euro)', 'lavolta')) ?></label>
        <input type="text" id="nightly_rate" name="nightly_rate" inputmode="decimal" value="<?= e(old($values, 'nightly_rate')) ?>" required<?= $attrs('nightly_rate') ?>>
        <p class="hint" id="hint-nightly_rate"><?= e(__('Quanto costa una notte nell\'appartamento, per esempio 90 oppure 90,50. Scrivi 0 se fai pagare solo a persona con le regole aggiuntive.', 'lavolta')) ?></p>
        <?= field_error($errors, 'nightly_rate', 'err-nightly_rate') ?>
    </div>
    <div class="field">
        <label for="min_nights"><?= e(__('Soggiorno minimo (notti, facoltativo)', 'lavolta')) ?></label>
        <input type="number" id="min_nights" name="min_nights" min="1" max="60" value="<?= e(old($values, 'min_nights')) ?>"<?= $attrs('min_nights') ?>>
        <p class="hint" id="hint-min_nights"><?= e(__('Le notti minime per chi arriva in questo periodo, per esempio 7 a Ferragosto. Lascialo vuoto se non c\'è un minimo.', 'lavolta')) ?></p>
        <?= field_error($errors, 'min_nights', 'err-min_nights') ?>
    </div>
    <div class="field field-check">
        <input type="checkbox" id="is_active" name="is_active" value="1" aria-describedby="hint-is_active"<?= old($values, 'is_active') === '1' ? ' checked' : '' ?>>
        <label for="is_active"><?= e(__('Tariffa attiva', 'lavolta')) ?></label>
        <p class="hint" id="hint-is_active"><?= e(__('Se la togli, la tariffa resta salvata ma il sito non la usa per calcolare i prezzi.', 'lavolta')) ?></p>
    </div>

    <button type="submit" class="button"><?= e(__('Salva', 'lavolta')) ?></button>
</form>
