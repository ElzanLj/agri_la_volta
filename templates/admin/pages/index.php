<?php
/**
 * @var list<array<string, mixed>> $pages
 */
$labels = ['home' => 'Home', 'farm' => 'L\'agriturismo', 'apartments' => 'Appartamenti', 'around' => 'Dintorni', 'contact' => 'Contatti', 'privacy' => 'Privacy', 'cookies' => 'Cookie'];
$kinds = [
    'home' => 'titolo, introduzione, foto principale e sezioni',
    'farm' => 'titolo, introduzione e sezioni',
    'apartments' => 'solo titolo e introduzione (l\'elenco viene dagli appartamenti)',
    'around' => 'titolo, introduzione e sezioni',
    'contact' => 'solo titolo e introduzione (i recapiti vengono da Impostazioni)',
    'privacy' => 'titolo, introduzione e sezioni',
    'cookies' => 'titolo, introduzione e sezioni',
];
?>
<h1>Pagine</h1>
<p>Qui scrivi i testi delle pagine del sito. Le pagine e i loro indirizzi sono fissi: non si creano e non si rinominano. <strong>Se non scrivi nulla, il sito continua a mostrare i testi di prima.</strong></p>

<div class="table-wrap">
<table>
    <caption class="visually-hidden">Pagine del sito</caption>
    <thead>
        <tr>
            <th scope="col">Pagina</th>
            <th scope="col">Cosa puoi modificare</th>
            <th scope="col">Titolo scritto</th>
            <th scope="col">Sezioni</th>
            <th scope="col">Stato</th>
            <th scope="col"><span class="visually-hidden">Azioni</span></th>
        </tr>
    </thead>
    <tbody>
<?php foreach ($pages as $p): ?>
<?php $key = (string) $p['page_key']; ?>
        <tr>
            <th scope="row"><?= e($labels[$key] ?? $key) ?></th>
            <td><?= e($kinds[$key] ?? '') ?></td>
            <td><?= ($p['title_it'] ?? '') === '' ? '<span class="muted">testo di prima</span>' : e((string) $p['title_it']) ?></td>
            <td><?= in_array($key, ['apartments', 'contact'], true) ? '—' : e((int) $p['visible_sections'] . ' visibili su ' . (int) $p['sections']) ?></td>
            <td><?= (int) $p['is_draft'] === 1 ? '<span class="tag">bozza</span>' : '' ?></td>
            <td class="actions"><a href="<?= e(url('/admin/pagine/' . $key)) ?>">Modifica<span class="visually-hidden"> la pagina <?= e($labels[$key] ?? $key) ?></span></a></td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
