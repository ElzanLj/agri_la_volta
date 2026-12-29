<?php

declare(strict_types=1);

namespace LaVolta\Wp\Media;

defined('ABSPATH') || exit;

/**
 * Closes the upload doors of WordPress: a file uploaded that way would keep its EXIF (with the GPS position) and
 * would have no description and no declaration of its origin. Photographs come in only from Sito > Foto, which
 * does not use these functions of WordPress.
 *
 * One exception: the ZIP of a plugin or of a theme, on the two screens of the administrator that upload them
 * (that is how lavolta-core and the theme are updated without FTP). Nothing else passes there either.
 */
final class UploadGate
{
    public static function register(): void
    {
        // Forms, async-upload and the REST API with multipart.
        add_filter('wp_handle_upload_prefilter', [self::class, 'refuse'], PHP_INT_MAX);
        // A raw REST body, "wp media import" and media_sideload_image().
        add_filter('wp_handle_sideload_prefilter', [self::class, 'refuse'], PHP_INT_MAX);
        add_filter('upload_mimes', [self::class, 'mimes'], PHP_INT_MAX);
    }

    /**
     * @param array<string, mixed> $file the entry of $_FILES
     * @return array<string, mixed>
     */
    public static function refuse(array $file): array
    {
        if (self::isPackage($file)) {
            return $file;
        }
        $file['error'] = __('Carica le foto da Sito › Foto', 'lavolta');
        return $file;
    }

    /**
     * A ZIP sent by the upload form of a plugin or of a theme (wp-admin/update.php), by somebody who may install it.
     * WordPress checks the nonce of that form itself, before the file is looked at.
     *
     * @param array<string, mixed> $file
     */
    private static function isPackage(array $file): bool
    {
        $capability = ['upload-plugin' => 'upload_plugins', 'upload-theme' => 'upload_themes'];
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only compared with two fixed words
        $action = isset($_GET['action']) && is_string($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : '';
        return is_admin()
            && ($GLOBALS['pagenow'] ?? '') === 'update.php'
            && isset($capability[$action])
            && current_user_can($capability[$action])
            && str_ends_with(strtolower((string) ($file['name'] ?? '')), '.zip')
            // By its content too: a photograph with its name changed stays out.
            && is_readable((string) ($file['tmp_name'] ?? ''))
            && file_get_contents((string) $file['tmp_name'], false, null, 0, 4) === "PK\x03\x04";
    }

    /** @return array<string, string> only the formats of the photo library */
    public static function mimes(): array
    {
        return ['jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    }
}
