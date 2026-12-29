<?php

declare(strict_types=1);

namespace LaVolta\Wp\Media;

use LaVolta\Media\MediaLimits;
use LaVolta\Media\Mp4Inspector;
use LaVolta\Wp\Front\Pages;
use LaVolta\Wp\Plugin;

defined('ABSPATH') || exit;

/** The videos of the home page: which meta of the page hold them and how large one may be. */
final class HomeVideos
{
    public const META_BACKGROUND = '_lavolta_video_bg';
    public const META_FULL = '_lavolta_video_full';

    /** @return list<string> the pages that show a video */
    public static function usages(int $id): array
    {
        $usages = [];
        $ids = Pages::ids();
        foreach (['it' => 'Home (italiano)', 'en' => 'Home (inglese)'] as $locale => $label) {
            $page = $ids['home|' . $locale] ?? 0;
            foreach ([self::META_BACKGROUND, self::META_FULL] as $meta) {
                if ($page > 0 && (int) get_post_meta($page, $meta, true) === $id) {
                    $usages[] = $label;
                    break;
                }
            }
        }
        return $usages;
    }

    /** LAVOLTA_VIDEO_MAX_MB (10 by default), never above what the server lets through. */
    public static function maxBytes(): int
    {
        $limit = max(1, Plugin::app()->config->int('LAVOLTA_VIDEO_MAX_MB', Mp4Inspector::DEFAULT_MAX_MB)) * 1024 * 1024;
        foreach (['upload_max_filesize', 'post_max_size'] as $name) {
            $server = MediaLimits::iniBytes((string) ini_get($name));
            if ($server > 0) {
                $limit = min($limit, $server - 64 * 1024);
            }
        }
        return max(0, $limit);
    }
}
