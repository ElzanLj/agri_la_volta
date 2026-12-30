<?php
/**
 * @var array<string, mixed> $row a contact message
 * @var list<array<string, mixed>> $emails
 */

use LaVolta\Admin\Labels;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;

$id = (int) $row['id'];
$mailto = 'mailto:' . rawurlencode((string) $row['email']) . '?subject=' . rawurlencode('Agriturismo La Volta (' . $row['reference'] . ')');
$lines = [
    __('Ricevuto', 'lavolta') => Labels::dateTime($row['created_at']),
    __('Stato', 'lavolta') => $row['status'] === 'new' ? __('da gestire', 'lavolta') : __('gestito', 'lavolta'),
    __('Persona', 'lavolta') => $row['first_name'] . ' ' . $row['last_name'],
    __('Email', 'lavolta') => $row['email'],
    __('Telefono', 'lavolta') => $row['phone'],
    __('Città', 'lavolta') => $row['city'] ?? '',
    __('Paese', 'lavolta') => $row['country'] ?? '',
    __('Date', 'lavolta') => $row['check_in'] === null ? __('nessuna', 'lavolta') : Labels::date($row['check_in']) . ' – ' . Labels::date($row['check_out']),
    __('Ospiti', 'lavolta') => sprintf(__('%1$d ad. · %2$d bamb. · %3$d anim.', 'lavolta'), $row['adults'], $row['children'], $row['pets']),
    __('Età dei bambini', 'lavolta') => $row['children_ages'] ?? '',
    __('Appartamento', 'lavolta') => $row['apartment_name'] ?? __('non so ancora', 'lavolta'),
    __('Lingua', 'lavolta') => $row['locale'],
];
?>
<p><a href="<?= admin_link('messaggi') ?>">← <?= e(__('Tutti i messaggi', 'lavolta')) ?></a></p>
<p><?= e(__('È un messaggio, non una richiesta di soggiorno: non occupa date e non si conferma. Si risponde per mail o per telefono.', 'lavolta')) ?></p>
<dl class="details">
<?php foreach ($lines as $label => $value) : ?>
<?php if ((string) $value !== '') : ?>
    <dt><?= e($label) ?></dt>
    <dd><?= e($value) ?></dd>
<?php endif; ?>
<?php endforeach; ?>
    <dt><?= e(__('Messaggio', 'lavolta')) ?></dt>
    <dd><?= ($row['message'] ?? '') === '' ? e(__('(nessuno)', 'lavolta')) : nl2br(e($row['message'])) ?></dd>
</dl>
<p><a class="button button-primary" href="<?= e($mailto) ?>"><?= e(__('Rispondi per email', 'lavolta')) ?></a></p>
<?php if ($row['status'] === 'new') : ?>
<form method="post" action="<?= admin_link('messaggi', ['id' => $id]) ?>">
    <?= nonce_field('message_handled', $id) ?>
    <input type="hidden" name="lavolta_form" value="handled">
    <p><button type="submit" class="button"><?= e(__('Segna il messaggio come gestito', 'lavolta')) ?></button></p>
</form>
<?php endif; ?>
<?php if ($emails !== []) : ?>
<h2><?= e(__('Email al gestore', 'lavolta')) ?></h2>
<ul>
<?php foreach ($emails as $email) : ?>
    <li><?= e(Labels::dateTime($email['created_at'])) ?> · <?= e(Labels::emailStatus((string) $email['status'])) ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
