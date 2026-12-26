<?php

declare(strict_types=1);

namespace LaVolta\Support;

/** Addresses of the site, honouring an installation in a subdirectory (the base path comes from APP_URL). */
final class Url
{
    private static string $basePath = '';

    public static function useBasePath(string $basePath): void
    {
        self::$basePath = rtrim($basePath, '/');
    }

    public static function to(string $path = '/'): string
    {
        return self::$basePath . '/' . ltrim($path, '/');
    }

    /** A file under assets/; its modification time in the address lets browsers cache it safely. */
    public static function asset(string $path): string
    {
        $path = ltrim($path, '/');
        $file = Paths::plugin('assets/' . $path);
        return self::to('assets/' . $path) . (is_file($file) ? '?v=' . filemtime($file) : '');
    }
}
