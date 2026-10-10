<?php
/**
 * @var array<string, mixed> $row
 * @var list<string> $usages places where the photograph is used
 */

use App\Site\ImageSet;
?>
<h1>Elimina la foto n. <?= (int) $row['id'] ?></h1>
<div class="media-thumb"><?= ImageSet::pictureFromMedia($row, 'it', false, 'media-photo', '24rem') ?></div>
<p><?= e((string) $row['alt_it']) ?></p>

<?php if ($usages !== []): ?>
<p class="alert alert-error" role="alert">Questa foto è in uso (<?= e(implode(', ', $usages)) ?>): toglila da lì prima di eliminarla.</p>
<p><a class="button" href="<?= e(url('/admin/foto')) ?>">Torna alle foto</a></p>
<?php else: ?>
<p>Verranno eliminati la foto e tutte le sue versioni dal sito. <strong>Non si può annullare.</strong> Il file originale che hai sul telefono o sul computer non viene toccato.</p>
<form method="post" action="<?= e(url('/admin/foto/' . (int) $row['id'] . '/elimina')) ?>">
    <?= csrf_field() ?>
    <button type="submit" class="button button-danger">Sì, elimina la foto</button>
    <a class="button button-secondary" href="<?= e(url('/admin/foto')) ?>">No, torna indietro</a>
</form>
<?php endif; ?>
