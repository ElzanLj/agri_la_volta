<?php

declare(strict_types=1);

use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Http\View;

/** @var App\App $app */
$app = require dirname(__DIR__) . '/app/bootstrap.php';

const MAX_REQUEST_BYTES = 1048576;

/** The photo upload is the only route that accepts a larger body (see App\Media\MediaLimits and public/.htaccess). */
function request_byte_limit(string $method, string $path): int
{
    if ($method !== 'POST' || $path !== '/admin/foto') {
        return MAX_REQUEST_BYTES;
    }
    // Above post_max_size PHP throws the whole body away (the form would then look like an expired token): say it plainly.
    $server = App\Media\MediaLimits::iniBytes((string) ini_get('post_max_size'));
    return $server > 0 ? min(App\Media\MediaLimits::REQUEST_MAX_BYTES, $server) : App\Media\MediaLimits::REQUEST_MAX_BYTES;
}

$request = Request::fromGlobals($app->basePath());
App\Site\Locale::set(App\Site\Locale::fromPath($request->path));

try {
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > request_byte_limit($request->method, $request->path)) {
        $tooBig = $request->method === 'POST' && $request->path === '/admin/foto';
        $response = View::error(413, str_starts_with($request->path, '/admin') ? 'admin/layout' : 'layout', $tooBig
            ? 'La foto è troppo grande per questo server (massimo ' . App\Media\MediaLimits::formatBytes(App\Media\MediaLimits::maxUploadBytes()) . '). Riducila (per esempio condividendola dal telefono con dimensione «Media») e riprova dalla pagina Foto.'
            : null);
    } elseif (($canonical = App\Http\CanonicalHost::redirectTarget(
        $app->config->string('APP_URL'),
        $request->header('Host'),
        $request->method,
        (string) ($_SERVER['REQUEST_URI'] ?? '/'),
        $request->header('X-Forwarded-Host') !== '',
    )) !== null) {
        // The site answers on another host name than the one in APP_URL: one address for everyone.
        $response = Response::redirect($canonical, 301);
    } elseif ($request->method === 'GET' && ($legacy = App\Site\LegacyRedirects::target($request->path)) !== null) {
        // An address of the old site: straight to the current page (also with a trailing slash), in one step.
        $response = Response::redirect(url($legacy), 301);
    } elseif ($request->method === 'GET' && $request->path !== '/' && str_ends_with($request->path, '/')) {
        // One canonical URL per page: no trailing slash.
        $response = Response::redirect(url(rtrim($request->path, '/')), 301);
    } else {
        $router = new Router();
        (require BASE_PATH . '/app/routes.php')($router, $app);
        $response = $router->dispatch($request);
    }
} catch (Throwable $e) {
    $databaseDown = App\Database\Connection::isUnavailable($e);
    if ($databaseDown) {
        // The database does not answer: a short "we will be back soon" page (503), not a server error.
        $app->logger->warning('Database unavailable', ['exception' => $e, 'path' => $request->path]);
    } else {
        $app->logger->error('Unhandled exception', ['exception' => $e, 'path' => $request->path]);
    }
    try {
        if ($databaseDown) {
            $response = View::unavailable($request->path === '/admin' || str_starts_with($request->path, '/admin/'));
        } else {
            $response = $app->config->isDebug()
                ? Response::html('<pre>' . e((string) $e) . '</pre>', 500)
                : View::error(500);
        }
    } catch (Throwable) {
        $response = new Response($databaseDown ? 'Servizio temporaneamente non disponibile.' : 'Errore del server.', $databaseDown ? 503 : 500, ['Content-Type' => 'text/plain; charset=UTF-8'] + ($databaseDown ? ['Retry-After' => (string) View::RETRY_AFTER_SECONDS] : []));
    }
}

$response->send($request->method !== 'HEAD');

// E-mail sending queued by this request runs here, after the response (PHP-FPM) or inline.
App\Support\DeferredWork::flush();
