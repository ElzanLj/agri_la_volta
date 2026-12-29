<?php

declare(strict_types=1);

namespace LaVolta\Wp\Media;

use LaVolta\Media\MediaPaths;

defined('ABSPATH') || exit;

/**
 * The .htaccess of uploads/lavolta, the public folder of the photographs: images only, so anything that could run
 * as a script (or an SVG) is refused and the folder is not listed. It works on Apache and LiteSpeed; a server that
 * ignores .htaccess must be configured in the same way. No PHP directives: they answer 500 under PHP-FPM.
 */
final class UploadsHtaccess
{
    public const CONTENTS = <<<'HTACCESS'
# Photographs and videos of La Volta. Only those live here; nothing in this folder may ever run as a script.
Options -ExecCGI -Indexes

# The videos of the site.
<IfModule mod_mime.c>
    AddType video/mp4 .mp4
</IfModule>

<FilesMatch "(?i)\.(php\d?|phtml|pht|phps|phar|cgi|pl|py|sh|js|htm|html|xhtml|svg|svgz)(\.|$)">
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
    <IfModule !mod_authz_core.c>
        Order allow,deny
        Deny from all
    </IfModule>
</FilesMatch>

<IfModule mod_headers.c>
    Header set X-Content-Type-Options "nosniff"
</IfModule>

HTACCESS;

    public static function path(): string
    {
        return MediaPaths::publicRoot() . '/.htaccess';
    }

    public static function isCurrent(): bool
    {
        $file = self::path();
        // Line endings aside: a checkout or an FTP transfer may change them.
        return is_file($file) && str_replace("\r\n", "\n", (string) file_get_contents($file)) === str_replace("\r\n", "\n", self::CONTENTS);
    }

    /** Writes the file when it is missing or different. @return bool false when it could not be written */
    public static function ensure(): bool
    {
        if (self::isCurrent()) {
            return true;
        }
        $directory = MediaPaths::publicRoot();
        if (!is_dir($directory) && !wp_mkdir_p($directory)) {
            return false;
        }
        return @file_put_contents(self::path(), str_replace("\r\n", "\n", self::CONTENTS)) !== false;
    }
}
