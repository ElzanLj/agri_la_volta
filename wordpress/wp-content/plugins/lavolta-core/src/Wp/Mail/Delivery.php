<?php

declare(strict_types=1);

namespace LaVolta\Wp\Mail;

use LaVolta\Support\DeferredWork;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Plugin;
use PHPMailer\PHPMailer\PHPMailer;
use WP_Error;

/**
 * What connects the e-mails to WordPress: the SMTP server also for the e-mails of WordPress itself (password
 * recovery), the send at the end of the request, the links to the admin.
 */
final class Delivery
{
    public static function register(): void
    {
        add_action('phpmailer_init', [self::class, 'configure']);
        add_filter('wp_mail_from', [self::class, 'from']);
        add_filter('wp_mail_from_name', [self::class, 'fromName']);
        add_action('wp_mail_failed', [self::class, 'failed']);
        // After WordPress has flushed its output buffers (priority 1). No arguments: do_action would pass an
        // empty string where flush() expects a function.
        add_action('shutdown', [self::class, 'sendDeferred'], 1000, 0);
    }

    /** The e-mails queued during the request, where the server can close the response first (see DeferredWork). */
    public static function sendDeferred(): void
    {
        DeferredWork::flush();
    }

    /** Address of a request in the admin, for the e-mail to the manager. */
    public static function requestUrl(int $id): string
    {
        return AdminUrl::page('richieste', ['id' => $id]);
    }

    public static function from(string $address): string
    {
        return Plugin::app()->config->string('MAIL_FROM_ADDRESS', $address);
    }

    public static function fromName(string $name): string
    {
        return Plugin::app()->config->string('MAIL_FROM_NAME', $name);
    }

    /** Without an SMTP server in the configuration WordPress keeps its own way of sending. */
    public static function configure(PHPMailer $mailer): void
    {
        $config = Plugin::app()->config;
        if (strtolower($config->string('MAIL_TRANSPORT', 'smtp')) !== 'smtp' || $config->string('SMTP_HOST') === '') {
            return;
        }
        $mailer->isSMTP();
        $mailer->Host = $config->string('SMTP_HOST');
        $mailer->Port = $config->int('SMTP_PORT', 587);
        $mailer->SMTPAuth = $config->string('SMTP_USERNAME') !== '';
        $mailer->Username = $config->string('SMTP_USERNAME');
        $mailer->Password = $config->string('SMTP_PASSWORD');
        $mailer->Timeout = max(1, $config->int('SMTP_TIMEOUT', 10));
        $encryption = strtolower($config->string('SMTP_ENCRYPTION', 'tls'));
        $mailer->SMTPSecure = match ($encryption) {
            'ssl' => PHPMailer::ENCRYPTION_SMTPS,
            'none' => '',
            default => PHPMailer::ENCRYPTION_STARTTLS,
        };
        $mailer->SMTPAutoTLS = $encryption !== 'none';
    }

    public static function failed(WP_Error $error): void
    {
        // The text of the error can contain addresses: only the fact is logged.
        Plugin::app()->logger->warning('A WordPress e-mail could not be sent');
    }
}
