<?php
/** Author of a photograph that asks to be named, with the link to its source. @var array<string, mixed> $media */

use function LaVolta\Wp\Front\e;

defined('ABSPATH') || exit;

$credit = trim((string) ($media['credit'] ?? ''));
$url = (string) ($media['credit_url'] ?? '');
?>
<?php if ($credit !== '' && $url !== ''): ?>
<a class="credit" href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer"><?= e($credit) ?></a>
<?php elseif ($credit !== ''): ?>
<span class="credit"><?= e($credit) ?></span>
<?php endif; ?>
