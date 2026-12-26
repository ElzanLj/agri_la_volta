<?php

declare(strict_types=1);

namespace LaVolta\Wp\Auth;

use LaVolta\Security\PasswordPolicy;
use LaVolta\Security\ReauthGuard;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Flash;
use LaVolta\Wp\Capability;
use WP_Error;
use WP_REST_Request;
use WP_User;

/**
 * The rules for passwords wherever WordPress lets one be chosen (profile, recovery, REST), and the password
 * confirmation required before changing password or e-mail, or ending the other sessions, from the screens of
 * WordPress (which does not ask for the current password). WP-CLI bypasses these rules.
 */
final class PasswordRules
{
    public static function register(): void
    {
        add_action('user_profile_update_errors', [self::class, 'profileErrors'], 10, 3);
        add_action('validate_password_reset', [self::class, 'resetErrors'], 10, 2);
        add_action('admin_init', [self::class, 'confirmBeforeProfileChange']);
        add_filter('rest_pre_dispatch', [self::class, 'restUserChange'], 20, 3);
        add_action('wp_ajax_destroy-sessions', [self::class, 'confirmBeforeEndingSessions'], 0);
    }

    /**
     * @param string $password as typed
     * @param string $currentHash '' for a new account
     * @return list<string>
     */
    public static function problems(string $password, string $username, string $currentHash): array
    {
        $problems = PasswordPolicy::problems($password, $username);
        if ($currentHash !== '' && wp_check_password(WpPasswordChecker::stored($password), $currentHash)) {
            $problems[] = __('La nuova password è uguale a quella attuale.', 'lavolta');
        }
        return $problems;
    }

    /** @param object $user the data about to be saved */
    public static function profileErrors(WP_Error $errors, bool $update, $user): void
    {
        if (empty($user->user_pass)) {
            return;
        }
        $current = $update ? get_userdata((int) $user->ID) : false;
        $login = $current ? $current->user_login : (string) ($user->user_login ?? '');
        foreach (self::problems((string) wp_unslash($user->user_pass), $login, $current ? $current->user_pass : '') as $problem) {
            $errors->add('lavolta_password', esc_html($problem), ['form-field' => 'pass1']);
        }
    }

    /** @param WP_User|WP_Error $user */
    public static function resetErrors(WP_Error $errors, $user): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        // A password is never sanitised: it would not be the one that was typed.
        if (!$user instanceof WP_User || !isset($_POST['pass1']) || !is_string($_POST['pass1']) || $_POST['pass1'] === '') {
            return;
        }
        foreach (self::problems((string) wp_unslash($_POST['pass1']), $user->user_login, $user->user_pass) as $problem) {
            $errors->add('lavolta_password', esc_html($problem));
        }
        // phpcs:enable
    }

    /** Before profile.php or user-edit.php do anything (even send the e-mail that confirms a new address). */
    public static function confirmBeforeProfileChange(): void
    {
        global $pagenow;
        // phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
        // Only decides whether to stop; WordPress checks its own nonce before saving.
        if (!in_array($pagenow, ['profile.php', 'user-edit.php'], true) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !current_user_can(Capability::MANAGE)) {
            return;
        }
        // Whose profile it is comes from WordPress's own reading of user_id, so it is not looked at here: with one
        // account, every change of password or e-mail sent to these two screens needs the confirmation.
        $me = wp_get_current_user();
        $password = !empty($_POST['pass1']) || !empty($_POST['pass2']);
        $email = isset($_POST['email']) && (!is_string($_POST['email']) || trim((string) wp_unslash($_POST['email'])) !== $me->user_email);
        // phpcs:enable
        if ((!$password && !$email) || WpReauthStore::guard()->isFresh()) {
            return;
        }
        Flash::error(__('Per cambiare password o email conferma prima la tua password, poi ripeti la modifica.', 'lavolta'));
        wp_safe_redirect(AdminUrl::confirmPassword($pagenow === 'profile.php' ? 'profile.php' : 'user-edit.php?user_id=' . $me->ID), 303);
        exit;
    }

    /**
     * @param mixed $result
     * @return mixed
     */
    public static function restUserChange($result, $server, WP_REST_Request $request)
    {
        if ($result !== null || !in_array($request->get_method(), ['POST', 'PUT', 'PATCH'], true)
            || preg_match('#^/wp/v2/users(?:/(me|\d+))?/?$#i', $request->get_route(), $m) !== 1) {
            return $result;
        }
        $password = $request->get_param('password');
        $email = $request->get_param('email');
        $id = isset($m[1]) ? (strtolower($m[1]) === 'me' ? get_current_user_id() : (int) $m[1]) : 0;
        $me = wp_get_current_user();

        if ($me->ID > 0 && $id === $me->ID && current_user_can(Capability::MANAGE)
            && ($password !== null || ($email !== null && $email !== $me->user_email))
            && !WpReauthStore::guard()->isFresh()) {
            return new WP_Error('lavolta_reauth', __('Conferma prima la tua password nel pannello, poi ripeti la modifica.', 'lavolta'), ['status' => 403]);
        }
        if (is_string($password) && $password !== '' && current_user_can($id > 0 ? 'edit_user' : 'create_users', $id)) {
            $user = $id > 0 ? get_userdata($id) : false;
            $problems = self::problems($password, $user ? $user->user_login : (string) $request->get_param('username'), $user ? $user->user_pass : '');
            if ($problems !== []) {
                return new WP_Error('lavolta_password', implode(' ', $problems), ['status' => 400]);
            }
        }
        return $result;
    }

    /** The "log out everywhere else" button of the profile screen. */
    public static function confirmBeforeEndingSessions(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $target = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        if ($target !== get_current_user_id() || !current_user_can(Capability::MANAGE) || WpReauthStore::guard()->isFresh()) {
            return; // WordPress goes on, with its own nonce and capability checks
        }
        wp_send_json_error(['message' => __('Per uscire dagli altri dispositivi usa la pagina Sistema → Accesso, che chiede la password.', 'lavolta')]);
    }
}
