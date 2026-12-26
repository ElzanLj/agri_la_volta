<?php
/**
 * @var array{pending: int, upcoming: int, blocks: int, apartments: int} $counts
 * @var array<string, int> $mail
 * @var int $failedLogins failed admin logins in the last 24 hours
 */

use LaVolta\Wp\Admin\Menu;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;

$mailProblems = ($mail['failed'] ?? 0) + ($mail['pending'] ?? 0) + ($mail['sending'] ?? 0);
// A figure becomes a link once the page that lists it exists.
$figure = static function (int $value, string $page, array $args = []): string {
    return Menu::has($page) ? '<a href="' . admin_link($page, $args) . '">' . e((string) $value) . '</a>' : e((string) $value);
};
?>
<dl class="stats">
    <div>
        <dt><?= e(__('Richieste in attesa', 'lavolta')) ?></dt>
        <dd><?= $figure($counts['pending'], 'richieste', ['stato' => 'pending']) ?></dd>
    </div>
    <div>
        <dt><?= e(__('Prenotazioni in corso o future', 'lavolta')) ?></dt>
        <dd><?= $figure($counts['upcoming'], 'prenotazioni', ['stato' => 'confirmed']) ?></dd>
    </div>
    <div>
        <dt><?= e(__('Blocchi attivi o futuri', 'lavolta')) ?></dt>
        <dd><?= $figure($counts['blocks'], 'blocchi') ?></dd>
    </div>
    <div>
        <dt><?= e(__('Email non inviate o in coda', 'lavolta')) ?></dt>
        <dd><?= $figure($mailProblems, 'email', ($mail['failed'] ?? 0) > 0 ? ['stato' => 'failed'] : []) ?></dd>
    </div>
    <div>
        <dt><?= e(__('Appartamenti', 'lavolta')) ?></dt>
        <dd><?= $figure($counts['apartments'], 'appartamenti') ?></dd>
    </div>
    <div>
        <dt><?= e(__('Accessi falliti nelle ultime 24 ore', 'lavolta')) ?></dt>
        <dd><?= e((string) $failedLogins) ?></dd>
    </div>
</dl>
<?php if ($failedLogins >= 10) : ?>
<p class="lv-notice" role="note"><?= e(__('Ci sono stati molti tentativi di accesso falliti: se non sei stato tu, cambia la password.', 'lavolta')) ?></p>
<?php endif; ?>
