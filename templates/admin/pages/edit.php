<?php
/**
 * @var array<string, mixed> $page
 * @var string $label
 * @var array<string, string> $values
 * @var int $version
 * @var array<string, string> $errors
 * @var ?string $notice
 * @var bool $stale
 * @var list<array<string, mixed>> $sections
 * @var int $sectionsMax
 * @var list<array<string, mixed>> $media
 */
use App\Service\PageAdminService;
use App\Site\ImageSet;

$key = (string) $page['page_key'];
$pageUrl = '/admin/pagine/' . $key;
$isHome = $key === 'home';
$isDraftPage = in_array($key, PageAdminService::DRAFT_PAGES, true);

$field = static function (string $name, string $label, string $hint, bool $multiline = false, int $max = 120) use ($values, $errors): string {
    $id = 'f-' . $name;
    $describedBy = trim('hint-' . $name . (isset($errors[$name]) ? ' err-' . $name : ''));
    $control = $multiline
        ? '<textarea id="' . e($id) . '" name="' . e($name) . '" rows="3" maxlength="' . $max . '" aria-describedby="' . e($describedBy) . '"' . (isset($errors[$name]) ? ' aria-invalid="true"' : '') . '>' . e(old($values, $name)) . '</textarea>'
        : '<input type="text" id="' . e($id) . '" name="' . e($name) . '" value="' . e(old($values, $name)) . '" maxlength="' . $max . '" aria-describedby="' . e($describedBy) . '"' . (isset($errors[$name]) ? ' aria-invalid="true"' : '') . '>';
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>' . $control
        . '<p class="hint" id="hint-' . e($name) . '">' . e($hint) . '</p>' . field_error($errors, $name, 'err-' . $name) . '</div>';
};
?>
<h1>Pagina «<?= e($label) ?>»</h1>
<p><a href="<?= e(url('/admin/pagine')) ?>">← Tutte le pagine</a></p>

<?php if ($notice !== null): ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale): ?> <a href="<?= e(url($pageUrl)) ?>">Ricarica i valori attuali</a>.<?php endif; ?></p>
<?php endif; ?>
<?php if ($errors !== []): ?>
<p class="alert alert-error" role="alert">Non salvato: controlla i campi evidenziati.</p>
<?php endif; ?>

<form method="post" action="<?= e(url($pageUrl)) ?>" class="form-narrow">
    <?= csrf_field() ?>
    <?= row_version_field($version) ?>

    <h2>Italiano</h2>
    <?= $field('title_it', 'Titolo', 'Massimo 120 caratteri. Se lo lasci vuoto, il sito usa il titolo di prima.') ?>
    <?= $field('intro_it', 'Introduzione', 'Massimo 1000 caratteri. Se la lasci vuota, non compare.', true, 1000) ?>
    <details<?= (old($values, 'meta_title_it') !== '' || old($values, 'meta_description_it') !== '' || isset($errors['meta_title_it']) || isset($errors['meta_description_it'])) ? ' open' : '' ?>>
        <summary>Titolo e descrizione per Google</summary>
        <?= $field('meta_title_it', 'Titolo per Google', 'Consigliato fino a 60 caratteri (massimo 120). Se lo lasci vuoto, si usa il titolo della pagina.') ?>
        <?= $field('meta_description_it', 'Descrizione per Google', 'Consigliata fino a 155 caratteri (massimo 300). Se la lasci vuota, si usa l\'inizio dell\'introduzione, poi il testo di prima.', true, 300) ?>
    </details>

    <h2>English</h2>
    <?= $field('title_en', 'Title', 'Massimo 120 caratteri. Se lo lasci vuoto, la pagina inglese usa il titolo di prima.') ?>
    <?= $field('intro_en', 'Introduction', 'Massimo 1000 caratteri. Se la lasci vuota, sulla pagina inglese non compare (mai un testo italiano su una pagina inglese).', true, 1000) ?>
    <details<?= (old($values, 'meta_title_en') !== '' || old($values, 'meta_description_en') !== '' || isset($errors['meta_title_en']) || isset($errors['meta_description_en'])) ? ' open' : '' ?>>
        <summary>Title and description for Google</summary>
        <?= $field('meta_title_en', 'Title for Google', 'Consigliato fino a 60 caratteri (massimo 120). Se lo lasci vuoto, si usa il titolo della pagina.') ?>
        <?= $field('meta_description_en', 'Description for Google', 'Consigliata fino a 155 caratteri (massimo 300). Se la lasci vuota, si usa l\'inizio dell\'introduzione, poi il testo di prima.', true, 300) ?>
    </details>

<?php if ($isHome): ?>
    <h2>Foto principale</h2>
    <div class="field">
        <label for="f-hero_media_id">Foto principale della home</label>
        <select id="f-hero_media_id" name="hero_media_id" aria-describedby="hint-hero_media_id<?= isset($errors['hero_media_id']) ? ' err-hero_media_id' : '' ?>"<?= isset($errors['hero_media_id']) ? ' aria-invalid="true"' : '' ?>>
            <option value="">Nessuna (resta il segnaposto)</option>
<?php foreach ($media as $m): ?>
            <option value="<?= (int) $m['id'] ?>"<?= old($values, 'hero_media_id') === (string) (int) $m['id'] ? ' selected' : '' ?>>Foto n. <?= (int) $m['id'] ?> · <?= e((string) $m['alt_it']) ?></option>
<?php endforeach; ?>
        </select>
        <p class="hint" id="hint-hero_media_id">Compare in cima alla home e nell'anteprima sui social. Le foto si caricano dalla pagina <a href="<?= e(url('/admin/foto')) ?>">Foto</a>. Se non scegli nessuna foto, resta il segnaposto e l'anteprima social è senza immagine.</p>
        <?= field_error($errors, 'hero_media_id', 'err-hero_media_id') ?>
    </div>
<?php endif; ?>

<?php if ($isDraftPage): ?>
    <div class="field field-check">
        <input type="checkbox" id="f-is_draft" name="is_draft" value="1"<?= old($values, 'is_draft') === '1' ? ' checked' : '' ?>>
        <label for="f-is_draft">Bozza (sul sito compare l'avviso «Bozza: questo testo deve essere verificato…»)</label>
    </div>
    <p class="hint"><?= $key === 'cookies' ? 'La cookie policy deve descrivere ciò che il sito fa davvero. ' : '' ?>Togli la spunta solo quando il testo è stato verificato.</p>
<?php endif; ?>

    <button type="submit" class="button">Salva la pagina</button>
</form>

<?php if ($page['takes_sections']): ?>
<h2>Sezioni (<?= e((string) count($sections)) ?> di <?= (int) $sectionsMax ?>)</h2>
<p class="hint">Ogni sezione ha un titolo, un testo, una foto e un link, tutti facoltativi tranne il titolo. Una sezione nascosta non compare mai sul sito. In inglese compare solo la sezione scritta anche in inglese. Se non c'è nessuna sezione, il sito mostra il testo di prima.</p>
<?php if ($sections === []): ?>
<p>Nessuna sezione in questa pagina.</p>
<?php else: ?>
<ol class="section-list">
<?php foreach ($sections as $i => $s): ?>
<?php $sectionUrl = $pageUrl . '/sezioni/' . (int) $s['id']; $visible = (int) $s['is_visible'] === 1; $title = (string) $s['values']['title_it']; ?>
    <li class="<?= $visible ? '' : 'is-hidden' ?>">
        <h3><?= $title === '' ? '<em>senza titolo</em>' : e($title) ?> <span class="tag"><?= $visible ? 'visibile' : 'nascosta' ?></span><?php if ($s['missing_en'] !== []): ?> <span class="tag">manca EN</span><?php endif; ?></h3>
<?php if ($s['values']['body_it'] !== ''): ?>
        <p class="muted"><?= e(mb_strlen((string) $s['values']['body_it']) > 160 ? mb_substr((string) $s['values']['body_it'], 0, 160) . '…' : (string) $s['values']['body_it']) ?></p>
<?php endif; ?>
<?php if ($s['values']['link_url'] !== ''): ?>
        <p class="muted">Link: <?= e((string) $s['values']['link_text_it']) ?> → <?= e((string) $s['values']['link_url']) ?></p>
<?php endif; ?>
<?php if ($s['media'] !== null): ?>
        <div class="media-thumb"><?= ImageSet::pictureFromMedia($s['media'], 'it', false, 'media-photo', '8rem') ?></div>
<?php elseif ($s['media_id'] !== null): ?>
        <p class="muted">Foto n. <?= (int) $s['media_id'] ?> (i file non ci sono più: la sezione compare senza foto)</p>
<?php endif; ?>
        <div class="actions">
            <a href="<?= e(url($sectionUrl)) ?>">Modifica<span class="visually-hidden"> la sezione <?= e($title) ?></span></a>
<?php foreach (['su' => ['Su', $i > 0], 'giu' => ['Giù', $i < count($sections) - 1]] as $action => [$btn, $enabled]): ?>
            <form method="post" action="<?= e(url($sectionUrl . '/' . $action)) ?>" class="inline-form">
                <?= csrf_field() ?>
                <button type="submit" class="button button-secondary button-small"<?= $enabled ? '' : ' disabled' ?>><?= e($btn) ?><span class="visually-hidden"> la sezione <?= e($title) ?></span></button>
            </form>
<?php endforeach; ?>
            <form method="post" action="<?= e(url($sectionUrl . '/' . ($visible ? 'nascondi' : 'mostra'))) ?>" class="inline-form">
                <?= csrf_field() ?>
                <button type="submit" class="button button-secondary button-small"><?= $visible ? 'Nascondi' : 'Mostra' ?><span class="visually-hidden"> la sezione <?= e($title) ?></span></button>
            </form>
            <a href="<?= e(url($sectionUrl . '/elimina')) ?>">Elimina<span class="visually-hidden"> la sezione <?= e($title) ?></span></a>
        </div>
    </li>
<?php endforeach; ?>
</ol>
<?php endif; ?>
<?php if (count($sections) >= $sectionsMax): ?>
<p class="notice">Questa pagina ha già <?= (int) $sectionsMax ?> sezioni, il massimo: eliminane una per aggiungerne altre.</p>
<?php else: ?>
<p><a class="button button-secondary" href="<?= e(url($pageUrl . '/sezioni/nuova')) ?>">Aggiungi una sezione</a></p>
<?php endif; ?>
<?php else: ?>
<p class="hint">Questa pagina non ha sezioni: <?= $key === 'contact' ? 'i recapiti vengono da Impostazioni' : 'l\'elenco viene dagli appartamenti' ?>.</p>
<?php endif; ?>
