<?php
/**
 * @var list<array<string, mixed>> $rows
 * @var array{count: int, oldest_days: int, overdue: bool} $proposals
 * @var list<string> $problems pages missing or changed
 */

use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;
?>
<p><?= e(__('Le pagine e i loro indirizzi sono fissi: non si creano e non si rinominano. Ogni lingua è una pagina a sé. Se non scrivi nulla, il sito continua a mostrare i testi di prima. Le foto si caricano in Sito › Foto e si scelgono nella pagina: in una sezione con il blocco immagine, nella home anche come immagine in evidenza.', 'lavolta')) ?></p>

<?php if ($problems !== []) : ?>
<div class="alert alert-error" role="alert">
    <p><?= e(__('Alcune pagine del sito vanno riparate. La riparazione crea quelle mancanti e rimette indirizzo e stato a quelle cambiate, senza toccare i testi già scritti.', 'lavolta')) ?></p>
    <ul>
<?php foreach ($problems as $problem) : ?>
        <li><?= e($problem) ?></li>
<?php endforeach; ?>
    </ul>
</div>
<form method="post" action="<?= esc_url(AdminUrl::page('pagine')) ?>">
    <?= nonce_field('pages_repair') ?>
    <p><button type="submit" class="button"><?= e(__('Ripara le pagine', 'lavolta')) ?></button></p>
</form>
<?php endif; ?>

<?php if ($proposals['count'] > 0) : ?>
<p class="<?= e($proposals['overdue'] ? 'alert alert-error' : 'lv-notice') ?>"<?= $proposals['overdue'] ? ' role="alert"' : '' ?>>
    <?= e(sprintf($proposals['count'] === 1 ? __('%d sezione da verificare o da scrivere', 'lavolta') : __('%d sezioni da verificare o da scrivere', 'lavolta'), $proposals['count'])) ?>
    <?= e(__('(titolo con «[DA VERIFICARE]» o «[DA SCRIVERE]»). Restano nascoste e non si possono mostrare finché non togli la scritta dal titolo.', 'lavolta')) ?>
<?php if ($proposals['overdue']) : ?>
    <?= e(sprintf(__('La pagina più ferma non viene toccata da %d giorni: controlla le sue sezioni o eliminale. Nessuna sezione viene cancellata da sola.', 'lavolta'), $proposals['oldest_days'])) ?>
<?php endif; ?>
</p>
<?php endif; ?>

<div class="table-wrap">
<table>
    <caption class="visually-hidden"><?= e(__('Pagine del sito', 'lavolta')) ?></caption>
    <thead>
        <tr>
            <th scope="col"><?= e(__('Pagina', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Lingua', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Sezioni', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Stato', 'lavolta')) ?></th>
            <th scope="col"><span class="visually-hidden"><?= e(__('Azioni', 'lavolta')) ?></span></th>
        </tr>
    </thead>
    <tbody>
<?php foreach ($rows as $r) : ?>
<?php $label = $r['name'] . ($r['locale'] === 'it' ? '' : ' (' . __('inglese', 'lavolta') . ')'); ?>
        <tr>
            <th scope="row"><?= e((string) $r['name']) ?></th>
            <td><?= e($r['locale'] === 'it' ? __('italiano', 'lavolta') : __('inglese', 'lavolta')) ?></td>
            <td><?= e($r['takes_sections'] ? sprintf(__('%1$d visibili su %2$d', 'lavolta'), $r['shown'], $r['sections']) : '—') ?></td>
            <td>
<?php if ($r['draft']) : ?>
                <span class="tag"><?= e(__('bozza', 'lavolta')) ?></span>
<?php endif; ?>
<?php if ($r['unknown'] > 0) : ?>
                <span class="tag"><?= e(sprintf(__('sezioni non ammesse qui: %d (non compaiono)', 'lavolta'), $r['unknown'])) ?></span>
<?php endif; ?>
<?php if ($r['missing_english']) : ?>
                <span class="tag"><?= e(__('manca EN', 'lavolta')) ?></span>
<?php endif; ?>
<?php if ($r['proposals'] > 0) : ?>
                <span class="tag"><?= e(sprintf(__('da controllare: %d', 'lavolta'), $r['proposals'])) ?></span>
<?php endif; ?>
            </td>
            <td class="actions">
                <a href="<?= esc_url((string) $r['edit']) ?>"><?= e(__('Modifica', 'lavolta')) ?><span class="visually-hidden"> <?= e($label) ?></span></a>
                <a href="<?= esc_url((string) $r['view']) ?>"><?= e(__('Vedi', 'lavolta')) ?><span class="visually-hidden"> <?= e($label) ?></span></a>
            </td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
