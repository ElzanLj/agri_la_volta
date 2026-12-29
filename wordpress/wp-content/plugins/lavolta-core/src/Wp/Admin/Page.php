<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin;

use LaVolta\Database\Connection;
use LaVolta\Security\OriginCheck;
use LaVolta\Wp\Capability;
use LaVolta\Wp\Plugin;
use Throwable;

/**
 * A page of the plugin. Forms post to the page itself and are handled in load-{hook}, before any output:
 * verifyPost(), then either a message and a 303 redirect, or the form shown again with its errors.
 */
abstract class Page
{
    public const NONCE_FIELD = '_lavolta_nonce';

    abstract public function slug(): string;

    abstract public function title(): string;

    abstract public function render(): void;

    public function load(): void
    {
        $this->sendHeaders();
        // Every page checks the capability by itself, besides the menu.
        if (!current_user_can(Capability::MANAGE)) {
            $this->refuse();
        }
        if ($this->needsDatabase()) {
            $this->requireDatabase();
        }
        if (Input::server('REQUEST_METHOD') === 'POST') {
            $this->handlePost();
        }
    }

    protected function handlePost(): void
    {
    }

    /** False for a page that works without the tables of the plugin. */
    protected function needsDatabase(): bool
    {
        return true;
    }

    /**
     * WordPress can be up while the connection of the plugin is not (too many connections, for instance): say so,
     * before anything is read or written, instead of the generic error.
     */
    private function requireDatabase(): void
    {
        try {
            Plugin::app()->db();
        } catch (Throwable $e) {
            if (!Connection::isUnavailable($e)) {
                throw $e;
            }
            Plugin::app()->logger->warning('Database unavailable', ['exception' => $e]);
            wp_die(
                esc_html__('Il database non risponde in questo momento. Riprova tra qualche minuto: non è stata salvata nessuna modifica.', 'lavolta'),
                '',
                ['response' => 503, 'back_link' => true],
            );
        }
    }

    public static function nonceAction(string $action, int $id = 0): string
    {
        return 'lavolta_' . $action . '_' . $id;
    }

    /**
     * Stops the request unless it is a POST of the admin's own page: capability, nonce (read from the body only:
     * check_admin_referer would also accept it from the query string) and origin.
     */
    protected function verifyPost(string $action, int $id = 0): void
    {
        if (Input::server('REQUEST_METHOD') !== 'POST' || !current_user_can(Capability::MANAGE)) {
            $this->refuse();
        }
        if (!wp_verify_nonce(Input::post(self::NONCE_FIELD), self::nonceAction($action, $id))
            || !OriginCheck::allowed(Input::server('HTTP_ORIGIN'), Input::server('HTTP_REFERER'), admin_url())) {
            Plugin::app()->logger->warning('CSRF check failed');
            $this->refuse();
        }
    }

    protected function redirect(string $url): never
    {
        wp_safe_redirect($url, 303);
        exit;
    }

    protected function refuse(): never
    {
        wp_die(
            esc_html__('Richiesta non accettata. Torna alla pagina, ricaricala e riprova.', 'lavolta'),
            '',
            ['response' => 403, 'back_link' => true],
        );
    }

    private function sendHeaders(): void
    {
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        header('X-Robots-Tag: noindex, nofollow');
        // Not "no-referrer": browsers would then send "Origin: null" with the forms.
        header('Referrer-Policy: same-origin');
        header("Content-Security-Policy: frame-ancestors 'self'");
    }
}
