<?php
/**
 * The visible sections of a page, in order, each drawn by its kind (sections/<kind>.php). Everything is printed with
 * e(): the owner's text is plain text, never HTML.
 *
 * @var list<array<string, mixed>> $sections of ViewData::page()
 * @var bool|null $story true on the story page: plain sections are drawn large, with their photograph beside
 * @var bool|null $eagerFirst true when no other picture comes before these sections on the page
 */

use function LaVolta\Wp\Front\part;

defined('ABSPATH') || exit;

$eager = !empty($eagerFirst);
?>
<?php foreach ($sections as $i => $section): ?>
<?php part('sections/' . ($section['kind'] ?? 'section'), ['section' => $section, 'id' => 'sec-' . ($i + 1), 'story' => !empty($story), 'eager' => $eager]); ?>
<?php $eager = $eager && ($section['media'] ?? null) === null; ?>
<?php endforeach; ?>
