<?php
/**
 * Admin layout: never indexed, not linked from the public navigation. No JavaScript.
 * Styled by public/assets/css/admin.css ONLY (the public stylesheet is not loaded here). Signed in: side menu + page;
 * not signed in (login, session errors): a single centred card.
 *
 * @var string $content
 * @var string $title
 * @var bool|null $loggedIn
 * @var list<array{type: string, message: string}>|null $flash
 */
$loggedIn = $loggedIn ?? false;
$flash = $flash ?? [];
$nav = [
    '/admin' => 'Home',
    '/admin/richieste' => 'Richieste',
    '/admin/prenotazioni' => 'Prenotazioni',
    '/admin/calendario' => 'Calendario',
    '/admin/blocchi' => 'Blocchi',
    '/admin/appartamenti' => 'Appartamenti',
    '/admin/foto' => 'Foto',
    '/admin/servizi' => 'Servizi',
    '/admin/pagine' => 'Pagine',
    '/admin/listino' => 'Listino',
    '/admin/simulatore' => 'Simulatore',
    '/admin/impostazioni' => 'Impostazioni',
    '/admin/email' => 'Email',
    '/admin/storico' => 'Storico',
    '/admin/export' => 'Export',
    '/admin/account' => 'Account',
];
// The look of a one-shot message: error (red), warning (notice, the change WAS saved), anything else = done (green).
$flashClass = static fn (string $type): string => ['error' => 'alert alert-error', 'warning' => 'notice'][$type] ?? 'alert alert-ok';
// The entry of the page being shown (an exact match for Home, the section for the others).
$requestPath = rtrim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
$isCurrent = static fn (string $path): bool => $path === '/admin'
    ? $requestPath === rtrim(url($path), '/')
    : $requestPath === url($path) || str_starts_with($requestPath, url($path) . '/');
?>
<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title ?? 'Amministrazione') ?> · La Volta</title>
    <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<?php if ($loggedIn): ?>
<body class="admin">
    <a class="skip-link" href="#main">Salta al contenuto</a>
    <div class="a-shell">
        <aside class="a-side">
            <div class="a-brand"><strong>La Volta</strong><span>Amministrazione</span></div>
            <nav class="a-nav" aria-label="Amministrazione">
                <ul>
<?php foreach ($nav as $path => $label): ?>
                    <li><a href="<?= e(url($path)) ?>"<?= $isCurrent($path) ? ' aria-current="page"' : '' ?>><?= e($label) ?></a></li>
<?php endforeach; ?>
                </ul>
            </nav>
            <form method="post" action="<?= e(url('/admin/logout')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="button button-secondary">Esci</button>
            </form>
        </aside>
        <main id="main" class="a-main" tabindex="-1">
<?php foreach ($flash as $message): ?>
            <p class="<?= e($flashClass($message['type'])) ?>" role="<?= $message['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($message['message']) ?></p>
<?php endforeach; ?>
<?= $content ?>
        </main>
    </div>
</body>
<?php else: ?>
<body class="admin a-login">
    <a class="skip-link" href="#main">Salta al contenuto</a>
    <main id="main" class="a-login-card" tabindex="-1">
        <div class="a-brand"><strong>La Volta</strong><span>Amministrazione</span></div>
<?php foreach ($flash as $message): ?>
        <p class="<?= e($flashClass($message['type'])) ?>" role="<?= $message['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($message['message']) ?></p>
<?php endforeach; ?>
<?= $content ?>
    </main>
</body>
<?php endif; ?>
</html>
