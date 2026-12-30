<?php
/**
 * @var int $userId
 * @var bool $fullMenu
 * @var list<array{title: string, url: string, text: string}> $screens
 * @var bool $italianInstalled the language pack it_IT of WordPress is on the server
 * @var bool $panelItalian the panel of this user is in Italian
 * @var string $profileUrl
 */

use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;
?>
<p class="a-why"><?= e(__('Qui trovi le parti di WordPress che non servono tutti i giorni e che per questo non sono nel menu a sinistra. Funzionano come sempre: sono solo tolte di mezzo.', 'lavolta')) ?></p>

<h2><?= e(__('Le schermate di WordPress', 'lavolta')) ?></h2>
<p class="hint"><?= e(__('Di solito non serve aprirle: lo fa il tecnico che segue il sito.', 'lavolta')) ?></p>
<div class="a-grid">
<?php foreach ($screens as $screen) : ?>
    <section class="a-card">
        <h3><a href="<?= esc_url($screen['url']) ?>"><?= e($screen['title']) ?></a></h3>
        <p><?= e($screen['text']) ?></p>
        <p class="hint"><?= e(__('Di solito non serve: lo fa il tecnico.', 'lavolta')) ?></p>
    </section>
<?php endforeach; ?>
</div>

<h2><?= e(__('Il menu a sinistra', 'lavolta')) ?></h2>
<?php if ($fullMenu) : ?>
<p><?= e(__('Adesso a sinistra vedi il menu completo di WordPress, con Bacheca, Pagine, Media, Strumenti e le altre voci.', 'lavolta')) ?></p>
<?php else : ?>
<p><?= e(__('Adesso a sinistra vedi il menu semplice: Gestione, Listino, Sito e Sistema. Le schermate di WordPress elencate sopra restano raggiungibili da qui.', 'lavolta')) ?></p>
<?php endif; ?>
<form method="post" action="<?= esc_url(AdminUrl::page('wordpress')) ?>">
    <?= nonce_field('wp_full', $userId) ?>
    <input type="hidden" name="wp_full" value="<?= $fullMenu ? '0' : '1' ?>">
    <button type="submit" class="button<?= $fullMenu ? '' : ' button-secondary' ?>"><?= e($fullMenu ? __('Torna al menu semplice', 'lavolta') : __('Mostra il menu completo di WordPress', 'lavolta')) ?></button>
    <p class="hint"><?= e(__('Vale solo per il tuo accesso e si può cambiare quando vuoi: non cambia nulla nel sito.', 'lavolta')) ?></p>
</form>

<h2><?= e(__('La lingua del pannello', 'lavolta')) ?></h2>
<?php if ($panelItalian) : ?>
<p><?= e(__('Il pannello è in italiano, anche nelle schermate di WordPress (editor, Profilo, Media). Il sito pubblico non dipende da questa scelta.', 'lavolta')) ?></p>
<?php elseif ($italianInstalled) : ?>
<p><?= e(__('La traduzione italiana di WordPress è già installata, ma il tuo pannello è in un\'altra lingua.', 'lavolta')) ?></p>
<p><?= e(__('Per averlo in italiano:', 'lavolta')) ?> <a href="<?= esc_url($profileUrl) ?>"><?= e(__('apri il Profilo', 'lavolta')) ?></a><?= e(__(', scegli «Italiano» alla voce «Lingua» (in inglese «Language») e salva in fondo alla pagina.', 'lavolta')) ?></p>
<?php else : ?>
<p><?= e(__('Le schermate di WordPress (editor, Profilo, Media) sono in inglese perché la traduzione italiana di WordPress non è installata. Le pagine dell\'agriturismo sono comunque in italiano.', 'lavolta')) ?></p>
<p class="hint"><?= e(__('Per il tecnico: «wp language core install it_IT», poi «wp user update ID --locale=it_IT» per il solo utente del titolare (i passi sono nella guida di installazione).', 'lavolta')) ?></p>
<?php endif; ?>
