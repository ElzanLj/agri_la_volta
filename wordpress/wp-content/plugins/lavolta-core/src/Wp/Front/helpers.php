<?php

/*
 * Functions of the public templates. Like those of the admin, e() encodes what is already encoded (never
 * esc_html: it would alter a text that contains "&amp;").
 */

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Site\Locale;
use LaVolta\Site\Routes;
use LaVolta\Site\Text;

defined('ABSPATH') || exit;

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** A fixed text in the language of the request (plain: the caller escapes it). @param array<string, string> $replace */
function t(string $key, array $replace = []): string
{
    return Text::get($key, Locale::current(), $replace);
}

/** Address of a page of the site, without the host. @param array<string, string> $params */
function lurl(string $key, array $params = [], ?string $locale = null): string
{
    return Routes::url($key, $locale ?? Locale::current(), $params);
}

/** Error message of one field, linked to it by invalid_attrs(). @param array<string, string> $errors */
function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<p class="field-error" id="err-' . e($field) . '">' . e($errors[$field]) . '</p>' : '';
}

/** @param array<string, string> $errors */
function invalid_attrs(array $errors, string $field): string
{
    return isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="err-' . e($field) . '"' : '';
}

/** A file of the theme under assets/; its modification time lets browsers keep it. */
function asset(string $path): string
{
    $path = 'assets/' . ltrim($path, '/');
    $file = get_theme_file_path($path);
    return wp_make_link_relative(get_theme_file_uri($path)) . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/**
 * The attributes of a link written by the owner: a page of the site keeps the base path of the installation, any
 * other address (https only, see SectionKinds::isLink) opens apart.
 */
function link_attrs(string $url): string
{
    return SectionKinds::isSitePath($url)
        ? ' href="' . e(\LaVolta\Support\Url::to($url)) . '"'
        : ' href="' . e($url) . '" target="_blank" rel="noopener noreferrer"';
}

/** A piece of the theme (template-parts/), with its own variables. @param array<string, mixed> $vars */
function part(string $name, array $vars = []): void
{
    $file = locate_template('template-parts/' . $name . '.php');
    if ($file === '') {
        return;
    }
    (static function (string $__file, array $__vars): void {
        extract($__vars, EXTR_SKIP);
        require $__file;
    })($file, $vars);
}
