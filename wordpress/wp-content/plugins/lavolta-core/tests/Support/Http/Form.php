<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support\Http;

use DOMDocument;
use DOMElement;
use DOMXPath;

/** A form read from a page as a browser would: its address and the fields with their values. */
final class Form
{
    /** @param array<string, string> $fields */
    private function __construct(public readonly string $action, public readonly array $fields)
    {
    }

    /** The first form that has a field with this name (and, when given, this value). */
    public static function find(string $html, string $field, ?string $value = null): ?self
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $html);
        $xpath = new DOMXPath($document);
        foreach ($xpath->query('//form') as $form) {
            $fields = [];
            foreach ($xpath->query('.//input|.//textarea|.//select', $form) as $element) {
                /** @var DOMElement $element */
                $name = $element->getAttribute('name');
                if ($name === '' || in_array($element->getAttribute('type'), ['submit', 'button'], true)) {
                    continue;
                }
                if ($element->nodeName === 'select') {
                    // As a browser: the selected option, else the first one.
                    $option = $xpath->query('.//option[@selected]', $element)->item(0) ?? $xpath->query('.//option', $element)->item(0);
                    $fields[$name] = $option instanceof DOMElement ? ($option->hasAttribute('value') ? $option->getAttribute('value') : $option->textContent) : '';
                    continue;
                }
                $fields[$name] = $element->nodeName === 'textarea' ? $element->textContent : $element->getAttribute('value');
            }
            if (array_key_exists($field, $fields) && ($value === null || $fields[$field] === $value)) {
                return new self($form->getAttribute('action'), $fields);
            }
        }
        return null;
    }
}
