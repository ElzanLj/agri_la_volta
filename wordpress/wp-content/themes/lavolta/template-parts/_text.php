<?php
/**
 * The paragraphs and lists of a section or of a tile.
 *
 * @var list<array{type: string, lines: list<string>}> $blocks
 */

use function LaVolta\Wp\Front\e;

defined('ABSPATH') || exit;
?>
<?php foreach ($blocks as $block): ?>
<?php if ($block['type'] === 'ul'): ?>
    <ul>
<?php foreach ($block['lines'] as $line): ?>
        <li><?= e($line) ?></li>
<?php endforeach; ?>
    </ul>
<?php else: ?>
    <p><?php foreach ($block['lines'] as $n => $line): ?><?= $n > 0 ? '<br>' : '' ?><?= e($line) ?><?php endforeach; ?></p>
<?php endif; ?>
<?php endforeach; ?>
