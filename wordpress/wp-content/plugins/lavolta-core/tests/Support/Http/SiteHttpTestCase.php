<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support\Http;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Tests of the screens of the site (apartments, amenities): forms read from the pages and sent as a browser does.
 * The apartments, their texts and the catalogue go back to what they were after each test.
 */
abstract class SiteHttpTestCase extends BookingHttpTestCase
{
    protected const APARTMENTS = 'lavolta-appartamenti';
    protected const AMENITIES = 'lavolta-servizi';

    /** @var array<string, list<array<string, mixed>>> */
    private array $kept = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['apartments', 'apartment_translations', 'amenities', 'apartment_amenities'] as $table) {
            $this->kept[$table] = $this->db->query("SELECT * FROM {{{$table}}}")->fetchAll();
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->kept['apartments'] as $row) {
            $id = $row['id'];
            unset($row['id']);
            $set = implode(', ', array_map(static fn (string $c): string => "`$c` = ?", array_keys($row)));
            $this->db->prepare("UPDATE {{apartments}} SET $set WHERE id = ?")->execute([...array_values($row), $id]);
        }
        foreach (['apartment_amenities', 'apartment_translations', 'amenities'] as $table) {
            $this->db->exec("DELETE FROM {{{$table}}}");
        }
        foreach (['amenities', 'apartment_translations', 'apartment_amenities'] as $table) {
            foreach ($this->kept[$table] as $row) {
                $columns = '`' . implode('`, `', array_keys($row)) . '`';
                $marks = implode(', ', array_fill(0, count($row), '?'));
                $this->db->prepare("INSERT INTO {{{$table}}} ($columns) VALUES ($marks)")->execute(array_values($row));
            }
        }
        parent::tearDown();
    }

    /**
     * The fields a browser would send for the form with this lavolta_form: only ticked boxes, the chosen option of a
     * select, name[] as a list. $actionEnd picks one among the forms of the same kind, by the end of its address.
     *
     * @return array{action: string, fields: array<string, mixed>}
     */
    protected function browserForm(string $path, string $kind, string $actionEnd = ''): array
    {
        $response = $this->admin->get($path);
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $response->body);
        $xpath = new DOMXPath($document);
        foreach ($xpath->query("//form[.//input[@name='lavolta_form' and @value='$kind']]") as $form) {
            if (!str_ends_with($form->getAttribute('action'), $actionEnd)) {
                continue;
            }
            $fields = [];
            foreach ($xpath->query('.//input|.//textarea|.//select', $form) as $element) {
                /** @var DOMElement $element */
                $name = $element->getAttribute('name');
                if ($name === '' || ($element->getAttribute('type') === 'checkbox' && !$element->hasAttribute('checked'))) {
                    continue;
                }
                if ($element->nodeName === 'select') {
                    $option = $xpath->query('.//option[@selected]', $element)->item(0) ?? $xpath->query('.//option', $element)->item(0);
                    $value = $option instanceof DOMElement ? $option->getAttribute('value') : '';
                } else {
                    $value = $element->nodeName === 'textarea' ? $element->textContent : $element->getAttribute('value');
                }
                if (str_ends_with($name, '[]')) {
                    $fields[substr($name, 0, -2)][] = $value;
                } else {
                    $fields[$name] = $value;
                }
            }
            return ['action' => $form->getAttribute('action'), 'fields' => $fields];
        }
        self::fail("no form $kind on $path (status {$response->status})");
    }

    /** @return array{action: string, fields: array<string, mixed>} */
    protected function apartmentForm(string $slug = 'margherita'): array
    {
        return $this->browserForm(self::adminPath(self::APARTMENTS, '&id=' . $this->apartmentId($slug)), 'apartment_update');
    }

    /** @return array{action: string, fields: array<string, mixed>} "create" (null) or the screen of one amenity */
    protected function amenityForm(string $kind, ?int $id = null): array
    {
        $query = match ($kind) {
            'amenity_update' => "&id=$id",
            'amenity_delete' => "&id=$id&view=elimina",
            default => '',
        };
        // The buttons of the list: the one of the row of the amenity asked for.
        $row = in_array($kind, ['amenity_up', 'amenity_down'], true) ? "&id=$id" : '';
        return $this->browserForm(self::adminPath(self::AMENITIES, $query), $kind, $row);
    }

    /**
     * @param array{action: string, fields: array<string, mixed>} $form
     * @param array<string, mixed> $values over the fields; null removes one (a box left unticked)
     * @param array<string, string> $headers
     */
    protected function sendForm(array $form, array $values = [], array $headers = []): HttpResponse
    {
        $fields = array_filter($values + $form['fields'], static fn (mixed $v): bool => $v !== null);
        return $this->admin->post($form['action'], $fields, $headers);
    }

    protected function amenityId(string $name): int
    {
        return (int) $this->scalar('SELECT id FROM {{amenities}} WHERE name_it = ?', [$name]);
    }

    protected function assign(string $slug, int $amenityId): void
    {
        $this->db->prepare('INSERT INTO {{apartment_amenities}} (apartment_id, amenity_id) VALUES (?, ?)')->execute([$this->apartmentId($slug), $amenityId]);
    }
}
