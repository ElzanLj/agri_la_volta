<?php

declare(strict_types=1);

use App\App;
use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AmenityController;
use App\Http\Controllers\Admin\ApartmentController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\BlockController;
use App\Http\Controllers\Admin\BookingController;
use App\Http\Controllers\Admin\CalendarController;
use App\Http\Controllers\Admin\EmailController;
use App\Http\Controllers\Admin\ExportController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\Admin\RequestController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SimulatorController;
use App\Http\Controllers\AdminController;
use App\Http\Middleware\PrivateResponse;
use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\VerifyCsrf;
use App\Http\Router;

/*
 * Everything under /admin. Security does not depend on the individual routes below:
 * three guards cover the whole prefix, unknown URLs included (default deny).
 *
 *   1. PrivateResponse  every response is no-store / noindex
 *   2. RequireAdmin     authentication (only the login page is exempt)
 *   3. VerifyCsrf       token + Origin check on every non-GET/HEAD request (no exemptions)
 *
 * Rules for new routes: state changes are POST only; GET never modifies anything.
 */
return static function (Router $router, App $app): void {
    $router->guard('/admin', new PrivateResponse());
    $router->guard('/admin', new RequireAdmin($app), except: ['GET /admin/login', 'POST /admin/login']);
    $router->guard('/admin', new VerifyCsrf($app));

    $home = new AdminController($app);
    $requests = new RequestController($app);
    $bookings = new BookingController($app);
    $blocks = new BlockController($app);
    $calendar = new CalendarController($app);
    $apartments = new ApartmentController($app);
    $pricing = new PricingController($app);
    $audit = new AuditController($app);
    $export = new ExportController($app);
    $email = new EmailController($app);
    $account = new AccountController($app);
    $settings = new SettingsController($app);
    $media = new MediaController($app);
    $amenities = new AmenityController($app);
    $pages = new PageController($app);
    $simulator = new SimulatorController($app);

    $router->get('/admin', [$home, 'dashboard']);
    $router->get('/admin/login', [$home, 'loginForm']);
    $router->post('/admin/login', [$home, 'login']);
    $router->post('/admin/logout', [$home, 'logout']);

    $router->get('/admin/account', [$account, 'index']);
    $router->post('/admin/account/password', [$account, 'changePassword']);
    $router->post('/admin/account/esci-ovunque', [$account, 'closeAllSessions']);
    $router->get('/admin/conferma-password', [$account, 'confirmForm']); // "enter your password again" for sensitive actions
    $router->post('/admin/conferma-password', [$account, 'confirm']);

    $router->get('/admin/richieste', [$requests, 'index']);
    $router->get('/admin/richieste/{id}', [$requests, 'show']);
    $router->post('/admin/richieste/{id}/conferma', [$requests, 'confirm']);
    $router->get('/admin/richieste/{id}/rifiuta', [$requests, 'rejectForm']); // confirmation page, writes nothing
    $router->post('/admin/richieste/{id}/rifiuta', [$requests, 'reject']);

    $router->get('/admin/prenotazioni', [$bookings, 'index']);
    $router->get('/admin/prenotazioni/nuova', [$bookings, 'newForm']);
    $router->post('/admin/prenotazioni', [$bookings, 'create']);
    $router->get('/admin/prenotazioni/{id}', [$bookings, 'show']);
    $router->get('/admin/prenotazioni/{id}/modifica', [$bookings, 'editForm']);
    $router->post('/admin/prenotazioni/{id}/modifica', [$bookings, 'update']);
    $router->post('/admin/prenotazioni/{id}/ripristina', [$bookings, 'restore']);
    $router->get('/admin/prenotazioni/{id}/cancella', [$bookings, 'cancelForm']);
    $router->post('/admin/prenotazioni/{id}/cancella', [$bookings, 'cancel']);

    $router->get('/admin/prenotazioni/{id}/bozza-cancellazione', [$email, 'draftForm']);
    $router->post('/admin/prenotazioni/{id}/bozza-cancellazione', [$email, 'draftSend']);

    $router->get('/admin/email', [$email, 'index']);
    $router->post('/admin/email/{id}/riprova', [$email, 'retry']);

    $router->get('/admin/blocchi', [$blocks, 'index']);
    $router->post('/admin/blocchi', [$blocks, 'create']);
    $router->post('/admin/blocchi/{id}/rimuovi', [$blocks, 'remove']);

    $router->get('/admin/calendario', [$calendar, 'index']);

    $router->get('/admin/appartamenti', [$apartments, 'index']);
    $router->get('/admin/appartamenti/{id}', [$apartments, 'edit']);
    $router->post('/admin/appartamenti/{id}', [$apartments, 'update']);
    $router->post('/admin/appartamenti/{id}/foto', [$apartments, 'addPhoto']);
    $router->post('/admin/appartamenti/{id}/foto/{entry}/su', [$apartments, 'movePhotoUp']);
    $router->post('/admin/appartamenti/{id}/foto/{entry}/giu', [$apartments, 'movePhotoDown']);
    $router->post('/admin/appartamenti/{id}/foto/{entry}/togli', [$apartments, 'removePhoto']);

    $router->get('/admin/servizi', [$amenities, 'index']);
    $router->post('/admin/servizi', [$amenities, 'create']);
    $router->get('/admin/servizi/{id}', [$amenities, 'edit']);
    $router->post('/admin/servizi/{id}', [$amenities, 'update']);
    $router->post('/admin/servizi/{id}/su', [$amenities, 'moveUp']);
    $router->post('/admin/servizi/{id}/giu', [$amenities, 'moveDown']);
    $router->get('/admin/servizi/{id}/elimina', [$amenities, 'deleteForm']); // confirmation page, writes nothing
    $router->post('/admin/servizi/{id}/elimina', [$amenities, 'delete']);

    $router->get('/admin/pagine', [$pages, 'index']);
    $router->get('/admin/pagine/{key}', [$pages, 'edit']);
    $router->post('/admin/pagine/{key}', [$pages, 'update']);
    $router->get('/admin/pagine/{key}/sezioni/nuova', [$pages, 'newSection']);
    $router->post('/admin/pagine/{key}/sezioni', [$pages, 'createSection']);
    $router->get('/admin/pagine/{key}/sezioni/{id}', [$pages, 'editSection']);
    $router->post('/admin/pagine/{key}/sezioni/{id}', [$pages, 'updateSection']);
    $router->post('/admin/pagine/{key}/sezioni/{id}/su', [$pages, 'moveUp']);
    $router->post('/admin/pagine/{key}/sezioni/{id}/giu', [$pages, 'moveDown']);
    $router->post('/admin/pagine/{key}/sezioni/{id}/mostra', [$pages, 'show']);
    $router->post('/admin/pagine/{key}/sezioni/{id}/nascondi', [$pages, 'hide']);
    $router->get('/admin/pagine/{key}/sezioni/{id}/elimina', [$pages, 'deleteForm']); // confirmation page, writes nothing
    $router->post('/admin/pagine/{key}/sezioni/{id}/elimina', [$pages, 'deleteSection']);

    $router->get('/admin/foto', [$media, 'index']);
    $router->post('/admin/foto', [$media, 'upload']); // multipart; the only route with a larger body limit (public/index.php)
    $router->get('/admin/foto/{id}', [$media, 'edit']);
    $router->post('/admin/foto/{id}', [$media, 'update']);
    $router->post('/admin/foto/{id}/rigenera', [$media, 'regenerate']);
    $router->get('/admin/foto/{id}/elimina', [$media, 'deleteForm']); // confirmation page, writes nothing
    $router->post('/admin/foto/{id}/elimina', [$media, 'delete']);

    $router->get('/admin/impostazioni', [$settings, 'index']);
    $router->post('/admin/impostazioni', [$settings, 'update']);

    $router->get('/admin/simulatore', [$simulator, 'index']); // a search: it changes nothing

    $router->get('/admin/listino', [$pricing, 'index']);
    $router->post('/admin/listino/copia', [$pricing, 'copyRates']);
    $router->get('/admin/listino/tariffe/nuova', [$pricing, 'rateNew']);
    $router->post('/admin/listino/tariffe', [$pricing, 'rateCreate']);
    $router->get('/admin/listino/tariffe/{id}', [$pricing, 'rateEdit']);
    $router->post('/admin/listino/tariffe/{id}', [$pricing, 'rateUpdate']);
    $router->post('/admin/listino/tariffe/{id}/elimina', [$pricing, 'rateDelete']);
    $router->get('/admin/listino/regole/nuova', [$pricing, 'ruleNew']);
    $router->post('/admin/listino/regole', [$pricing, 'ruleCreate']);
    $router->get('/admin/listino/regole/{id}', [$pricing, 'ruleEdit']);
    $router->post('/admin/listino/regole/{id}', [$pricing, 'ruleUpdate']);
    $router->post('/admin/listino/regole/{id}/elimina', [$pricing, 'ruleDelete']);

    $router->get('/admin/storico', [$audit, 'index']);

    $router->get('/admin/export', [$export, 'index']);
    $router->get('/admin/export/richieste.csv', [$export, 'requests']);
    $router->get('/admin/export/prenotazioni.csv', [$export, 'bookings']);
};
