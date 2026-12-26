<?php
/**
 * Asks the admin for the password again before a sensitive action.
 *
 * @var string $target wp-admin address to return to after the confirmation
 * @var ?string $error
 * @var int $minutes how long a confirmation lasts
 */

use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;
?>
<p><?= e(sprintf(__('Questa azione è delicata: per continuare scrivi di nuovo la tua password. La conferma vale %d minuti.', 'lavolta'), $minutes)) ?></p>

<?php if ($error !== null) : ?>
<p class="alert alert-error" id="reauth-error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<form method="post" action="<?= esc_url(AdminUrl::confirmPassword($target)) ?>" class="form-narrow" autocomplete="off"<?= $error !== null ? ' aria-describedby="reauth-error"' : '' ?>>
    <?= nonce_field('reauth') ?>
    <input type="hidden" name="to" value="<?= e($target) ?>">
    <div class="field">
        <label for="password"><?= e(__('Password', 'lavolta')) ?></label>
        <input type="password" id="password" name="password" autocomplete="current-password" required>
    </div>
    <button type="submit" class="button"><?= e(__('Conferma e continua', 'lavolta')) ?></button>
    <a href="<?= admin_link() ?>"><?= e(__('Annulla', 'lavolta')) ?></a>
</form>
