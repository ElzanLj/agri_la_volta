<?php
/** One apartment: its gallery of photographs (the first is the cover), its details and how to ask for it. */

use LaVolta\Site\Amenities;
use LaVolta\Site\ImageSet;
use LaVolta\Site\Locale;
use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$apartment = ViewData::apartment();
$name = (string) $apartment['name'];
$whatsapp = ViewData::whatsapp($name);
$time = static fn (?string $value): ?string => $value === null ? null : substr($value, 0, 5);
// A value of the apartment wins; what it leaves empty comes from the shared values in the settings.
$shared = ViewData::settings();
$checkIn = $time($apartment['check_in_from']) ?? $shared->time('default_check_in_from');
$checkInUntil = $time($apartment['check_in_until']) ?? $shared->time('default_check_in_until');
$checkOut = $time($apartment['check_out_until']) ?? $shared->time('default_check_out_until');
$rules = ($apartment['rules'] ?? '') !== '' ? (string) $apartment['rules'] : $shared->houseRules(Locale::current());
// The amenities of the catalogue; an apartment that has none keeps showing the old free-text list, if any.
$amenities = ($apartment['amenity_names'] ?? []) !== [] ? $apartment['amenity_names'] : Amenities::lines($apartment['amenities'] ?? null);
?>
<div class="wrap">
    <h1><?= e($name) ?></h1>
<?php if (($apartment['photos'] ?? []) === []): ?>
<?php part('_photo', ['label' => $name, 'class' => 'photo-wide']); ?>
<?php else: ?>
    <section aria-labelledby="apt-gallery">
        <h2 id="apt-gallery" class="visually-hidden"><?= e(t('gallery.title')) ?></h2>
        <ul class="gallery">
<?php foreach ($apartment['photos'] as $i => $photo): ?>
            <li<?= $i === 0 ? ' class="gallery-cover"' : '' ?>><a href="<?= e(ImageSet::largestUrl($photo)) ?>" data-photo="apartment" data-alt="<?= e(ImageSet::alt($photo, Locale::current())) ?>"><?php part('_photo', ['label' => $name, 'media' => $photo, 'eager' => $i === 0, 'sizes' => $i === 0 ? '(min-width: 70rem) 67.5rem, 100vw' : '(min-width: 48rem) 16rem, 50vw']); ?></a></li>
<?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
    <div class="two">
        <div class="detail">
<?php if (($apartment['description'] ?? '') !== ''): ?>
            <section aria-labelledby="apt-description">
                <h2 id="apt-description"><?= e(t('apartment.description')) ?></h2>
                <p><?= nl2br(e((string) $apartment['description'])) ?></p>
            </section>
<?php endif; ?>
<?php if ($amenities !== []): ?>
            <section aria-labelledby="apt-amenities">
                <h2 id="apt-amenities"><?= e(t('apartment.amenities')) ?></h2>
                <ul class="amenities">
<?php foreach ($amenities as $amenity): ?>
                    <li><?= e($amenity) ?></li>
<?php endforeach; ?>
                </ul>
            </section>
<?php endif; ?>
<?php if ($checkIn !== null || $checkOut !== null): ?>
            <section aria-labelledby="apt-times">
                <h2 id="apt-times"><?= e(t('apartment.times')) ?></h2>
                <ul class="plain-list">
<?php if ($checkIn !== null): ?>
                    <li><?= e($checkInUntil !== null ? t('apartment.check_in_between', ['from' => $checkIn, 'to' => $checkInUntil]) : t('apartment.check_in_from', ['from' => $checkIn])) ?></li>
<?php endif; ?>
<?php if ($checkOut !== null): ?>
                    <li><?= e(t('apartment.check_out_until', ['to' => $checkOut])) ?></li>
<?php endif; ?>
                </ul>
            </section>
<?php endif; ?>
<?php if ($rules !== ''): ?>
            <section aria-labelledby="apt-rules">
                <h2 id="apt-rules"><?= e(t('apartment.rules')) ?></h2>
                <p><?= nl2br(e($rules)) ?></p>
            </section>
<?php endif; ?>
        </div>
        <section class="panel cta" aria-labelledby="apt-cta">
            <h2 id="apt-cta"><?= e(t('apartment.cta_title')) ?></h2>
<?php part('_facts', ['apartment' => $apartment]); ?>
<?php if (!(int) $apartment['accepts_online_requests']): ?>
            <p class="notice"><?= e(t('apartment.no_online')) ?></p>
<?php endif; ?>
            <p class="actions">
<?php if ((int) $apartment['accepts_online_requests']): ?>
                <a class="button" href="<?= e(lurl('request') . '?apartment=' . rawurlencode((string) $apartment['slug'])) ?>"><?= e(t('nav.request')) ?></a>
<?php endif; ?>
<?php if ($whatsapp !== null): ?>
                <a class="button button-secondary" href="<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('contact.whatsapp_cta')) ?></a>
<?php endif; ?>
            </p>
        </section>
    </div>
</div>
