<?php
/**
 * The visible text sections of a page (Admin > Pagine), in order. Everything is printed with e(): the owner's text is plain
 * text (blank line = new paragraph, lines starting with "- " = bulleted list), never HTML.
 *
 * @var list<array<string, mixed>> $sections each: title, blocks, media (a media row or null), link_text, link_url
 * @var bool|null $eagerFirst true when no other picture comes before these sections on the page
 */
use App\Http\View;

$eagerFirst = $eagerFirst ?? false;
$firstPhoto = true;
?>
<?php foreach ($sections as $i => $section): ?>
<section class="page-section" aria-labelledby="sec-<?= e((string) ($i + 1)) ?>">
    <h2 id="sec-<?= e((string) ($i + 1)) ?>"><?= e((string) $section['title']) ?></h2>
<?php if ($section['media'] !== null): ?>
    <?= View::capture('public/_photo', ['label' => (string) $section['title'], 'media' => $section['media'], 'class' => 'photo-section', 'eager' => $eagerFirst && $firstPhoto, 'sizes' => '(min-width: 50rem) 50rem, 100vw']) ?>
<?php $firstPhoto = false; ?>
<?php endif; ?>
<?php foreach ($section['blocks'] as $block): ?>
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
<?php if ($section['link_url'] !== ''): ?>
    <p><a href="<?= e((string) $section['link_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e((string) $section['link_text']) ?></a></p>
<?php endif; ?>
</section>
<?php endforeach; ?>
