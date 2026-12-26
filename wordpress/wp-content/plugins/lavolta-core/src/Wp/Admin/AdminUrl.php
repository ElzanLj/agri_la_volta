<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin;

/** Addresses of the plugin's pages: admin.php?page=lavolta[-name]. Never use "action" as a parameter name. */
final class AdminUrl
{
    public static function slug(string $page = ''): string
    {
        return $page === '' ? 'lavolta' : 'lavolta-' . $page;
    }

    /** @param array<string, int|string> $args */
    public static function page(string $page = '', array $args = []): string
    {
        return admin_url('admin.php?' . http_build_query(['page' => self::slug($page)] + $args));
    }

    /** @param string $target a wp-admin address relative to wp-admin/ (see ReauthGuard::safeTarget) */
    public static function confirmPassword(string $target): string
    {
        return self::page('conferma-password', ['to' => $target]);
    }
}
