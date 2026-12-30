<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use DOMDocument;
use DOMElement;
use DOMXPath;
use LaVolta\Site\SiteSettings;
use LaVolta\Tests\Support\Http\SettingsHttpTestCase;

/**
 * Fase WP 9, block D: the forms of the panel say what each field is for. Every control has a label, every
 * explanation is linked to its control (also when an error is shown), the long forms are ONE form with an index of
 * its parts and a save bar with one main button. Nothing is saved by these tests except the booking edited below.
 */
final class FormsClarityTest extends SettingsHttpTestCase
{
    private const PRICING = 'lavolta-listino';
    private const BLOCKS = 'lavolta-blocchi';

    /** The forms that save, by page: [path, value of lavolta_form, long form with index and save bar]. */
    private function forms(): array
    {
        $apartment = $this->apartmentId();
        $booking = $this->book('2027-06-10', '2027-06-14');
        $forms = [
            'new booking' => [self::adminPath(self::BOOKINGS, '&view=nuova'), 'create', true],
            'booking edit' => [self::adminPath(self::BOOKINGS, "&id=$booking&view=modifica"), 'update', true],
            'apartment' => [self::adminPath(self::APARTMENTS, "&id=$apartment"), 'apartment_update', true],
            'settings' => [self::adminPath(self::SETTINGS), 'settings_save', true],
            'new rate' => [self::adminPath(self::PRICING, "&view=nuova-tariffa&appartamento=$apartment"), 'rate_create', false],
            'new rule' => [self::adminPath(self::PRICING, "&view=nuova-regola&appartamento=$apartment"), 'rule_create', true],
            'closed dates' => [self::adminPath(self::BLOCKS), 'create', false],
            'new amenity' => [self::adminPath(self::AMENITIES), 'amenity_create', false],
        ];
        $amenity = (int) $this->scalar('SELECT id FROM {{amenities}} ORDER BY id LIMIT 1');
        if ($amenity > 0) {
            $forms['amenity'] = [self::adminPath(self::AMENITIES, "&id=$amenity"), 'amenity_update', false];
        }
        return $forms;
    }

    private static function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $html);
        return new DOMXPath($document);
    }

    private static function saveForm(DOMXPath $xpath, string $kind): DOMElement
    {
        $forms = $xpath->query("//form[@method='post'][.//input[@name='lavolta_form' and @value='$kind']]");
        self::assertSame(1, $forms->length, "one form $kind");
        return $forms->item(0);
    }

    /** @return list<DOMElement> the controls a person fills in */
    private static function controls(DOMXPath $xpath, DOMElement $form): array
    {
        $controls = [];
        foreach ($xpath->query('.//input|.//select|.//textarea', $form) as $element) {
            /** @var DOMElement $element */
            if ($element->getAttribute('name') !== '' && !in_array($element->getAttribute('type'), ['hidden', 'submit', 'button'], true)) {
                $controls[] = $element;
            }
        }
        return $controls;
    }

    /** Every id named by aria-describedby exists in the page. */
    private static function assertDescriptionsExist(DOMXPath $xpath, DOMElement $control, string $where): void
    {
        foreach (preg_split('/\s+/', trim($control->getAttribute('aria-describedby')), -1, PREG_SPLIT_NO_EMPTY) as $id) {
            self::assertSame(1, $xpath->query("//*[@id='$id']")->length, "$where: #$id named by {$control->getAttribute('name')} exists once");
        }
    }

    public function testEveryControlHasALabelAndEveryExplanationIsLinked(): void
    {
        foreach ($this->forms() as $name => [$path, $kind]) {
            $response = $this->admin->get($path);
            self::assertSame(200, $response->status, $name);
            $xpath = self::xpath($response->body);
            $form = self::saveForm($xpath, $kind);
            $controls = self::controls($xpath, $form);
            self::assertNotSame([], $controls, $name);
            $described = [];
            foreach ($controls as $control) {
                $field = $control->getAttribute('name');
                $id = $control->getAttribute('id');
                self::assertNotSame('', $id, "$name: $field has an id");
                self::assertSame(1, $xpath->query("//label[@for='$id']")->length, "$name: $field has one label");
                self::assertDescriptionsExist($xpath, $control, $name);
                foreach (preg_split('/\s+/', $control->getAttribute('aria-describedby'), -1, PREG_SPLIT_NO_EMPTY) as $ref) {
                    $described[$ref] = true;
                }
            }
            // An explanation inside a field is read with its control.
            foreach ($xpath->query(".//div[contains(concat(' ', @class, ' '), ' field ')]/p[contains(concat(' ', @class, ' '), ' hint ')][@id]", $form) as $hint) {
                /** @var DOMElement $hint */
                self::assertArrayHasKey($hint->getAttribute('id'), $described, "$name: the explanation #{$hint->getAttribute('id')} is linked to its field");
            }
            // No asterisks: optional fields say «(facoltativo)».
            foreach ($xpath->query('.//label', $form) as $label) {
                self::assertStringNotContainsString('*', $label->textContent, "$name: no asterisk in «{$label->textContent}»");
            }
        }
    }

    public function testTheLongFormsHaveAnIndexAndOneSaveBarWithOneMainButton(): void
    {
        foreach ($this->forms() as $name => [$path, $kind, $long]) {
            if (!$long) {
                continue;
            }
            $xpath = self::xpath($this->admin->get($path)->body);
            $form = self::saveForm($xpath, $kind);
            $bars = $xpath->query(".//*[contains(concat(' ', @class, ' '), ' a-savebar ')]", $form);
            self::assertSame(1, $bars->length, "$name: one save bar, inside the form");
            $buttons = $xpath->query('.//button', $bars->item(0));
            self::assertSame(1, $buttons->length, "$name: one button in the save bar");
            $class = ' ' . $buttons->item(0)->getAttribute('class') . ' ';
            self::assertStringContainsString(' button ', $class, $name);
            self::assertStringNotContainsString('button-secondary', $class, "$name: the main button");
            self::assertStringNotContainsString('button-danger', $class, "$name: nothing destructive in the bar");
            self::assertSame('submit', $buttons->item(0)->getAttribute('type'), $name);

            $links = $xpath->query("//nav[contains(concat(' ', @class, ' '), ' a-toc ')]//a");
            self::assertGreaterThanOrEqual(3, $links->length, "$name: an index of the parts");
            foreach ($links as $link) {
                $target = substr($link->getAttribute('href'), 1);
                self::assertSame(1, $xpath->query("//*[@id='$target']")->length, "$name: the index points to #$target");
            }
        }
    }

    public function testTheApartmentAndTheSettingsAreSavedByOneFormOnly(): void
    {
        // The service replaces every field: a part saved on its own would empty the others (progetto §0.3).
        $xpath = self::xpath($this->admin->get(self::adminPath(self::APARTMENTS, '&id=' . $this->apartmentId()))->body);
        $form = self::saveForm($xpath, 'apartment_update');
        $names = [];
        foreach (self::controls($xpath, $form) as $control) {
            $names[$control->getAttribute('name')] = true;
        }
        $expected = ['name', 'sort_order', 'is_active', 'accepts_online_requests', 'management_mode', 'managing_agency', 'max_guests',
            'min_guests_enabled', 'min_guests', 'max_children', 'max_pets', 'bedrooms', 'beds', 'floor', 'step_free', 'check_in_from',
            'check_in_until', 'check_out_until', 'indicative_price'];
        foreach (['it', 'en'] as $locale) {
            foreach (['short_description', 'description', 'rules', 'amenities', 'meta_title', 'meta_description'] as $text) {
                $expected[] = "{$text}_{$locale}";
            }
        }
        foreach ($expected as $field) {
            self::assertArrayHasKey($field, $names, "$field is in the one form of the apartment");
        }
        foreach ($xpath->query('//form') as $other) {
            if ($other !== $form) {
                foreach ($expected as $field) {
                    self::assertSame(0, $xpath->query(".//*[@name='$field']", $other)->length, "$field only in the form that saves the apartment");
                }
            }
        }

        $xpath = self::xpath($this->admin->get(self::adminPath(self::SETTINGS))->body);
        $form = self::saveForm($xpath, 'settings_save');
        self::assertSame(1, $xpath->query("//*[contains(concat(' ', @class, ' '), ' lavolta-admin ')]//form[@method='post']")->length, 'one form on the settings page');
        foreach (SiteSettings::FIELDS as $field) {
            self::assertSame(1, $xpath->query(".//*[@name='$field']", $form)->length, "$field is in the form of the settings");
        }
    }

    public function testExplanationsStayLinkedWhenAnErrorIsShown(): void
    {
        $before = $this->snapshot();
        $responses = [
            'settings' => [$this->submitSettings(['email' => 'non-una-email', 'vat_number' => '123']), ['f-email' => 'email', 'f-vat_number' => 'vat_number']],
            'apartment' => [$this->sendForm($this->apartmentForm(), ['max_guests' => '4', 'max_children' => '6']), ['f-max_children' => 'max_children']],
            'new booking' => [$this->createFromForm(['origin' => 'website', 'email' => 'non-una-email']), ['origin' => 'origin', 'email' => 'email']],
            'new rate' => [$this->send($this->form($this->admin, self::adminPath(self::PRICING, '&view=nuova-tariffa&appartamento=' . $this->apartmentId()), 'lavolta_form', 'rate_create'), [
                'apartment_id' => (string) $this->apartmentId(), 'label_it' => '[TEST] Prova', 'start_date' => '2027-06-01', 'end_date' => '2027-07-01', 'nightly_rate' => 'abc',
            ]), ['nightly_rate' => 'nightly_rate']],
            'closed dates' => [$this->send($this->form($this->admin, self::adminPath(self::BLOCKS), 'lavolta_form', 'create'), [
                'apartment_id' => (string) $this->apartmentId(), 'start_date' => '2027-06-15', 'end_date' => '2027-06-10',
            ]), ['end_date' => 'end_date']],
        ];
        foreach ($responses as $name => [$response, $fields]) {
            self::assertSame(422, $response->status, $name);
            $xpath = self::xpath($response->body);
            foreach ($fields as $id => $field) {
                $control = $xpath->query("//*[@id='$id']")->item(0);
                self::assertInstanceOf(DOMElement::class, $control, "$name: #$id");
                self::assertSame('true', $control->getAttribute('aria-invalid'), "$name: $field is marked");
                $refs = preg_split('/\s+/', $control->getAttribute('aria-describedby'), -1, PREG_SPLIT_NO_EMPTY);
                self::assertContains("err-$field", $refs, "$name: the error of $field is read");
                self::assertCount(2, $refs, "$name: the explanation of $field is still read with the error");
                self::assertDescriptionsExist($xpath, $control, $name);
                // The summary at the top links to the field.
                self::assertSame(1, $xpath->query("//*[@id='errori']//a[@href='#$id']")->length, "$name: the summary links to $field");
            }
        }
        $this->assertDatabaseUnchanged($before, 'a refused form saves nothing');
    }
}
