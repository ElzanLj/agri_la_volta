<?php
/**
 * @var array<string, mixed> $page
 * @var array<string, mixed> $section
 */
$key = (string) $page['page_key'];
$url = '/admin/pagine/' . $key;
$title = (string) $section['values']['title_it'];
?>
<h1>Elimina la sezione «<?= e($title === '' ? 'senza titolo' : $title) ?>»</h1>
<p>Eliminando la sezione spariscono il suo titolo, i suoi testi in italiano e in inglese e il link. La foto resta nella libreria. <strong>Non si può annullare.</strong> Se vuoi solo toglierla dal sito per un po', usa «Nascondi».</p>
<form method="post" action="<?= e(url($url . '/sezioni/' . (int) $section['id'] . '/elimina')) ?>">
    <?= csrf_field() ?>
    <button type="submit" class="button button-danger">Sì, elimina la sezione</button>
    <a class="button button-secondary" href="<?= e(url($url)) ?>">No, torna indietro</a>
</form>
