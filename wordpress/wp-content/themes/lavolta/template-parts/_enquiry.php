<?php
/**
 * The part "Scriveteci": heading and words of the contact page, the phone to call instead, the form.
 *
 * @var array<string, mixed> $enquiry title, intro and form of ViewData::enquiry()
 */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$contacts = ViewData::contacts();
$mobile = $contacts->mobileHref();
?>
<section class="enquiry-part anchor" id="scrivici" aria-labelledby="t-scrivici">
    <div class="invite">
        <h2 id="t-scrivici" tabindex="-1"><?= e($enquiry['title']) ?></h2>
<?php if ($enquiry['intro'] !== ''): ?>
        <p><?= e($enquiry['intro']) ?></p>
<?php endif; ?>
<?php if ($mobile !== null): ?>
        <p class="call"><?= e(t('enquiry.call')) ?> <a href="<?= e($mobile) ?>"><?= e($contacts->mobile) ?></a></p>
<?php endif; ?>
    </div>
<?php part('_enquiry_form', ['form' => $enquiry['form']]); ?>
</section>
