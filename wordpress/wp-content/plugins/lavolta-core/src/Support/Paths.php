<?php

declare(strict_types=1);

namespace LaVolta\Support;

/**
 * The folders of the plugin: its own files, and a private storage for what it writes (logs, settings cache,
 * development mail, photo masters). In WordPress the storage is wp-content/lavolta-storage (outside the
 * plugin, so an update does not erase it); otherwise it is storage/ inside the plugin.
 */
final class Paths
{
    private const DENY = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n";

    private static ?string $storage = null;

    public static function plugin(string $file = ''): string
    {
        return self::join(dirname(__DIR__, 2), $file);
    }

    public static function useStorage(?string $directory): void
    {
        self::$storage = $directory === null ? null : rtrim($directory, '/\\');
    }

    public static function storage(string $file = ''): string
    {
        return self::join(self::$storage ?? self::plugin('storage'), $file);
    }

    /**
     * Creates the storage folder with its logs/ folder and denies web access to it. The .htaccess works on
     * Apache and LiteSpeed only: a server that ignores it must be configured to refuse the folder.
     *
     * @return bool false when something could not be written
     */
    public static function prepareStorage(): bool
    {
        $logs = self::storage('logs');
        if (!is_dir($logs) && !@mkdir($logs, 0775, true) && !is_dir($logs)) {
            return false;
        }
        $ok = true;
        foreach (['.htaccess' => self::DENY, 'index.php' => "<?php\n// Silence is golden.\n"] as $name => $contents) {
            $file = self::storage($name);
            if (!is_file($file) && @file_put_contents($file, $contents) === false) {
                $ok = false;
            }
        }
        return $ok;
    }

    private static function join(string $directory, string $file): string
    {
        return $file === '' ? $directory : $directory . '/' . $file;
    }
}
