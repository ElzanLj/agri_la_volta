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
 * Error text for a form field, linked to the input through aria-describedby (see field_attrs).
 *
 * @param array<string, string> $errors
 */
function field_error(array $errors, string $field, string $id): string
{
    return isset($errors[$field]) ? '<p class="field-error" id="' . e($id) . '">' . e($errors[$field]) . '</p>' : '';
}

/**
 * Attributes of a form control that has an explanation ($hintId, printed by field_hint) and may have an error ($errorId,
 * printed by field_error): aria-describedby names both, so the explanation is still read when the error appears.
 *
 * @param array<string, string> $errors
 */
function field_attrs(array $errors, string $field, string $errorId, ?string $hintId = null): string
{
    $invalid = isset($errors[$field]);
    $describedBy = trim(($hintId ?? '') . ($invalid ? ' ' . $errorId : ''));
    return ($invalid ? ' aria-invalid="true"' : '') . ($describedBy !== '' ? ' aria-describedby="' . e($describedBy) . '"' : '');
}

/** A control with an error and no explanation. @param array<string, string> $errors */
function invalid_attrs(array $errors, string $field, string $id): string
{
    return field_attrs($errors, $field, $id);
}

/**
 * What a field is for, under its label and before the control, with an optional example on a line of its own. The
 * control points to it with field_attrs(..., $id).
 */
function field_hint(string $id, string $text, string $example = ''): string
{
    return '<p class="hint" id="' . e($id) . '">' . e($text)
        . ($example !== '' ? '<span class="a-example">' . e(sprintf(__('Esempio: %s', 'lavolta'), $example)) . '</span>' : '')
        . '</p>';
}

/** «(facoltativo)» after the label of a field that may stay empty; required fields have no mark. */
function optional_mark(): string
{
    return ' <span class="a-opt">' . e(__('(facoltativo)', 'lavolta')) . '</span>';
}

/**
 * One text field of the admin, always in the same order: label (with «(facoltativo)»), explanation and example, control,
 * error. The id of the control is $prefix . $name, the explanation is "hint-$name", the error "err-$name".
 *
 * Options: type (text), attrs (raw attributes written by the template, never data), hint, example, optional (false),
 * rows (a textarea when > 0), default (value when nothing was posted), prefix ("f-").
 *
 * @param array<string, mixed> $values
 * @param array<string, string> $errors
 * @param array{type?: string, attrs?: string, hint?: string, example?: string, optional?: bool, rows?: int, default?: string, prefix?: string} $o
 */
function text_field(array $values, array $errors, string $name, string $label, array $o = []): string
{
    $id = ($o['prefix'] ?? 'f-') . $name;
    $hint = $o['hint'] ?? '';
    $hintId = $hint !== '' ? 'hint-' . $name : null;
    $value = old($values, $name, $o['default'] ?? '');
    $attrs = ($o['attrs'] ?? '') !== '' ? ' ' . $o['attrs'] : '';
    $attrs .= field_attrs($errors, $name, 'err-' . $name, $hintId);
    $control = ($o['rows'] ?? 0) > 0
        ? '<textarea id="' . e($id) . '" name="' . e($name) . '" rows="' . (int) $o['rows'] . '"' . $attrs . '>' . e($value) . '</textarea>'
        : '<input type="' . e($o['type'] ?? 'text') . '" id="' . e($id) . '" name="' . e($name) . '" value="' . e($value) . '"' . $attrs . '>';
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . (($o['optional'] ?? false) ? optional_mark() : '') . '</label>'
        . ($hintId !== null ? field_hint($hintId, $hint, $o['example'] ?? '') : '')
        . $control . field_error($errors, $name, 'err-' . $name) . '</div>';
}

/**
 * Summary of the errors at the top of a form, each linked to its field. $prefix is the prefix of the ids of the
 * controls; $anchors maps an error key to another id (or to null, to leave out a key that repeats another one).
 *
 * @param array<string, string> $errors
 * @param array<string, ?string> $anchors
 */
function error_summary(array $errors, string $prefix = 'f-', array $anchors = []): string
{
    $items = [];
    foreach ($errors as $field => $message) {
        $target = array_key_exists($field, $anchors) ? $anchors[$field] : $prefix . $field;
        if ($target !== null) {
            $items[] = '<li><a href="#' . e($target) . '">' . e($message) . '</a></li>';
        }
    }
    if ($items === []) {
        return '';
    }
    $count = count($items);
    return '<div class="alert alert-error" role="alert" id="errori"><p><strong>'
        . e(sprintf(_n('Non salvato: %d campo da correggere.', 'Non salvato: %d campi da correggere.', $count, 'lavolta'), $count))
        . '</strong></p><ul>' . implode('', $items) . '</ul></div>';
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
