<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Security\ReauthGuard;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\Page;
use LaVolta\Wp\Admin\View;
use LaVolta\Wp\Auth\LoginGuard;
use LaVolta\Wp\Auth\WpReauthStore;
use LaVolta\Wp\Plugin;

/**
 * "Enter your password again". Hidden from the menu. The destination is the page that holds the action's form
 * (the action is never replayed by itself), and only pages of wp-admin listed by ReauthGuard are accepted.
 */
final class ConfirmPasswordPage extends Page
{
    private ?string $error = null;

    public function slug(): string
    {
        return AdminUrl::slug('conferma-password');
    }

    public function title(): string
    {
        return __('Conferma la tua password', 'lavolta');
    }

    public function load(): void
    {
        // A hidden page has no menu title: WordPress would otherwise print an empty one.
        $GLOBALS['title'] = $this->title();
        add_filter('admin_title', fn (): string => $this->title());
        parent::load();

        if (Input::server('REQUEST_METHOD') !== 'POST' && WpReauthStore::guard()->isFresh()) {
            $this->redirect($this->destination()); // confirmed in the last five minutes: nothing to ask
        }
    }

    public function render(): void
    {
        View::render('reauth', $this->title(), [
            'target' => $this->target(),
            'error' => $this->error,
            'minutes' => (int) (ReauthGuard::VALID_SECONDS / 60),
        ]);
    }

    protected function handlePost(): void
    {
        $this->verifyPost('reauth');

        $password = Input::secret('password');
        if ($password === '') {
            $this->error = __('Scrivi la tua password.', 'lavolta');
            status_header(422);
            return;
        }
        $result = WpReauthStore::guard()->confirm($password, LoginGuard::client());
        if ($result === ReauthGuard::OK) {
            $this->redirect($this->destination());
        }
        $limited = $result === ReauthGuard::LIMITED;
        Plugin::app()->logger->warning($limited ? 'Admin password confirmation rate limited' : 'Admin password confirmation failed');
        $this->error = $limited
            ? __('Troppi tentativi non riusciti. Riprova tra qualche minuto.', 'lavolta')
            : __('La password non è corretta.', 'lavolta');
        status_header($limited ? 429 : 422);
    }

    private function target(): string
    {
        $given = Input::server('REQUEST_METHOD') === 'POST' ? Input::post('to') : Input::query('to');
        return ReauthGuard::safeTarget($given);
    }

    private function destination(): string
    {
        return admin_url($this->target());
    }
}
