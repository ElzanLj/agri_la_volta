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

use App\Http\Admin\Labels;

$sid = (string) $selected['id'];
?>
<h1>Listino prezzi</h1>
<p>Prezzo base per appartamento e per notte, più voci aggiuntive (adulti, bambini, animali, supplementi). Importi in euro. Nessun prezzo è preimpostato.</p>

<form method="get" action="<?= e(url('/admin/listino')) ?>" class="filters">
    <div class="field">
        <label for="f-appartamento">Appartamento</label>
        <select id="f-appartamento" name="appartamento">
<?php foreach ($apartments as $a): ?>
            <option value="<?= e((string) $a['id']) ?>"<?= (string) $a['id'] === $sid ? ' selected' : '' ?>><?= e($a['name']) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="field"><button type="submit" class="button">Mostra</button></div>
</form>

<h2>Tariffe per periodo — <?= e($selected['name']) ?></h2>
<p><a class="button" href="<?= e(url('/admin/listino/tariffe/nuova?appartamento=' . $sid)) ?>">Nuova tariffa</a></p>
<div class="table-wrap">
<table>
    <caption class="visually-hidden">Tariffe di <?= e($selected['name']) ?></caption>
    <thead>
        <tr><th scope="col">Periodo</th><th scope="col">Dal</th><th scope="col">Al (escluso)</th><th scope="col">A notte</th><th scope="col">Soggiorno minimo</th><th scope="col">Attiva</th><th scope="col"><span class="visually-hidden">Azioni</span></th></tr>
    </thead>
    <tbody>
<?php foreach ($rates as $r): ?>
        <tr>
            <td><?= e($r['label']) ?></td>
            <td><?= e(Labels::date($r['start_date'])) ?></td>
            <td><?= e(Labels::date($r['end_date'])) ?></td>
            <td><?= e(Labels::money((int) $r['nightly_rate_cents'])) ?></td>
            <td><?= e($r['min_nights'] === null ? '—' : (string) $r['min_nights'] . ' notti') ?></td>
            <td><?= (int) $r['is_active'] === 1 ? 'sì' : 'no' ?></td>
            <td class="row-actions">
                <a href="<?= e(url('/admin/listino/tariffe/' . $r['id'])) ?>">Modifica</a>
                <form method="post" action="<?= e(url('/admin/listino/tariffe/' . $r['id'] . '/elimina')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="button button-secondary">Elimina</button>
                </form>
            </td>
        </tr>
<?php endforeach; ?>
<?php if ($rates === []): ?>
        <tr><td colspan="7">Nessuna tariffa: le richieste per questo appartamento restano «prezzo da confermare».</td></tr>
<?php endif; ?>
    </tbody>
</table>
</div>

<?php if ($rates !== []): ?>
<h3>Copia periodi</h3>
<form method="post" action="<?= e(url('/admin/listino/copia')) ?>" class="form-wide">
    <?= csrf_field() ?>
    <input type="hidden" name="from" value="<?= e($sid) ?>">
    <fieldset>
        <legend>Periodi da copiare</legend>
<?php foreach ($rates as $r): ?>
        <div class="field field-check">
            <input type="checkbox" id="copy-rate-<?= e((string) $r['id']) ?>" name="rates[]" value="<?= e((string) $r['id']) ?>">
            <label for="copy-rate-<?= e((string) $r['id']) ?>"><?= e($r['label']) ?> (<?= e(Labels::date($r['start_date'])) ?> → <?= e(Labels::date($r['end_date'])) ?>, <?= e(Labels::money((int) $r['nightly_rate_cents'])) ?> a notte)</label>
        </div>
<?php endforeach; ?>
    </fieldset>
    <fieldset>
        <legend>Su quali altri appartamenti</legend>
<?php foreach ($apartments as $a): ?>
<?php if ((string) $a['id'] !== $sid): ?>
        <div class="field field-check">
            <input type="checkbox" id="copy-to-<?= e((string) $a['id']) ?>" name="to[]" value="<?= e((string) $a['id']) ?>">
            <label for="copy-to-<?= e((string) $a['id']) ?>"><?= e($a['name']) ?></label>
        </div>
<?php endif; ?>
<?php endforeach; ?>
    </fieldset>
    <p class="hint">Nessun periodo viene copiato sopra uno già attivo: dove c'è già una tariffa, la copia viene saltata e te lo dico. Le copie si possono poi modificare una per una.</p>
    <p class="actions">
        <button type="submit" name="mode" value="apartments" class="button button-secondary">Copia sugli appartamenti scelti</button>
        <button type="submit" name="mode" value="next_year" class="button button-secondary">Copia all'anno successivo (stesso appartamento)</button>
    </p>
</form>
<?php endif; ?>

<h3>Date senza tariffa (prossimi 12 mesi)</h3>
<?php if ($gaps === []): ?>
<p>Tutte le notti sono coperte da una tariffa attiva.</p>
<?php else: ?>
<ul>
<?php foreach ($gaps as $g): ?>
    <li>dal <?= e(Labels::date($g['start_date'])) ?> al <?= e(Labels::date($g['end_date'])) ?> (escluso)</li>
<?php endforeach; ?>
</ul>
<?php endif; ?>

<h2>Regole aggiuntive</h2>
<p>Valgono per <?= e($selected['name']) ?> e quelle impostate per «tutti gli appartamenti».</p>
<p><a class="button" href="<?= e(url('/admin/listino/regole/nuova?appartamento=' . $sid)) ?>">Nuova regola</a></p>
<div class="table-wrap">
<table>
    <caption class="visually-hidden">Regole di prezzo</caption>
    <thead>
        <tr><th scope="col">Voce</th><th scope="col">Per</th><th scope="col">Importo</th><th scope="col">Gratuiti</th><th scope="col">Validità</th><th scope="col">Appartamento</th><th scope="col">Attiva</th><th scope="col"><span class="visually-hidden">Azioni</span></th></tr>
    </thead>
    <tbody>
<?php foreach ($rules as $r): ?>
        <tr>
            <td><?= e($r['label_it']) ?></td>
            <td><?= e(Labels::APPLIES_TO[$r['applies_to']] ?? $r['applies_to']) ?> · <?= e(Labels::BASES[$r['charge_basis']] ?? $r['charge_basis']) ?></td>
            <td><?= e(Labels::money((int) $r['amount_cents'])) ?></td>
            <td><?= e((string) $r['free_units']) ?></td>
            <td><?= e($r['valid_from'] === null && $r['valid_to'] === null ? 'sempre' : Labels::date($r['valid_from']) . ' → ' . Labels::date($r['valid_to'])) ?></td>
            <td><?= e($r['apartment_id'] === null ? 'tutti' : ($apartmentNames[(int) $r['apartment_id']] ?? '?')) ?></td>
            <td><?= (int) $r['is_active'] === 1 ? 'sì' : 'no' ?></td>
            <td class="row-actions">
                <a href="<?= e(url('/admin/listino/regole/' . $r['id'])) ?>">Modifica</a>
                <form method="post" action="<?= e(url('/admin/listino/regole/' . $r['id'] . '/elimina')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="button button-secondary">Elimina</button>
                </form>
            </td>
        </tr>
<?php endforeach; ?>
<?php if ($rules === []): ?>
        <tr><td colspan="8">Nessuna regola.</td></tr>
<?php endif; ?>
    </tbody>
</table>
</div>

<?php if ($stacking !== []): ?>
<h3>Regole che si sommano</h3>
<p class="notice">Queste regole hanno la stessa voce e lo stesso modo di pagamento e valgono insieme per le stesse date: il cliente paga <strong>entrambe</strong>. Può essere voluto (per esempio un supplemento generale e uno per un solo appartamento); se non lo è, correggi o disattiva una delle due.</p>
<ul>
<?php foreach ($stacking as [$a, $b]): ?>
    <li>«<?= e($a['label_it']) ?>» (<?= e($a['apartment_id'] === null ? 'tutti gli appartamenti' : ($apartmentNames[(int) $a['apartment_id']] ?? '?')) ?>, <?= e(Labels::money((int) $a['amount_cents'])) ?>) + «<?= e($b['label_it']) ?>» (<?= e($b['apartment_id'] === null ? 'tutti gli appartamenti' : ($apartmentNames[(int) $b['apartment_id']] ?? '?')) ?>, <?= e(Labels::money((int) $b['amount_cents'])) ?>)</li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
