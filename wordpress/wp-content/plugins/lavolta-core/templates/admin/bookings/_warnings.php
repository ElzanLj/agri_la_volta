<?php
/**
 * @var array<string, string> $warnings unusual but allowed (the box "save anyway")
 * @var string $form id of the form the box belongs to
 */

use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;
?>
<div class="lv-notice" role="alert" id="warnings">
    <p><strong><?= e(__('Attenzione, non è stato salvato nulla.', 'lavolta')) ?></strong></p>
    <ul>
<?php foreach ($warnings as $message) : ?>
        <li><?= e($message) ?></li>
<?php endforeach; ?>
    </ul>
    <div class="field field-check">
        <input type="checkbox" id="confirm_warnings" name="confirm_warnings" value="1" form="<?= e($form) ?>">
        <label for="confirm_warnings"><?= e(__('Ho capito, salva comunque', 'lavolta')) ?></label>
    </div>
</div>
