<?php
/**
 * @var array<string, mixed> $row
 * @var list<string> $usedBy names of the apartments that have the amenity
 */
?>
<h1>Elimina il servizio «<?= e((string) $row['name_it']) ?>»</h1>
<?php if ($usedBy !== []): ?>
<p class="alert alert-error" role="alert">Questo servizio è assegnato a: <?= e(implode(', ', $usedBy)) ?>. Toglilo da quegli appartamenti prima di eliminarlo, oppure disattivalo: non comparirà più sul sito ma resta nell'elenco.</p>
<p><a class="button" href="<?= e(url('/admin/servizi')) ?>">Torna ai servizi</a></p>
<?php else: ?>
<p>Il servizio non è assegnato a nessun appartamento. Eliminandolo sparisce dall'elenco. <strong>Non si può annullare.</strong></p>
<form method="post" action="<?= e(url('/admin/servizi/' . (int) $row['id'] . '/elimina')) ?>">
    <?= csrf_field() ?>
    <button type="submit" class="button button-danger">Sì, elimina il servizio</button>
    <a class="button button-secondary" href="<?= e(url('/admin/servizi')) ?>">No, torna indietro</a>
</form>
<?php endif; ?>
