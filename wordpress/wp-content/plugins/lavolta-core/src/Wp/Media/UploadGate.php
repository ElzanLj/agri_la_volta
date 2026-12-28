<?php

declare(strict_types=1);

namespace LaVolta\Wp\Media;

defined('ABSPATH') || exit;

/**
 * Closes the upload doors of WordPress: a file uploaded that way would keep its EXIF (with the GPS position) and
 * would have no description and no declaration of its origin. Photographs come in only from Sito > Foto, which
 * does not use these functions of WordPress.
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
        $file['error'] = __('Carica le foto da Sito › Foto', 'lavolta');
        return $file;
    }

    /** @return array<string, string> only the formats of the photo library */
    public static function mimes(): array
    {
        return ['jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    }
}
