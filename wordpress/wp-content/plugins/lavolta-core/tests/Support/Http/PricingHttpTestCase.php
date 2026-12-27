<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support\Http;

use LaVolta\Service\PricingConfigService;
use LaVolta\Tests\Support\PricingFixtures as F;

/**
 * Tests of the price list screen: forms read from the pages and sent as a browser does. The test site starts and ends
 * without rates and rules. All prices are FICTITIOUS.
 */
abstract class PricingHttpTestCase extends BookingHttpTestCase
{
    protected const LIST = 'lavolta-listino';

    protected PricingConfigService $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->exec('DELETE FROM {{pricing_rules}}');
        $this->config = new PricingConfigService($this->db);
    }

    protected function tearDown(): void
    {
        $this->db->exec('DELETE FROM {{pricing_rules}}');
        parent::tearDown();
    }

    protected function makeRate(string $label = '[TEST] Estate', string $start = '2027-06-01', string $end = '2027-09-01', int $cents = 12000, string $slug = 'margherita'): int
    {
        return $this->config->createRate(F::rateInput($this->apartmentId($slug), $label, $start, $end, $cents));
    }

    protected function makeRule(string $label = '[TEST] Regola', ?int $apartmentId = null): int
    {
        return $this->config->createRule(F::ruleInput('adult', 'per_night', 1500, 0, $apartmentId, $label));
    }

    /** The form of a new rate (null) or of a rate being edited. */
    protected function rateForm(?int $id = null): Form
    {
        $query = $id === null ? '&view=nuova-tariffa&appartamento=' . $this->apartmentId() : "&view=tariffa&id=$id";
        return $this->form($this->admin, self::adminPath(self::LIST, $query), 'lavolta_form', $id === null ? 'rate_create' : 'rate_update');
    }

    protected function ruleForm(?int $id = null): Form
    {
        $query = $id === null ? '&view=nuova-regola&appartamento=' . $this->apartmentId() : "&view=regola&id=$id";
        return $this->form($this->admin, self::adminPath(self::LIST, $query), 'lavolta_form', $id === null ? 'rule_create' : 'rule_update');
    }

    /** The "Elimina" form of the list: rate_delete or rule_delete (the first one of the page). */
    protected function deleteForm(string $kind): Form
    {
        return $this->form($this->admin, self::adminPath(self::LIST, '&appartamento=' . $this->apartmentId()), 'lavolta_form', $kind);
    }

    /** The copy form of an apartment, with no box ticked (a browser does not send an unticked box). */
    protected function copyForm(string $slug = 'margherita'): Form
    {
        return $this->form($this->admin, self::adminPath(self::LIST, '&appartamento=' . $this->apartmentId($slug)), 'lavolta_form', 'rates_copy');
    }

    /** @param array<string, mixed> $values */
    protected function copy(Form $form, array $values): HttpResponse
    {
        $fields = $form->fields;
        unset($fields['rates[]'], $fields['to[]']);
        return $this->admin->post($form->action, $values + $fields);
    }

    /** @param array<string, string> $values over a valid new rate */
    protected function createRate(array $values = []): HttpResponse
    {
        return $this->send($this->rateForm(), $values + [
            'apartment_id' => (string) $this->apartmentId(), 'label_it' => '[TEST] Bassa', 'start_date' => '2027-06-01',
            'end_date' => '2027-07-01', 'nightly_rate' => '10', 'min_nights' => '', 'is_active' => '1',
        ]);
    }

    /** @param array<string, string> $values over a valid new rule for every apartment */
    protected function createRule(array $values = []): HttpResponse
    {
        return $this->send($this->ruleForm(), $values + [
            'apartment_id' => '', 'applies_to' => 'adult', 'charge_basis' => 'per_night', 'free_units' => '2', 'amount' => '5',
            'label_it' => '[TEST] Adulto extra', 'sort_order' => '0', 'is_active' => '1',
        ]);
    }

    /** @param array<string, string> $values over what the edit form of the rule holds */
    protected function updateRule(Form $form, array $values = []): HttpResponse
    {
        return $this->send($form, $values + ['apartment_id' => '', 'applies_to' => 'adult', 'charge_basis' => 'per_night']);
    }
}
