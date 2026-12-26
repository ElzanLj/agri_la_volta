<?php

/*
 * Functions of the admin templates. e() encodes what is already encoded (unlike esc_html/esc_attr), so a text
 * that contains "&amp;" is not altered each time it is saved; links go through esc_url().
 */

declare(strict_types=1);

namespace LaVolta\Wp\Admin;

use LaVolta\Database\RowVersion;

defined('ABSPATH') || exit;

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Address of a page of the plugin, ready to print.
 *
 * @param array<string, int|string> $args
 */
function admin_link(string $page = '', array $args = []): string
{
    return esc_url(AdminUrl::page($page, $args));
}

function nonce_field(string $action, int $id = 0): string
{
    return '<input type="hidden" name="' . Page::NONCE_FIELD . '" value="' . e(wp_create_nonce(Page::nonceAction($action, $id))) . '">';
}

/** Hidden field with the version of the record the form was opened on (optimistic lock). */
function row_version_field(int $version): string
{
    return '<input type="hidden" name="' . RowVersion::FIELD . '" value="' . $version . '">';
}

/**
 * Error text for a form field, linked to the input through aria-describedby (see invalid_attrs).
 *
 * @param array<string, string> $errors
 */
function field_error(array $errors, string $field, string $id): string
{
    return isset($errors[$field]) ? '<p class="field-error" id="' . e($id) . '">' . e($errors[$field]) . '</p>' : '';
}

/** @param array<string, string> $errors */
function invalid_attrs(array $errors, string $field, string $id): string
{
    return isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="' . e($id) . '"' : '';
}

/**
 * Value of a form field after a failed submission, falling back to a default.
 *
 * @param array<string, mixed> $values
 */
function old(array $values, string $field, string $default = ''): string
{
    $value = $values[$field] ?? $default;
    return is_scalar($value) ? (string) $value : $default;
}
