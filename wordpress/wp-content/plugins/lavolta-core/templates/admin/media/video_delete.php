<?php
/**
 * @var array<string, mixed> $video
 * @var list<string> $usages
 */

use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;
?>
<p><?= e((string) $video['label_it']) ?></p>
<?php if ($usages !== []) : ?>
<p class="alert alert-error" role="alert"><?= e(sprintf(__('Questo video è in uso (%s): toglilo da lì prima di eliminarlo.', 'lavolta'), implode(', ', $usages))) ?></p>
<p><a class="button button-secondary" href="<?= esc_url(AdminUrl::page('foto')) ?>"><?= e(__('Torna indietro', 'lavolta')) ?></a></p>
<?php else : ?>
<p><?= e(__('Il video viene cancellato dal sito e non si può recuperare.', 'lavolta')) ?></p>
<form method="post" action="<?= esc_url(AdminUrl::page('foto', ['video' => (int) $video['id']])) ?>">
    <?= nonce_field('video_delete', (int) $video['id']) ?>
    <input type="hidden" name="lavolta_form" value="video_delete">
    <button type="submit" class="button"><?= e(__('Elimina il video', 'lavolta')) ?></button>
    <a class="button button-secondary" href="<?= esc_url(AdminUrl::page('foto')) ?>"><?= e(__('Annulla', 'lavolta')) ?></a>
</form>
<?php endif; ?>
