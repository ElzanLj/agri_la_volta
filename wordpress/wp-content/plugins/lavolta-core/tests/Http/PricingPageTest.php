<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Support\BusinessDay;
use LaVolta\Tests\Support\Http\Form;
use LaVolta\Tests\Support\Http\PricingHttpTestCase;

/**
 * The price list screen (lavolta-listino). Ported from AdminActionsTest, RulesAndPricesHttpTest and
 * BookingToolsHttpTest of the old site.
 */
final class PricingPageTest extends PricingHttpTestCase
{
    public function testPriceListEditingChangesRealPricesWithoutTouchingCode(): void
    {
        $create = $this->createRate(['label_en' => '[TEST] Low', 'min_nights' => '2']);
        self::assertSame(303, $create->status);
        $rateId = (int) $this->scalar('SELECT id FROM {{seasonal_rates}}');
        self::assertSame(1000, (int) $this->scalar('SELECT nightly_rate_cents FROM {{seasonal_rates}} WHERE id = ?', [$rateId]));
        self::assertSame(1, $this->audit('seasonal_rate', 'created'));
        $list = $this->follow($create)->body;
        self::assertStringContainsString('Tariffa creata.', $list);
        self::assertStringContainsString('[TEST] Bassa', $list);
        self::assertStringContainsString('2 notti', $list);

        // An overlapping period is refused with a readable message.
        $overlap = $this->createRate(['label_it' => '[TEST] Doppia', 'start_date' => '2027-06-15', 'end_date' => '2027-07-15', 'nightly_rate' => '20']);
        self::assertSame(422, $overlap->status);
        self::assertStringContainsString('Si sovrappone a un altro periodo attivo', $overlap->body);
        self::assertStringContainsString('value="[TEST] Doppia"', $overlap->body);
        self::assertSame(1, $this->countRows('seasonal_rates'));

        // A global rule: 2 adults included, each extra adult 5 euros per night (fictitious).
        $rule = $this->createRule();
        self::assertSame(303, $rule->status);
        $ruleId = (int) $this->scalar('SELECT id FROM {{pricing_rules}}');
        self::assertNull($this->scalar('SELECT apartment_id FROM {{pricing_rules}} WHERE id = ?', [$ruleId]));

        // The request is priced from what the admin entered: 3 nights x 10 + 1 extra adult x 5 x 3 nights.
        $request = $this->makeRequest('2027-06-10', '2027-06-13', ['adults' => 3]);
        $quoted = fn (): int => (int) $this->scalar('SELECT quoted_total_cents FROM {{booking_requests}} WHERE id = ?', [$request['id']]);
        self::assertSame(3000 + 1500, $quoted());

        // Editing the price changes new quotes; the old one stays frozen.
        $edit = $this->rateForm($rateId);
        self::assertSame('10,00', $edit->fields['nightly_rate']);
        self::assertSame('1', $edit->fields['_version'], 'the form carries the version it was opened on');
        $update = $this->send($edit, ['label_en' => '', 'nightly_rate' => '12,50', 'min_nights' => '', 'is_active' => '1']);
        self::assertSame(303, $update->status);
        self::assertStringContainsString('Tariffa aggiornata.', $this->follow($update)->body);
        self::assertSame(1250, (int) $this->scalar('SELECT nightly_rate_cents FROM {{seasonal_rates}} WHERE id = ?', [$rateId]));
        self::assertSame(4500, $quoted());
        $audit = $this->row("SELECT * FROM {{audit_log}} WHERE entity_type = 'seasonal_rate' AND action = 'updated'");
        self::assertSame(1000, json_decode($audit['old_values'], true)['nightly_rate_cents']);
        self::assertSame(1250, json_decode($audit['new_values'], true)['nightly_rate_cents']);

        // The minimum stay removed by the edit is gone too: a 1-night request now works.
        self::assertGreaterThan(0, $this->makeRequest('2027-06-20', '2027-06-21')['id']);

        // Rule edit and delete.
        $this->updateRule($this->ruleForm($ruleId), ['amount' => '7,5', 'is_active' => '1']);
        self::assertSame(750, (int) $this->scalar('SELECT amount_cents FROM {{pricing_rules}} WHERE id = ?', [$ruleId]));
        $deleted = $this->send($this->deleteForm('rule_delete'));
        self::assertSame(303, $deleted->status);
        self::assertStringContainsString('Regola eliminata.', $this->follow($deleted)->body);
        self::assertSame(0, $this->countRows('pricing_rules'));

        // Delete the rate: new requests become "price to be confirmed".
        $deleted = $this->send($this->deleteForm('rate_delete'));
        self::assertSame(303, $deleted->status);
        self::assertStringContainsString('Tariffa eliminata.', $this->follow($deleted)->body);
        $unpriced = $this->makeRequest('2027-06-25', '2027-06-27');
        self::assertNull($this->scalar('SELECT quoted_total_cents FROM {{booking_requests}} WHERE id = ?', [$unpriced['id']]));
        self::assertSame(1, $this->audit('seasonal_rate', 'deleted'));
        self::assertSame(1, $this->audit('pricing_rule', 'deleted'));
    }

    public function testPriceListPageShowsDatesWithoutARateAndRulesOfTheApartment(): void
    {
        $today = BusinessDay::today();
        $horizon = (new \DateTimeImmutable($today, new \DateTimeZone('UTC')))->modify('+12 months');
        $all = $this->page(self::LIST)->body;
        self::assertStringContainsString('Date senza tariffa (prossimi 12 mesi)', $all);
        self::assertStringContainsString('dal ' . (new \DateTimeImmutable($today))->format('d/m/Y') . ' al ' . $horizon->format('d/m/Y') . ' (escluso)', $all);

        $this->createRate(['label_it' => '[TEST] Una', 'end_date' => '2027-06-10']);
        $this->createRule(['apartment_id' => (string) $this->apartmentId(), 'applies_to' => 'stay', 'charge_basis' => 'per_stay', 'free_units' => '0', 'amount' => '30', 'label_it' => '[TEST] Pulizia']);
        $this->createRule(['apartment_id' => (string) $this->apartmentId('rosa'), 'applies_to' => 'stay', 'charge_basis' => 'per_stay', 'free_units' => '0', 'amount' => '99', 'label_it' => '[TEST] Solo Rosa']);

        $page = $this->page(self::LIST, '&appartamento=' . $this->apartmentId())->body;
        self::assertStringContainsString('[TEST] Una', $page);
        self::assertStringContainsString('[TEST] Pulizia', $page);
        self::assertStringNotContainsString('[TEST] Solo Rosa', $page, 'rules of other apartments are not mixed in');
        self::assertStringContainsString('€ 30,00', $page);

        $empty = $this->page(self::LIST, '&appartamento=' . $this->apartmentId('viola'))->body;
        self::assertStringContainsString('Nessuna tariffa', $empty);
    }

    public function testPriceListValidationAndMissingItems(): void
    {
        $rateForm = $this->rateForm();
        $ruleForm = $this->ruleForm();
        $before = $this->snapshot();

        $bad = $this->send($rateForm, ['apartment_id' => (string) $this->apartmentId(), 'label_it' => '', 'start_date' => '2027-06-10', 'end_date' => '2027-06-01', 'nightly_rate' => 'abc', 'min_nights' => '99', 'is_active' => '1']);
        self::assertSame(422, $bad->status);
        foreach (['Etichetta non valida', 'La data finale deve essere successiva', 'Importo non valido', 'Soggiorno minimo non valido', 'id="err-nightly_rate"'] as $message) {
            self::assertStringContainsString($message, $bad->body);
        }
        self::assertStringContainsString('value="abc"', $bad->body);

        $badRule = $this->send($ruleForm, ['apartment_id' => '', 'applies_to' => 'goat', 'charge_basis' => 'weekly', 'free_units' => '99', 'amount' => '-1', 'label_it' => '']);
        self::assertSame(422, $badRule->status);
        self::assertStringContainsString('Tipo di voce non valido', $badRule->body);
        self::assertStringContainsString('id="err-amount"', $badRule->body);

        foreach (['999999', 'abc', '-1'] as $apartment) {
            $unknown = $this->send($rateForm, ['apartment_id' => $apartment, 'label_it' => '[TEST]', 'start_date' => '2027-06-01', 'end_date' => '2027-07-01', 'nightly_rate' => '10']);
            self::assertSame(422, $unknown->status, "apartment $apartment");
            self::assertStringContainsString('id="err-apartment_id"', $unknown->body);
        }
        $this->assertDatabaseUnchanged($before, 'invalid price data must not be stored');

        foreach (['&view=tariffa&id=999999', '&view=regola&id=999999', '&view=tariffa&id=00', '&view=tariffa', '&view=altro', '&id=1'] as $query) {
            $response = $this->page(self::LIST, $query);
            self::assertSame(404, $response->status, $query);
            self::assertStringContainsString('Pagina non trovata', $response->body);
        }
    }

    public function testAFormOfARecordDeletedMeanwhileIs404(): void
    {
        $rate = $this->makeRate();
        $rule = $this->makeRule();
        $forms = ['rate update' => $this->rateForm($rate), 'rate delete' => $this->deleteForm('rate_delete'), 'rule update' => $this->ruleForm($rule), 'rule delete' => $this->deleteForm('rule_delete')];
        $this->config->deleteRate($rate);
        $this->config->deleteRule($rule);

        foreach ($forms as $name => $form) {
            self::assertSame(404, $this->send($form)->status, $name);
        }
    }

    public function testAnUnknownApartmentShowsTheFirstOne(): void
    {
        $first = (string) $this->scalar('SELECT name FROM {{apartments}} ORDER BY sort_order, id LIMIT 1');
        foreach (['', '&appartamento=999999', '&appartamento=abc', '&appartamento[]=1'] as $query) {
            $response = $this->page(self::LIST, $query);
            self::assertSame(200, $response->status, $query);
            self::assertStringContainsString("Tariffe per periodo — $first", $response->body, $query);
        }
    }

    // === Warnings, versions, stacking ============================================

    public function testARateOfZeroOrAHugeOneAsksForConfirmation(): void
    {
        $fields = ['label_it' => '[TEST] Gratis', 'nightly_rate' => '0'];
        $first = $this->createRate($fields);
        self::assertSame(409, $first->status);
        self::assertStringContainsString('Attenzione, non è stato salvato nulla', $first->body);
        self::assertStringContainsString('importo è 0 euro', $first->body);
        self::assertStringContainsString('value="[TEST] Gratis"', $first->body, 'what was typed is kept');
        self::assertSame(0, $this->countRows('seasonal_rates'));

        $form = Form::find($first->body, 'lavolta_form', 'rate_create');
        self::assertNotNull($form);
        self::assertArrayHasKey('confirm_warnings', $form->fields);
        $second = $this->send($form, ['apartment_id' => (string) $this->apartmentId(), 'confirm_warnings' => '1']);
        self::assertSame(303, $second->status);
        self::assertSame(1, $this->countRows('seasonal_rates'));

        $huge = $this->createRate(['nightly_rate' => '5000', 'start_date' => '2027-08-01', 'end_date' => '2027-09-01']);
        self::assertSame(409, $huge->status);
        self::assertStringContainsString('supera i 1.000 euro', $huge->body);
        self::assertStringNotContainsString('name="confirm_warnings" value="1" checked', $huge->body, 'the confirmation is never ticked by itself');

        $rule = $this->createRule(['amount' => '0']);
        self::assertSame(409, $rule->status);
        self::assertStringContainsString('name="confirm_warnings"', $rule->body);
        self::assertSame(0, $this->countRows('pricing_rules'));
    }

    public function testTwoTabsOnARateAreNotOverwrittenAndTheTypedValuesStay(): void
    {
        $id = $this->makeRate('[TEST] Bassa', '2027-06-01', '2027-07-01', 9000);
        $form = $this->rateForm($id);

        self::assertSame(303, $this->send($form, ['nightly_rate' => '95', 'is_active' => '1'])->status);
        $second = $this->send($form, ['nightly_rate' => '70', 'is_active' => '1']);

        self::assertSame(409, $second->status);
        self::assertStringContainsString('Qualcun altro ha modificato questa voce', $second->body);
        self::assertStringContainsString('Ricarica i valori attuali', $second->body);
        self::assertStringContainsString('value="70"', $second->body, 'the typed value is kept');
        self::assertStringContainsString('name="_version" value="1"', $second->body, 'sending it again is refused again');

        $without = $form->fields;
        unset($without['_version']);
        self::assertSame(409, $this->admin->post($form->action, ['nightly_rate' => '80'] + $without)->status, 'a form without a version is refused too');
        self::assertSame(9500, (int) $this->scalar('SELECT nightly_rate_cents FROM {{seasonal_rates}}'));
    }

    public function testTwoRulesThatAddUpAreSavedWithANoticeAndListed(): void
    {
        $first = $this->createRule(['label_it' => '[TEST] Adulto in più', 'amount' => '15']);
        self::assertSame(303, $first->status);
        self::assertStringNotContainsString('si somma', $this->follow($first)->body);

        $second = $this->createRule(['label_it' => '[TEST] Adulto extra estate', 'amount' => '15']);
        self::assertSame(303, $second->status, 'a warning, not a block');
        self::assertSame(2, $this->countRows('pricing_rules'));
        $page = $this->follow($second)->body;
        self::assertStringContainsString('Regola creata.', $page);
        self::assertStringContainsString('Questa regola si somma a «[TEST] Adulto in più»', $page);
        self::assertStringContainsString('Regole che si sommano', $page);
        self::assertStringContainsString('il cliente paga <strong>entrambe</strong>', $page);
        self::assertStringContainsString('«[TEST] Adulto in più» (tutti gli appartamenti', $page);
        // The notice is one-shot.
        self::assertStringNotContainsString('Questa regola si somma a', $this->page(self::LIST)->body);
    }

    public function testRuleFormCarriesTheVersionAndRefusesAStaleOne(): void
    {
        $id = $this->makeRule();
        $form = $this->ruleForm($id);

        $saved = $this->updateRule($form, ['amount' => '16']);
        self::assertSame(303, $saved->status);
        self::assertStringContainsString('Regola aggiornata.', $this->follow($saved)->body);
        $stale = $this->updateRule($form, ['amount' => '17']);
        self::assertSame(409, $stale->status);
        self::assertStringContainsString('value="17"', $stale->body);
        self::assertSame(1600, (int) $this->scalar('SELECT amount_cents FROM {{pricing_rules}}'));

        $without = $form->fields;
        unset($without['_version']);
        $noVersion = $this->admin->post($form->action, ['amount' => '18', 'apartment_id' => '', 'applies_to' => 'adult', 'charge_basis' => 'per_night'] + $without);
        self::assertSame(409, $noVersion->status, 'a form without a version is refused too');
        self::assertSame(1600, (int) $this->scalar('SELECT amount_cents FROM {{pricing_rules}}'));
    }

    public function testTextsWithEntitiesAndQuotesAreNotAlteredBySavingAgain(): void
    {
        $label = 'O\'Brien &amp; "figli" <b>';
        $this->createRate(['label_it' => $label]);
        $id = (int) $this->scalar('SELECT id FROM {{seasonal_rates}}');

        $form = $this->rateForm($id);
        self::assertSame($label, $form->fields['label_it']);
        self::assertSame(303, $this->send($form, ['is_active' => '1'])->status);
        self::assertSame($label, $this->scalar('SELECT label FROM {{seasonal_rates}}'));
        self::assertStringNotContainsString('<b>', $this->page(self::LIST)->body);
    }

    // === Copy periods ============================================================

    public function testCopyingPeriodsFromTheListinoPage(): void
    {
        $rate = $this->makeRate();
        $this->makeRate('[TEST] Di Rosa', '2027-07-01', '2027-08-01', 9000, 'rosa');

        $page = $this->page(self::LIST, '&appartamento=' . $this->apartmentId())->body;
        self::assertStringContainsString('Copia periodi', $page);
        self::assertStringContainsString('name="rates[]"', $page);

        $response = $this->copy($this->copyForm(), ['mode' => 'apartments', 'rates' => [(string) $rate], 'to' => [(string) $this->apartmentId('rosa'), (string) $this->apartmentId('viola')]]);
        self::assertSame(303, $response->status);
        $after = $this->follow($response)->body;
        self::assertStringContainsString('Periodi copiati sugli altri appartamenti scelti: 1.', $after);
        self::assertStringContainsString('Non copiati perché in quelle date c', $after);
        self::assertStringContainsString('Rosa — «[TEST] Estate»', $after);
        self::assertLessThan(strpos($after, 'Non copiati perché'), strpos($after, 'Periodi copiati'), 'first what was done, then what was not');
        self::assertSame(1, $this->countRows('seasonal_rates', 'apartment_id = ' . $this->apartmentId('viola')));
        self::assertSame(9000, (int) $this->scalar('SELECT nightly_rate_cents FROM {{seasonal_rates}} WHERE apartment_id = ?', [$this->apartmentId('rosa')]), 'what Rosa had is untouched');
    }

    public function testCopyingToNextYear(): void
    {
        $rate = $this->makeRate();

        $response = $this->copy($this->copyForm(), ['mode' => 'next_year', 'rates' => [(string) $rate]]);

        self::assertSame(303, $response->status);
        self::assertStringContainsString('all\'anno successivo: 1.', html_entity_decode($this->follow($response)->body, ENT_QUOTES));
        self::assertSame('2028-06-01', $this->scalar("SELECT MIN(start_date) FROM {{seasonal_rates}} WHERE start_date > '2027-12-31'"));

        $again = $this->copy($this->copyForm(), ['mode' => 'next_year', 'rates' => [(string) $rate]]);
        self::assertStringContainsString('Non è stato copiato nulla.', $this->follow($again)->body);
    }

    public function testCopyWithoutAChoiceExplainsAndChangesNothing(): void
    {
        $rate = $this->makeRate();
        $form = $this->copyForm();
        $before = $this->snapshot();

        $response = $this->copy($form, ['mode' => 'apartments']);
        self::assertSame(303, $response->status);
        self::assertStringContainsString('Scegli almeno un periodo da copiare', $this->follow($response)->body);

        $noTarget = $this->copy($form, ['mode' => 'apartments', 'rates' => [(string) $rate]]);
        self::assertStringContainsString('Scegli almeno un appartamento su cui copiare', $this->follow($noTarget)->body);

        // Not lists: a message, never a PHP notice (tearDown reads debug.log).
        foreach ([['rates' => (string) $rate, 'to' => (string) $this->apartmentId('viola')], ['rates' => [[(string) $rate]]], ['rates' => ['abc', '-1', '0']]] as $payload) {
            $odd = $this->copy($form, ['mode' => 'apartments'] + $payload);
            self::assertSame(303, $odd->status);
            self::assertStringContainsString('Scegli almeno un periodo da copiare', $this->follow($odd)->body);
        }
        $this->assertDatabaseUnchanged($before, 'nothing chosen, nothing copied');
    }

    public function testAPeriodOfAnotherApartmentCannotBeSmuggledIntoACopy(): void
    {
        $this->makeRate();
        $theirs = $this->makeRate('[TEST] Rosa', '2027-06-01', '2027-09-01', 9000, 'rosa');

        $response = $this->copy($this->copyForm(), ['mode' => 'apartments', 'from' => (string) $this->apartmentId('rosa'), 'rates' => [(string) $theirs], 'to' => [(string) $this->apartmentId('viola')]]);

        self::assertStringContainsString('Tariffa non trovata', $this->follow($response)->body);
        self::assertSame(0, $this->countRows('seasonal_rates', 'apartment_id = ' . $this->apartmentId('viola')));
    }
}
