<?php
/**
 * @var array<string, mixed> $row
 * @var array<string, string> $values
 * @var list<string> $selected ids of the amenities that are ticked
 * @var int $version
 * @var array<string, string> $errors
 * @var ?string $notice
 * @var bool $stale
 * @var list<array<string, mixed>>|null $affected requests and bookings the change touches, awaiting confirmation
 * @var list<array<string, mixed>> $photos the gallery
 * @var list<array<string, mixed>> $available photographs of the library not yet in the gallery
 * @var list<array<string, mixed>> $catalogue the amenities
 * @var int $galleryMax
 */

use App\Http\Admin\Labels;
use App\Site\ImageSet;

/** Renders a labelled text/number input with its error message. */
$input = static function (string $field, string $label, string $type = 'text', string $extra = '', string $hint = '') use ($values, $errors): string {
    $id = 'f-' . $field;
    $describedBy = trim(($hint !== '' ? 'hint-' . $field : '') . (isset($errors[$field]) ? ' err-' . $field : ''));
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>'
        . '<input type="' . e($type) . '" id="' . e($id) . '" name="' . e($field) . '" value="' . e(old($values, $field)) . '" ' . $extra
        . ($describedBy !== '' ? ' aria-describedby="' . e($describedBy) . '"' : '') . (isset($errors[$field]) ? ' aria-invalid="true"' : '') . '>'
        . ($hint !== '' ? '<p class="hint" id="hint-' . e($field) . '">' . e($hint) . '</p>' : '')
        . field_error($errors, $field, 'err-' . $field) . '</div>';
};
$area = static function (string $field, string $label, int $max) use ($values, $errors): string {
    $id = 'f-' . $field;
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>'
        . '<textarea id="' . e($id) . '" name="' . e($field) . '" rows="4" maxlength="' . $max . '"' . invalid_attrs($errors, $field, 'err-' . $field) . '>'
        . e(old($values, $field)) . '</textarea>' . field_error($errors, $field, 'err-' . $field) . '</div>';
};
$apartmentUrl = '/admin/appartamenti/' . (int) $row['id'];
$photoCount = count($photos);
?>
<h1>Appartamento <?= e($row['name']) ?></h1>
<p><a href="<?= e(url('/admin/appartamenti')) ?>">← Tutti gli appartamenti</a></p>
<p>Indirizzo web (non modificabile, per non rompere i link): <code><?= e($row['slug']) ?></code>.</p>

<?php if ($notice !== null): ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale): ?> <a href="<?= e(url($apartmentUrl)) ?>">Ricarica i valori attuali</a>.<?php endif; ?></p>
<?php endif; ?>
<?php if ($errors !== []): ?>
<p class="alert alert-error" role="alert">Controlla i campi evidenziati.</p>
<?php endif; ?>

<section aria-labelledby="gallery-h">
    <h2 id="gallery-h">Foto (<?= e((string) $photoCount) ?> di <?= e((string) $galleryMax) ?>)</h2>
    <p class="hint">La prima foto è la copertina: compare nelle schede e nell'anteprima sui social. Le foto si caricano dalla pagina <a href="<?= e(url('/admin/foto')) ?>">Foto</a>. Togliere una foto da qui non la cancella dalla libreria. Se l'appartamento non ha foto, sul sito resta il segnaposto.</p>
<?php if ($photos === []): ?>
    <p>Nessuna foto in questa galleria.</p>
<?php else: ?>
    <ol class="media-list">
<?php foreach ($photos as $i => $photo): ?>
        <li>
            <div class="media-thumb"><?= ImageSet::pictureFromMedia($photo, 'it', false, 'media-photo', '12rem') ?></div>
            <div class="media-info">
                <p><strong><?= e($i === 0 ? 'Copertina' : 'Foto ' . ($i + 1)) ?></strong> · foto n. <?= (int) $photo['id'] ?></p>
                <p><?= e((string) $photo['alt_it']) ?><?= ($photo['alt_en'] ?? '') === '' ? ' <span class="tag">manca EN</span>' : '' ?></p>
                <div class="actions">
<?php foreach (['su' => ['Su', $i > 0], 'giu' => ['Giù', $i < $photoCount - 1], 'togli' => ['Togli', true]] as $action => [$label, $enabled]): ?>
                    <form method="post" action="<?= e(url($apartmentUrl . '/foto/' . (int) $photo['entry_id'] . '/' . $action)) ?>" class="inline-form">
                        <?= csrf_field() ?>
                        <button type="submit" class="button button-secondary button-small"<?= $enabled ? '' : ' disabled' ?>><?= e($label) ?><span class="visually-hidden"> la foto n. <?= (int) $photo['id'] ?></span></button>
                    </form>
<?php endforeach; ?>
                </div>
            </div>
        </li>
<?php endforeach; ?>
    </ol>
<?php endif; ?>
<?php if ($photoCount >= $galleryMax): ?>
    <p class="notice">La galleria ha già <?= e((string) $galleryMax) ?> foto, il massimo: toglierne una per aggiungerne altre.</p>
<?php elseif ($available === []): ?>
    <p class="hint">Non ci sono altre foto nella libreria da aggiungere. <a href="<?= e(url('/admin/foto')) ?>">Carica una foto</a>.</p>
<?php else: ?>
    <form method="post" action="<?= e(url($apartmentUrl . '/foto')) ?>" class="form-narrow">
        <?= csrf_field() ?>
        <div class="field">
            <label for="f-media_id">Aggiungi una foto dalla libreria</label>
            <select id="f-media_id" name="media_id">
<?php foreach ($available as $photo): ?>
                <option value="<?= (int) $photo['id'] ?>">n. <?= (int) $photo['id'] ?> — <?= e((string) $photo['alt_it']) ?></option>
<?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="button button-secondary">Aggiungi alla galleria</button>
    </form>
<?php endif; ?>
</section>

<form method="post" action="<?= e(url($apartmentUrl)) ?>" class="form-narrow">
    <?= csrf_field() ?>
    <?= row_version_field($version) ?>

<?php if ($affected !== null && $affected !== []): ?>
    <div class="alert alert-error" role="alert" id="consequences">
        <p><strong>Attenzione: questa modifica tocca richieste e prenotazioni che esistono già.</strong> Non è stato salvato nulla. Elenco (non viene cambiato nulla di ciò che è elencato):</p>
        <ul>
<?php foreach ($affected as $item): ?>
            <li><?= $item['type'] === 'booking' ? 'Prenotazione ' : 'Richiesta ' ?><?= e((string) $item['ref']) ?> — dal <?= e(Labels::date((string) $item['check_in'])) ?> al <?= e(Labels::date((string) $item['check_out'])) ?>, <?= e((string) $item['guests']) ?> <?= (int) $item['guests'] === 1 ? 'persona' : 'persone' ?> (<?= e(implode('; ', $item['reasons'])) ?>)</li>
<?php endforeach; ?>
        </ul>
        <div class="field field-check">
            <input type="checkbox" id="f-confirm_consequences" name="confirm_consequences" value="1">
            <label for="f-confirm_consequences">Ho capito, salva comunque</label>
        </div>
    </div>
<?php endif; ?>

    <?= $input('name', 'Nome', 'text', 'maxlength="100" required') ?>
    <?= $input('sort_order', 'Ordine di visualizzazione', 'text', 'inputmode="numeric"') ?>

    <div class="field">
        <label><input type="checkbox" name="is_active" value="1"<?= old($values, 'is_active') === '1' ? ' checked' : '' ?>> Appartamento attivo (visibile sul sito)</label>
    </div>
    <div class="field">
        <label><input type="checkbox" name="accepts_online_requests" value="1"<?= old($values, 'accepts_online_requests') === '1' ? ' checked' : '' ?>> Accetta richieste dal sito</label>
    </div>

    <div class="field">
        <label for="f-management_mode">Gestione</label>
        <select id="f-management_mode" name="management_mode"<?= invalid_attrs($errors, 'management_mode', 'err-management_mode') ?>>
            <option value="direct"<?= old($values, 'management_mode', 'direct') === 'direct' ? ' selected' : '' ?>>Diretta</option>
            <option value="agency"<?= old($values, 'management_mode') === 'agency' ? ' selected' : '' ?>>Temporaneamente tramite agenzia</option>
        </select>
        <?= field_error($errors, 'management_mode', 'err-management_mode') ?>
    </div>
    <?= $input('managing_agency', 'Agenzia (solo se gestito da agenzia)', 'text', 'maxlength="100"') ?>

    <h2>Capienza e dotazioni</h2>
    <p>Lasciare vuoto = non configurato (nessun limite applicato).</p>
    <?= $input('max_guests', 'Ospiti massimi (adulti + bambini)', 'number', 'min="1" max="50"') ?>
    <div class="field field-check">
        <input type="checkbox" id="f-min_guests_enabled" name="min_guests_enabled" value="1"<?= old($values, 'min_guests_enabled') === '1' ? ' checked' : '' ?> aria-describedby="hint-min_guests_enabled">
        <label for="f-min_guests_enabled">Regola «numero minimo di persone» attiva</label>
        <p class="hint" id="hint-min_guests_enabled">Se è attiva, chi chiede disponibilità dal sito per meno persone di questo numero non può inviare la richiesta per questo appartamento e vede l'invito a contattarvi. Se la spegni, vale di nuovo «almeno 1 adulto» e il numero qui sotto resta salvato per quando la riaccendi. Le richieste e le prenotazioni che esistono già non cambiano.</p>
    </div>
    <?= $input('min_guests', 'Numero minimo di persone (adulti + bambini)', 'number', 'min="1" max="50"', 'Obbligatorio se la regola è attiva; non può superare gli ospiti massimi. Esempio: 2.') ?>
    <?= $input('max_children', 'Bambini massimi', 'number', 'min="0" max="20"', 'Non può superare gli ospiti massimi. Se lo lasci vuoto, nessun limite.') ?>
    <?= $input('max_pets', 'Animali massimi (0 = non ammessi)', 'number', 'min="0" max="20"') ?>
    <?= $input('bedrooms', 'Camere', 'number', 'min="0" max="30"') ?>
    <?= $input('beds', 'Letti', 'number', 'min="0" max="60"') ?>

    <h2>Piano e accessibilità</h2>
    <?= $input('floor', 'Piano', 'text', 'maxlength="50"', 'Per esempio «Piano terra» o «Primo piano». Massimo 50 caratteri. Se lo lasci vuoto, non compare sul sito.') ?>
    <div class="field">
        <label for="f-step_free">Accessibile senza scale</label>
        <select id="f-step_free" name="step_free" aria-describedby="hint-step_free<?= isset($errors['step_free']) ? ' err-step_free' : '' ?>"<?= isset($errors['step_free']) ? ' aria-invalid="true"' : '' ?>>
            <option value=""<?= old($values, 'step_free') === '' ? ' selected' : '' ?>>Non indicato</option>
            <option value="1"<?= old($values, 'step_free') === '1' ? ' selected' : '' ?>>Sì</option>
            <option value="0"<?= old($values, 'step_free') === '0' ? ' selected' : '' ?>>No</option>
        </select>
        <p class="hint" id="hint-step_free">È un'affermazione sul tuo alloggio, visibile agli ospiti: scegli «Sì» solo dopo aver verificato di persona che non ci sono gradini dall'auto all'ingresso e dentro l'appartamento. Se non sei sicuro lascia «Non indicato»: sul sito non compare nulla.</p>
        <?= field_error($errors, 'step_free', 'err-step_free') ?>
    </div>

    <h2>Servizi</h2>
    <fieldset>
        <legend>Servizi di questo appartamento</legend>
<?php if ($catalogue === []): ?>
        <p>Il catalogo dei servizi è vuoto. <a href="<?= e(url('/admin/servizi')) ?>">Aggiungi i servizi</a>.</p>
<?php else: ?>
<?php foreach ($catalogue as $amenity): ?>
        <div class="field field-check">
            <input type="checkbox" id="f-amenity-<?= (int) $amenity['id'] ?>" name="amenity_ids[]" value="<?= (int) $amenity['id'] ?>"<?= in_array((string) (int) $amenity['id'], $selected, true) ? ' checked' : '' ?>>
            <label for="f-amenity-<?= (int) $amenity['id'] ?>"><?= e((string) $amenity['name_it']) ?><?= (int) $amenity['is_active'] === 1 ? '' : ' (non attivo: non compare sul sito)' ?></label>
        </div>
<?php endforeach; ?>
<?php endif; ?>
        <?= field_error($errors, 'amenity_ids', 'err-amenity_ids') ?>
        <p class="hint">Al massimo 30 servizi. Se non ne spunti nessuno, la sezione «Servizi» non compare. L'elenco si gestisce in <a href="<?= e(url('/admin/servizi')) ?>">Servizi</a>.</p>
    </fieldset>

    <h2>Orari e prezzo indicativo</h2>
    <p class="hint">Se lasci vuoti gli orari, valgono quelli comuni di <a href="<?= e(url('/admin/impostazioni')) ?>">Impostazioni</a>.</p>
    <?= $input('check_in_from', 'Arrivo dalle (HH:MM)', 'time') ?>
    <?= $input('check_in_until', 'Arrivo fino alle (HH:MM)', 'time') ?>
    <?= $input('check_out_until', 'Partenza entro le (HH:MM)', 'time') ?>
    <?= $input('indicative_price', 'Prezzo indicativo a notte in euro (solo visualizzazione, non usato nei calcoli)', 'text', 'inputmode="decimal"') ?>

<?php foreach (['it' => 'Italiano', 'en' => 'Inglese'] as $locale => $name): ?>
    <h2>Testi in <?= e(strtolower($name)) ?></h2>
    <?= $input("short_description_{$locale}", "Descrizione breve per le schede ({$name})", 'text', 'maxlength="160"', 'Massimo 160 caratteri, una riga. Compare nelle schede e come descrizione per Google se manca quella dedicata. Se la lasci vuota, la scheda mostra solo i dati numerici.') ?>
    <?= $area("description_{$locale}", "Descrizione ({$name})", 5000) ?>
    <?= $area("rules_{$locale}", "Regole ({$name})", 5000) ?>
    <?= $area("amenities_{$locale}", "Servizi in testo libero ({$name}) — vecchio elenco, una voce per riga: si usa solo se non spunti nessun servizio sopra", 2000) ?>
    <?= $input("meta_title_{$locale}", "Titolo per i motori di ricerca ({$name})", 'text', 'maxlength="255"') ?>
    <?= $input("meta_description_{$locale}", "Descrizione per i motori di ricerca ({$name})", 'text', 'maxlength="300"') ?>
<?php endforeach; ?>

    <button type="submit" class="button">Salva</button>
</form>
