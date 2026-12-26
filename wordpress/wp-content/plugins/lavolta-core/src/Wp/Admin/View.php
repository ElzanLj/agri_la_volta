<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin;

use LaVolta\Support\Paths;

/** The frame of every page of the plugin: title, messages, then the template from templates/admin/. */
final class View
{
    /** @param array<string, mixed> $data */
    public static function render(string $template, string $title, array $data = []): void
    {
        require_once __DIR__ . '/helpers.php';

        echo '<div class="wrap lavolta-admin"><h1>' . e($title) . '</h1><hr class="wp-header-end">';
        foreach (Flash::pull() as $message) {
            // Error (red), warning (the change WAS saved), anything else = done (green).
            $class = ['error' => 'alert alert-error', 'warning' => 'lv-notice'][$message['type']] ?? 'alert alert-ok';
            printf('<p class="%s" role="%s">%s</p>', e($class), $message['type'] === 'error' ? 'alert' : 'status', e($message['message']));
        }
        self::part($template, $data);
        echo '</div>';
    }

    /**
     * One template of templates/admin/, without the frame (also used by a template to include a shared piece).
     *
     * @param array<string, mixed> $data
     */
    public static function part(string $template, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        require Paths::plugin('templates/admin/' . $template . '.php');
    }
}
