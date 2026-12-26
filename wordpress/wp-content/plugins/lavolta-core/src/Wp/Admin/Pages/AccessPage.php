<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Security\LoginThrottle;
use LaVolta\Security\PasswordPolicy;
use LaVolta\Security\RateLimiter;
use LaVolta\Security\ReauthGuard;
use LaVolta\Support\AuditLog;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Flash;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\Page;
use LaVolta\Wp\Admin\View;
use LaVolta\Wp\Auth\LoginGuard;
use LaVolta\Wp\Auth\PasswordRules;
use LaVolta\Wp\Auth\SessionData;
use LaVolta\Wp\Auth\SessionGuard;
use LaVolta\Wp\Auth\WpPasswordChecker;
use LaVolta\Wp\Auth\WpReauthStore;
use LaVolta\Wp\Plugin;
use WP_Session_Tokens;

/**
 * Recent accesses, change of password and "close all the other devices". Passwords are read exactly as typed
 * and are never written to the history, the logs or a message.
 */
final class AccessPage extends Page
{
    /** @var array<string, string> messages by field */
    private array $errors = [];

    public function slug(): string
    {
        return AdminUrl::slug('accesso');
    }

    public function title(): string
    {
        return __('Accesso', 'lavolta');
    }

    public function render(): void
    {
        $session = SessionData::current() ?? [];
        View::render('access', $this->title(), [
            'errors' => $this->errors,
            'username' => wp_get_current_user()->user_login,
            'previousLogin' => isset($session[SessionGuard::PREVIOUS_LOGIN]) ? (string) $session[SessionGuard::PREVIOUS_LOGIN] : null,
            'thisLogin' => isset($session['login']) ? gmdate('Y-m-d H:i:s', (int) $session['login']) : null,
            'failedRecent' => (new LoginThrottle(new RateLimiter(Plugin::app()->db())))->failedInLastDay(),
            'minLength' => PasswordPolicy::MIN_LENGTH,
        ]);
    }

    protected function handlePost(): void
    {
        if (Input::post('lavolta_form') === 'close') {
            $this->verifyPost('close_sessions');
            $this->closeOtherSessions();
            return;
        }
        $this->verifyPost('change_password');
        $this->changePassword();
    }

    private function changePassword(): void
    {
        $user = wp_get_current_user();
        $current = Input::secret('current_password');
        $new = trim(Input::secret('new_password'));
        $repeat = trim(Input::secret('new_password_confirm'));

        // The new password is checked first: a form with an obvious mistake does not spend an attempt of the limit.
        if ($new === '') {
            $this->errors['new_password'] = __('Scrivi la nuova password.', 'lavolta');
        } else {
            $problems = PasswordRules::problems($new, $user->user_login, $user->user_pass);
            if ($problems !== []) {
                $this->errors['new_password'] = implode(' ', $problems);
            }
        }
        if ($repeat !== $new) {
            $this->errors['new_password_confirm'] = __('Le due password non coincidono.', 'lavolta');
        }
        if ($current === '') {
            $this->errors['current_password'] = __('Scrivi la password attuale.', 'lavolta');
        }
        if ($this->errors !== []) {
            status_header(422);
            return;
        }
        if (!$this->confirmCurrent($current, 'current_password')) {
            return;
        }

        $this->replacePassword($user->ID, $new);
        (new AuditLog(Plugin::app()->db()))->record('admin', $user->ID, 'password_changed', 'Password cambiata dall\'area amministrativa');
        Plugin::app()->logger->info('Admin password changed');
        Flash::ok(__('Password cambiata. Gli altri dispositivi collegati sono stati disconnessi.', 'lavolta'));
        $this->redirect(AdminUrl::page('accesso'));
    }

    /** Every session ends; this browser gets a new one that keeps the age of the old one. */
    private function replacePassword(int $userId, string $new): void
    {
        $old = SessionData::current() ?? [];

        wp_set_password(WpPasswordChecker::stored($new), $userId);
        WP_Session_Tokens::get_instance($userId)->destroy_all();
        SessionData::purge($userId);

        // The new cookie must also be seen by the rest of this request (message and nonces belong to it).
        add_action('set_logged_in_cookie', static function (string $cookie): void {
            $_COOKIE[LOGGED_IN_COOKIE] = $cookie;
        });
        wp_set_auth_cookie($userId, false);
        wp_set_current_user($userId);

        // Kept with the data of the plugin, which win over what WordPress has just written for the new session.
        $kept = array_intersect_key($old, ['login' => 0, SessionGuard::PREVIOUS_LOGIN => 0]);
        SessionData::changeCurrent(static fn (array $s): array => $kept + $s);
    }

    private function closeOtherSessions(): void
    {
        $password = Input::secret('close_current_password');
        if ($password === '') {
            $this->errors['close_current_password'] = __('Scrivi la password attuale.', 'lavolta');
            status_header(422);
            return;
        }
        if (!$this->confirmCurrent($password, 'close_current_password')) {
            return;
        }

        $userId = get_current_user_id();
        WP_Session_Tokens::get_instance($userId)->destroy_others(wp_get_session_token());
        SessionData::purge($userId);
        WpReauthStore::guard()->clear();
        (new AuditLog(Plugin::app()->db()))->record('admin', $userId, 'sessions_closed', 'Tutte le altre sessioni chiuse dall\'area amministrativa');
        Plugin::app()->logger->info('Admin sessions closed');
        Flash::ok(__('Tutte le altre sessioni sono state chiuse. La password non è cambiata.', 'lavolta'));
        $this->redirect(AdminUrl::page('accesso'));
    }

    private function confirmCurrent(string $password, string $field): bool
    {
        $result = WpReauthStore::guard()->confirm($password, LoginGuard::client());
        if ($result === ReauthGuard::OK) {
            return true;
        }
        $limited = $result === ReauthGuard::LIMITED;
        Plugin::app()->logger->warning($limited ? 'Admin password confirmation rate limited' : 'Admin password confirmation failed');
        $this->errors[$field] = $limited
            ? __('Troppi tentativi non riusciti. Riprova tra qualche minuto.', 'lavolta')
            : __('La password attuale non è corretta.', 'lavolta');
        status_header($limited ? 429 : 422);
        return false;
    }
}
