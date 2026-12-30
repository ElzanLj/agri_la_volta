<?php
/**
 * @var list<array<string, mixed>> $apartments
 * @var array<string, mixed> $selected
 * @var list<array<string, mixed>> $rates
 * @var list<array<string, mixed>> $rules
 * @var list<array{start_date: string, end_date: string}> $gaps
 * @var array<int, string> $apartmentNames
 * @var list<array{0: array<string, mixed>, 1: array<string, mixed>}> $stacking pairs of active rules that add up
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;

$sid = (string) $selected['id'];
?>
<details class="a-guide" open>
    <summary><?= e(__('Come funziona il listino', 'lavolta')) ?></summary>
    <ol>
        <li><?= e(__('Scegli l\'appartamento qui sotto e premi «Mostra».', 'lavolta')) ?></li>
        <li><?= e(__('Crea una «tariffa» per ogni periodo dell\'anno (per esempio bassa stagione, luglio, Ferragosto): dice quanto costa una notte e quante notti minime servono. Le date senza tariffa compaiono più in basso: lì il sito non calcola il prezzo e la richiesta arriva con «prezzo da confermare».', 'lavolta')) ?></li>
        <li><?= e(__('Se serve, aggiungi le «regole aggiuntive»: quanto si paga in più per un adulto oltre quelli inclusi, per un bambino, per un animale o un supplemento fisso come la pulizia finale.', 'lavolta')) ?></li>
        <li><?= e(__('Prova il risultato con il «Simulatore prezzi» nel menu a sinistra: calcola un soggiorno di prova senza creare nulla.', 'lavolta')) ?></li>
    </ol>
    <p><?= e(__('Importi in euro, come li vede il cliente nel riepilogo. Nessun prezzo è preimpostato.', 'lavolta')) ?></p>
</details>

<form method="get" action="<?= esc_url(admin_url('admin.php')) ?>" class="filters form-inline">
    <input type="hidden" name="page" value="<?= e(AdminUrl::slug('listino')) ?>">
    <div class="field">
        <label for="f-appartamento"><?= e(__('Appartamento', 'lavolta')) ?></label>
        <select id="f-appartamento" name="appartamento">
<?php foreach ($apartments as $a) : ?>
            <option value="<?= e((string) $a['id']) ?>"<?= (string) $a['id'] === $sid ? ' selected' : '' ?>><?= e($a['name']) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="field"><button type="submit" class="button"><?= e(__('Mostra il listino', 'lavolta')) ?></button></div>
</form>

<h2><?= e(sprintf(__('Tariffe per periodo — %s', 'lavolta'), $selected['name'])) ?></h2>
<p><a class="button" href="<?= esc_url(AdminUrl::page('listino', ['view' => 'nuova-tariffa', 'appartamento' => $sid])) ?>"><?= e(__('Nuova tariffa', 'lavolta')) ?></a></p>
<div class="table-wrap">
<table>
    <caption class="visually-hidden"><?= e(sprintf(__('Tariffe di %s', 'lavolta'), $selected['name'])) ?></caption>
    <thead>
        <tr><th scope="col"><?= e(__('Periodo', 'lavolta')) ?></th><th scope="col"><?= e(__('Dal', 'lavolta')) ?></th><th scope="col"><?= e(__('Al (escluso)', 'lavolta')) ?></th><th scope="col"><?= e(__('A notte', 'lavolta')) ?></th><th scope="col"><?= e(__('Soggiorno minimo', 'lavolta')) ?></th><th scope="col"><?= e(__('Attiva', 'lavolta')) ?></th><th scope="col"><span class="visually-hidden"><?= e(__('Azioni', 'lavolta')) ?></span></th></tr>
    </thead>
    <tbody>
<?php foreach ($rates as $r) : ?>
        <tr>
            <td class="nowrap"><?= e($r['label']) ?></td>
            <td class="nowrap"><?= e(Labels::date($r['start_date'])) ?></td>
            <td class="nowrap"><?= e(Labels::date($r['end_date'])) ?></td>
            <td class="nowrap"><?= e(Labels::money((int) $r['nightly_rate_cents'])) ?></td>
            <td><?= e($r['min_nights'] === null ? '—' : sprintf(__('%d notti', 'lavolta'), $r['min_nights'])) ?></td>
            <td><?= e((int) $r['is_active'] === 1 ? __('sì', 'lavolta') : __('no', 'lavolta')) ?></td>
            <td class="lv-row-actions">
                <a href="<?= esc_url(AdminUrl::page('listino', ['view' => 'tariffa', 'id' => (int) $r['id']])) ?>"><?= e(__('Modifica', 'lavolta')) ?></a>
                <form method="post" action="<?= esc_url(AdminUrl::page('listino', ['appartamento' => $sid, 'id' => (int) $r['id']])) ?>">
                    <?= nonce_field('rate_delete', (int) $r['id']) ?>
                    <input type="hidden" name="lavolta_form" value="rate_delete">
                    <button type="submit" class="button button-secondary"><?= e(__('Elimina la tariffa', 'lavolta')) ?><span class="visually-hidden"> <?= e($r['label']) ?></span></button>
                </form>
            </td>
        </tr>
<?php endforeach; ?>
<?php if ($rates === []) : ?>
        <tr><td colspan="7"><?= e(__('Nessuna tariffa: le richieste per questo appartamento restano «prezzo da confermare».', 'lavolta')) ?></td></tr>
<?php endif; ?>
    </tbody>
</table>
</div>

<?php if ($rates !== []) : ?>
<h3><?= e(__('Copia periodi', 'lavolta')) ?></h3>
<form method="post" action="<?= esc_url(AdminUrl::page('listino', ['appartamento' => $sid])) ?>" class="form-wide">
    <?= nonce_field('rates_copy', (int) $sid) ?>
    <input type="hidden" name="lavolta_form" value="rates_copy">
    <fieldset>
        <legend><?= e(__('Periodi da copiare', 'lavolta')) ?></legend>
<?php foreach ($rates as $r) : ?>
        <div class="field field-check">
            <input type="checkbox" id="copy-rate-<?= e((string) $r['id']) ?>" name="rates[]" value="<?= e((string) $r['id']) ?>">
            <label for="copy-rate-<?= e((string) $r['id']) ?>"><?= e(sprintf(__('%1$s (%2$s → %3$s, %4$s a notte)', 'lavolta'), $r['label'], Labels::date($r['start_date']), Labels::date($r['end_date']), Labels::money((int) $r['nightly_rate_cents']))) ?></label>
        </div>
<?php endforeach; ?>
    </fieldset>
    <fieldset>
        <legend><?= e(__('Su quali altri appartamenti', 'lavolta')) ?></legend>
<?php foreach ($apartments as $a) : ?>
<?php if ((string) $a['id'] !== $sid) : ?>
        <div class="field field-check">
            <input type="checkbox" id="copy-to-<?= e((string) $a['id']) ?>" name="to[]" value="<?= e((string) $a['id']) ?>">
            <label for="copy-to-<?= e((string) $a['id']) ?>"><?= e($a['name']) ?></label>
        </div>
<?php endif; ?>
<?php endforeach; ?>
    </fieldset>
    <p class="hint"><?= e(__('Nessun periodo viene copiato sopra uno già attivo: dove c\'è già una tariffa, la copia viene saltata e te lo dico. Le copie si possono poi modificare una per una.', 'lavolta')) ?></p>
    <p class="actions">
        <button type="submit" name="mode" value="apartments" class="button button-secondary"><?= e(__('Copia sugli appartamenti scelti', 'lavolta')) ?></button>
        <button type="submit" name="mode" value="next_year" class="button button-secondary"><?= e(__('Copia all\'anno successivo (stesso appartamento)', 'lavolta')) ?></button>
    </p>
</form>
<?php endif; ?>

<h3><?= e(__('Date senza tariffa (prossimi 12 mesi)', 'lavolta')) ?></h3>
<?php if ($gaps === []) : ?>
<p><?= e(__('Tutte le notti sono coperte da una tariffa attiva.', 'lavolta')) ?></p>
<?php else : ?>
<ul>
<?php foreach ($gaps as $g) : ?>
    <li><?= e(sprintf(__('dal %1$s al %2$s (escluso)', 'lavolta'), Labels::date($g['start_date']), Labels::date($g['end_date']))) ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>

<h2><?= e(__('Regole aggiuntive', 'lavolta')) ?></h2>
<p><?= e(sprintf(__('Valgono per %s e quelle impostate per «tutti gli appartamenti».', 'lavolta'), $selected['name'])) ?></p>
<p><a class="button" href="<?= esc_url(AdminUrl::page('listino', ['view' => 'nuova-regola', 'appartamento' => $sid])) ?>"><?= e(__('Nuova regola', 'lavolta')) ?></a></p>
<div class="table-wrap">
<table>
    <caption class="visually-hidden"><?= e(__('Regole di prezzo', 'lavolta')) ?></caption>
    <thead>
        <tr><th scope="col"><?= e(__('Voce', 'lavolta')) ?></th><th scope="col"><?= e(__('Per', 'lavolta')) ?></th><th scope="col"><?= e(__('Importo', 'lavolta')) ?></th><th scope="col"><?= e(__('Gratuiti', 'lavolta')) ?></th><th scope="col"><?= e(__('Validità', 'lavolta')) ?></th><th scope="col"><?= e(__('Appartamento', 'lavolta')) ?></th><th scope="col"><?= e(__('Attiva', 'lavolta')) ?></th><th scope="col"><span class="visually-hidden"><?= e(__('Azioni', 'lavolta')) ?></span></th></tr>
    </thead>
    <tbody>
<?php foreach ($rules as $r) : ?>
        <tr>
            <td><?= e($r['label_it']) ?></td>
            <td><?= e((Labels::APPLIES_TO[$r['applies_to']] ?? $r['applies_to']) . ' · ' . (Labels::BASES[$r['charge_basis']] ?? $r['charge_basis'])) ?></td>
            <td><?= e(Labels::money((int) $r['amount_cents'])) ?></td>
            <td><?= e((string) $r['free_units']) ?></td>
            <td><?= e($r['valid_from'] === null && $r['valid_to'] === null ? __('sempre', 'lavolta') : Labels::date($r['valid_from']) . ' → ' . Labels::date($r['valid_to'])) ?></td>
            <td><?= e($r['apartment_id'] === null ? __('tutti', 'lavolta') : ($apartmentNames[(int) $r['apartment_id']] ?? '?')) ?></td>
            <td><?= e((int) $r['is_active'] === 1 ? __('sì', 'lavolta') : __('no', 'lavolta')) ?></td>
            <td class="lv-row-actions">
                <a href="<?= esc_url(AdminUrl::page('listino', ['view' => 'regola', 'id' => (int) $r['id']])) ?>"><?= e(__('Modifica', 'lavolta')) ?></a>
                <form method="post" action="<?= esc_url(AdminUrl::page('listino', ['appartamento' => $sid, 'id' => (int) $r['id']])) ?>">
                    <?= nonce_field('rule_delete', (int) $r['id']) ?>
                    <input type="hidden" name="lavolta_form" value="rule_delete">
                    <button type="submit" class="button button-secondary"><?= e(__('Elimina la regola', 'lavolta')) ?><span class="visually-hidden"> <?= e((string) $r['label_it']) ?></span></button>
                </form>
            </td>
        </tr>
<?php endforeach; ?>
<?php if ($rules === []) : ?>
        <tr><td colspan="8"><?= e(__('Nessuna regola.', 'lavolta')) ?></td></tr>
<?php endif; ?>
    </tbody>
</table>
</div>

<?php if ($stacking !== []) : ?>
<h3><?= e(__('Regole che si sommano', 'lavolta')) ?></h3>
<p class="lv-notice"><?= wp_kses(__('Queste regole hanno la stessa voce e lo stesso modo di pagamento e valgono insieme per le stesse date: il cliente paga <strong>entrambe</strong>. Può essere voluto (per esempio un supplemento generale e uno per un solo appartamento); se non lo è, correggi o disattiva una delle due.', 'lavolta'), ['strong' => []]) ?></p>
<ul>
<?php foreach ($stacking as [$a, $b]) : ?>
    <li><?= e(sprintf(
        __('«%1$s» (%2$s, %3$s) + «%4$s» (%5$s, %6$s)', 'lavolta'),
        $a['label_it'],
        $a['apartment_id'] === null ? __('tutti gli appartamenti', 'lavolta') : ($apartmentNames[(int) $a['apartment_id']] ?? '?'),
        Labels::money((int) $a['amount_cents']),
        $b['label_it'],
        $b['apartment_id'] === null ? __('tutti gli appartamenti', 'lavolta') : ($apartmentNames[(int) $b['apartment_id']] ?? '?'),
        Labels::money((int) $b['amount_cents']),
    )) ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
