<?php
/**
 * Summary of the errors at the top of a form, each linked to its field.
 *
 * @var array<string, string> $errors messages by field
 */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

// Errors that do not belong to one field have no link.
$anchors = ['guests' => 'f-adults', 'apartment_id' => null, 'form' => null, 'locale' => null];
if ($errors === []) {
    return;
}
?>
<div class="alert-error" role="alert" id="form-errors">
    <p><strong><?= e(t('flow.errors_intro')) ?></strong></p>
    <ul>
<?php foreach ($errors as $field => $message): ?>
<?php $anchor = array_key_exists($field, $anchors) ? $anchors[$field] : 'f-' . $field; ?>
        <li><?php if ($anchor !== null): ?><a href="#<?= e($anchor) ?>"><?= e($message) ?></a><?php else: ?><?= e($message) ?><?php endif; ?></li>
<?php endforeach; ?>
    </ul>
</div>
