<?php
/**
 * @var array<string, string> $errors messages by field
 * @var string $username
 * @var ?string $previousLogin UTC
 * @var ?string $thisLogin UTC
 * @var int $failedRecent failed password checks in the last 24 hours
 * @var int $minLength
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\invalid_attrs;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;
?>
<h2><?= e(__('Accessi', 'lavolta')) ?></h2>
<dl class="details">
    <dt><?= e(__('Nome utente', 'lavolta')) ?></dt>
    <dd><?= e($username) ?></dd>
    <dt><?= e(__('Ultimo accesso riuscito prima di questo', 'lavolta')) ?></dt>
    <dd><?= e($previousLogin === null ? __('nessuno (è il primo accesso registrato)', 'lavolta') : Labels::dateTime($previousLogin)) ?></dd>
    <dt><?= e(__('Questo accesso', 'lavolta')) ?></dt>
    <dd><?= e(Labels::dateTime($thisLogin)) ?></dd>
    <dt><?= e(__('Tentativi di accesso falliti nelle ultime 24 ore', 'lavolta')) ?></dt>
    <dd><?= e((string) $failedRecent) ?></dd>
</dl>
<p class="hint"><?= e(__('Se l\'ultimo accesso non è tuo, o i tentativi falliti sono molti, cambia la password e premi «Esci da tutti i dispositivi».', 'lavolta')) ?></p>
<p><?= e(__('Il tuo nome e l\'email con cui recuperi la password si cambiano dal', 'lavolta')) ?> <a href="<?= esc_url(admin_url('profile.php')) ?>"><?= e(__('Profilo', 'lavolta')) ?></a><?= e(__(' (anche dal tuo nome in alto a destra). La password invece si cambia qui sotto.', 'lavolta')) ?></p>

<h2><?= e(__('Cambia la password', 'lavolta')) ?></h2>
<form method="post" action="<?= esc_url(AdminUrl::page('accesso')) ?>" class="form-narrow" autocomplete="off">
    <?= nonce_field('change_password') ?>
    <input type="hidden" name="lavolta_form" value="password">
    <div class="field">
        <label for="current_password"><?= e(__('Password attuale', 'lavolta')) ?></label>
        <input type="password" id="current_password" name="current_password" autocomplete="current-password" required<?= invalid_attrs($errors, 'current_password', 'err-current_password') ?>>
        <?= field_error($errors, 'current_password', 'err-current_password') ?>
    </div>
    <div class="field">
        <label for="new_password"><?= e(__('Nuova password', 'lavolta')) ?></label>
        <input type="password" id="new_password" name="new_password" autocomplete="new-password" minlength="<?= (int) $minLength ?>" required aria-describedby="new_password-hint<?= isset($errors['new_password']) ? ' err-new_password' : '' ?>"<?= isset($errors['new_password']) ? ' aria-invalid="true"' : '' ?>>
        <p class="hint" id="new_password-hint"><?= e(sprintf(__('Almeno %d caratteri. Non può essere una password comune (per esempio «Agriturismo2026!») né contenere il nome utente o il nome dell\'agriturismo. Una frase lunga va benissimo.', 'lavolta'), $minLength)) ?></p>
        <?= field_error($errors, 'new_password', 'err-new_password') ?>
    </div>
    <div class="field">
        <label for="new_password_confirm"><?= e(__('Ripeti la nuova password', 'lavolta')) ?></label>
        <input type="password" id="new_password_confirm" name="new_password_confirm" autocomplete="new-password" minlength="<?= (int) $minLength ?>" required<?= invalid_attrs($errors, 'new_password_confirm', 'err-new_password_confirm') ?>>
        <?= field_error($errors, 'new_password_confirm', 'err-new_password_confirm') ?>
    </div>
    <button type="submit" class="button"><?= e(__('Cambia la password', 'lavolta')) ?></button>
    <p class="hint"><?= e(__('Dopo il cambio, gli altri dispositivi collegati vengono disconnessi. Questa pagina resta aperta.', 'lavolta')) ?></p>
</form>

<h2><?= e(__('Esci da tutti i dispositivi', 'lavolta')) ?></h2>
<p><?= e(__('Se hai perso il telefono o hai mostrato la password a qualcuno: chiude tutte le altre sessioni senza cambiare la password. Ti viene chiesta la password attuale.', 'lavolta')) ?></p>
<form method="post" action="<?= esc_url(AdminUrl::page('accesso')) ?>" class="form-narrow" autocomplete="off">
    <?= nonce_field('close_sessions') ?>
    <input type="hidden" name="lavolta_form" value="close">
    <div class="field">
        <label for="close_current_password"><?= e(__('Password attuale', 'lavolta')) ?></label>
        <input type="password" id="close_current_password" name="close_current_password" autocomplete="current-password" required<?= invalid_attrs($errors, 'close_current_password', 'err-close_current_password') ?>>
        <?= field_error($errors, 'close_current_password', 'err-close_current_password') ?>
    </div>
    <button type="submit" class="button button-secondary"><?= e(__('Esci da tutti gli altri dispositivi', 'lavolta')) ?></button>
</form>

<h2><?= e(__('Password dimenticata?', 'lavolta')) ?></h2>
<p><?= e(__('Nella pagina di accesso usa «Password dimenticata?»: arriva per email un collegamento, valido un\'ora, per sceglierne una nuova.', 'lavolta')) ?></p>
