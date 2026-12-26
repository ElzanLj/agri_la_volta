<?php
/**
 * Nearby dates with the same number of nights that would work (prompt 23, D8). Plain links to the same list, no script.
 *
 * @var list<array{check_in: string, check_out: string, shift: int, apartments: int}> $alternatives
 * @var array<string, string> $query the search as typed (dates and people)
 */
use App\Site\Format;
use App\Site\Locale;

$lang = Locale::current();
?>
<section class="notice" aria-labelledby="alt-h">
    <h2 id="alt-h"><?= e(t('alt.title')) ?></h2>
    <p><?= e(t('alt.intro')) ?></p>
    <ul class="plain-list">
<?php foreach ($alternatives as $alt): ?>
        <li>
            <a href="<?= e(lurl('request.apartments', [], ['check_in' => $alt['check_in'], 'check_out' => $alt['check_out']] + $query)) ?>"><?= e(t('alt.dates', ['in' => Format::date($alt['check_in'], $lang), 'out' => Format::date($alt['check_out'], $lang)])) ?></a>
            <span class="muted">(<?= e(t($alt['shift'] < 0 ? 'alt.earlier' : 'alt.later', ['n' => (string) abs($alt['shift'])])) ?>)</span>
        </li>
<?php endforeach; ?>
    </ul>
</section>
