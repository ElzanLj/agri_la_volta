<?php
/**
 * Step 2: the apartments free on these dates, with their price or why they cannot be chosen.
 *
 * @var string $stayLine
 * @var array<string, string> $query the search: dates and people
 * @var string $changeUrl
 * @var list<array{slug: string, name: string, problem: ?string, total: ?string, note: string, whatsapp: ?string, photos: list<array<string, mixed>>}> $options
 * @var list<array{url: string, dates: string, shift: string}> $alternatives nearby dates that work
 * @var ?string $bigGroupText set when no apartment holds this many people
 * @var ?string $whatsapp the general link, when there is no apartment to choose
 */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;
?>
<?php part('request/_steps', ['step' => 2]); ?>
<p class="stay-summary"><?= e($stayLine) ?> <a href="<?= e($changeUrl) ?>"><?= e(t('form.change_search')) ?></a></p>
<?php if ($alternatives !== []): ?>
<?php part('request/_alternatives', ['alternatives' => $alternatives]); ?>
<?php endif; ?>
<?php if ($options === []): ?>
<p class="notice"><?= e(t('flow.apartments.none')) ?></p>
<?php if ($bigGroupText !== null): ?>
<h2><?= e(t('group.title')) ?></h2>
<p><?= e($bigGroupText) ?></p>
<?php endif; ?>
<p class="actions">
    <a class="button" href="<?= e($changeUrl) ?>"><?= e(t('form.change_search')) ?></a>
    <a class="button button-secondary" href="<?= e(lurl('contact')) ?>"><?= e(t('contact.title')) ?></a>
<?php if ($whatsapp !== null): ?>
    <a class="button button-secondary" href="<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('flow.whatsapp')) ?></a>
<?php endif; ?>
</p>
<?php else: ?>
<ul class="option-list">
<?php foreach ($options as $i => $option): ?>
    <li class="option card-<?= e($option['slug']) ?>">
<?php part('_photo', ['label' => $option['name'], 'media' => $option['photos'][0] ?? null, 'eager' => $i === 0, 'sizes' => '(min-width: 48rem) 12rem, 100vw']); ?>
        <div>
            <h2><?= e($option['name']) ?></h2>
<?php if ($option['problem'] !== null): ?>
            <p class="notice"><?= e($option['problem']) ?></p>
<?php else: ?>
            <p class="price"><?php if ($option['total'] !== null): ?><?= e(t('flow.price_total')) ?>: <strong><?= e($option['total']) ?></strong><?php else: ?><strong><?= e($option['note']) ?></strong><?php endif; ?></p>
            <form method="get" action="<?= e(lurl('request.details')) ?>">
<?php foreach ($query + ['apartment' => $option['slug']] as $name => $value): ?>
                <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
<?php endforeach; ?>
                <p><button type="submit" class="button"><?= e(t('form.choose', ['name' => $option['name']])) ?></button></p>
            </form>
<?php endif; ?>
            <p class="more"><a href="<?= e(lurl('apartment', ['slug' => $option['slug']])) ?>"><?= e(t('apartments.discover', ['name' => $option['name']])) ?></a></p>
<?php if ($option['whatsapp'] !== null): ?>
            <p class="more"><a href="<?= e($option['whatsapp']) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('flow.whatsapp')) ?></a></p>
<?php endif; ?>
        </div>
    </li>
<?php endforeach; ?>
</ul>
<p class="muted"><?= e(t('flow.price_note')) ?></p>
<?php endif; ?>
