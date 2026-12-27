<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\Form;
use LaVolta\Tests\Support\Http\PricingHttpTestCase;

/** The forms of the price list: who may send them, what a GET does, and a database that is busy. */
final class PricingSecurityTest extends PricingHttpTestCase
{
    private int $rate;
    private int $rule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rate = $this->makeRate();
        $this->rule = $this->makeRule();
    }

    /** @return array<string, array{Form, array<string, mixed>}> every form of the page, with values that would really act */
    private function forms(): array
    {
        $rate = ['apartment_id' => (string) $this->apartmentId(), 'label_it' => '[TEST] Intruso', 'start_date' => '2028-01-01', 'end_date' => '2028-02-01', 'nightly_rate' => '10', 'is_active' => '1'];
        $rule = ['apartment_id' => '', 'applies_to' => 'pet', 'charge_basis' => 'per_stay', 'free_units' => '0', 'amount' => '10', 'label_it' => '[TEST] Intruso'];
        $copy = $this->copyForm();
        $copyFields = $copy->fields;
        unset($copyFields['rates[]'], $copyFields['to[]']);

        return [
            'rate create' => [$this->rateForm(), $rate],
            'rate update' => [$this->rateForm($this->rate), ['label_it' => '[TEST] Intruso']],
            'rate delete' => [$this->deleteForm('rate_delete'), []],
            'rule create' => [$this->ruleForm(), $rule],
            'rule update' => [$this->ruleForm($this->rule), $rule],
            'rule delete' => [$this->deleteForm('rule_delete'), []],
            'copy' => [$copy, $copyFields + ['mode' => 'next_year', 'rates' => [(string) $this->rate]]],
        ];
    }

    /** @param array<string, mixed> $values @return array<string, mixed> the body a browser would send */
    private static function body(Form $form, array $values): array
    {
        $fields = $values + $form->fields;
        if (!is_array($fields['rates[]'] ?? null)) {
            unset($fields['rates[]'], $fields['to[]']);
        }
        return $fields;
    }

    public function testEveryPostWithoutAValidNonceOrFromElsewhereIsForbiddenAndChangesNothing(): void
    {
        $forms = $this->forms();
        $before = $this->snapshot();

        foreach ($forms as $name => [$form, $values]) {
            $fields = self::body($form, $values);
            $nonce = $fields['_lavolta_nonce'];
            $without = $fields;
            unset($without['_lavolta_nonce']);

            self::assertSame(403, $this->admin->post($form->action, $without)->status, "$name: no nonce");
            self::assertSame(403, $this->admin->post($form->action, $without + ['_lavolta_nonce' => 'abcdef0123'])->status, "$name: wrong nonce");
            self::assertSame(403, $this->admin->post($form->action . '&_lavolta_nonce=' . $nonce, $without)->status, "$name: nonce in the address");
            self::assertSame(403, $this->admin->post($form->action, $fields, ['Origin' => 'https://evil.example'])->status, "$name: other site");
            self::assertSame(403, $this->admin->post($form->action, ['lavolta_form' => 'altro'] + $fields)->status, "$name: unknown form");
        }
        $this->assertDatabaseUnchanged($before, 'refused requests change nothing');
    }

    public function testANonceOfAnotherRecordOrActionIsRefused(): void
    {
        // A rate and a rule with the same id: the type is part of the nonce.
        $this->db->exec("UPDATE {{seasonal_rates}} SET id = 7001 WHERE id = {$this->rate}");
        $this->db->exec("UPDATE {{pricing_rules}} SET id = 7001 WHERE id = {$this->rule}");
        $other = $this->makeRate('[TEST] Altra', '2028-06-01', '2028-07-01');

        $rate = $this->rateForm(7001);
        $rule = $this->ruleForm(7001);
        $rateDelete = $this->deleteForm('rate_delete');
        $ruleDelete = $this->deleteForm('rule_delete');
        $copy = $this->copyForm();
        $before = $this->snapshot();

        $cases = [
            'rule update nonce on the rate' => [$rate, $rule->fields['_lavolta_nonce']],
            'rate update nonce on the rule' => [$rule, $rate->fields['_lavolta_nonce']],
            'delete nonce on the update' => [$rate, $rateDelete->fields['_lavolta_nonce']],
            'rule delete nonce on the rate delete' => [$rateDelete, $ruleDelete->fields['_lavolta_nonce']],
            'rate delete nonce on the rule delete' => [$ruleDelete, $rateDelete->fields['_lavolta_nonce']],
            'nonce of another rate' => [$this->rateForm($other), $rate->fields['_lavolta_nonce']],
        ];
        foreach ($cases as $name => [$form, $nonce]) {
            $fields = ['_lavolta_nonce' => $nonce, 'apartment_id' => '', 'applies_to' => 'adult', 'charge_basis' => 'per_night'] + $form->fields;
            self::assertSame(403, $this->admin->post($form->action, $fields)->status, $name);
        }

        // The copy is bound to the apartment of the address.
        $body = self::body($copy, ['mode' => 'next_year']);
        $body['rates'] = ['7001'];
        foreach ([(string) $this->apartmentId('rosa'), '999999', 'abc'] as $apartment) {
            $action = str_replace('appartamento=' . $this->apartmentId(), 'appartamento=' . $apartment, $copy->action);
            self::assertNotSame($copy->action, $action);
            self::assertSame(403, $this->admin->post($action, $body)->status, "copy from $apartment");
        }
        $this->assertDatabaseUnchanged($before, 'refused requests change nothing');
    }

    public function testAnEditorAndAnAnonymousGet403OrTheLogin(): void
    {
        $forms = $this->forms(); // with the nonces of the administrator
        $editor = $this->editorClient();
        $anonymous = $this->client();
        $before = $this->snapshot();

        foreach (['', '&view=nuova-tariffa', '&view=tariffa&id=' . $this->rate, '&view=nuova-regola', '&view=regola&id=' . $this->rule] as $query) {
            $response = $editor->get(self::adminPath(self::LIST, $query));
            self::assertSame(403, $response->status, $query);
            self::assertStringNotContainsString('[TEST]', $response->body);
        }
        foreach ($forms as $name => [$form, $values]) {
            self::assertSame(403, $editor->post($form->action, self::body($form, $values))->status, "editor: $name");
            $response = $anonymous->post($form->action, self::body($form, $values));
            self::assertSame(302, $response->status, "anonymous: $name");
            self::assertStringContainsString('/wp-login.php', (string) $response->location());
        }
        $this->assertDatabaseUnchanged($before, 'neither may change anything');
    }

    public function testAGetNeverChangesAnything(): void
    {
        $before = $this->snapshot();
        $apartment = $this->apartmentId();

        foreach ([
            '', "&appartamento=$apartment", "&view=nuova-tariffa&appartamento=$apartment", "&view=tariffa&id={$this->rate}",
            "&view=nuova-regola&appartamento=$apartment", "&view=regola&id={$this->rule}",
            "&lavolta_form=rate_delete&id={$this->rate}", "&lavolta_form=rule_delete&id={$this->rule}",
            "&appartamento=$apartment&lavolta_form=rates_copy&mode=next_year&rates[]={$this->rate}",
        ] as $query) {
            $this->page(self::LIST, $query);
        }
        $this->assertDatabaseUnchanged($before, 'a GET writes nothing');
    }

    // === A busy database =========================================================

    /** Runs $request while another connection holds the lock of $sql. */
    private function whileLocked(string $sql, \Closure $request): mixed
    {
        $this->db->beginTransaction();
        try {
            $this->scalar($sql . ' FOR UPDATE');
            return $request();
        } finally {
            $this->db->rollBack();
        }
    }

    public function testABusyDatabaseGives409AndKeepsWhatWasTyped(): void
    {
        $apartmentLock = 'SELECT id FROM {{apartments}} WHERE id = ' . $this->apartmentId();
        $rateForm = $this->rateForm();
        $editForm = $this->rateForm($this->rate);
        $ruleForm = $this->ruleForm($this->rule);
        $before = $this->snapshot();

        $cases = [
            'rate create' => [$apartmentLock, fn () => $this->send($rateForm, ['apartment_id' => (string) $this->apartmentId(), 'label_it' => '[TEST] In attesa', 'start_date' => '2028-01-01', 'end_date' => '2028-02-01', 'nightly_rate' => '10', 'is_active' => '1'])],
            'rate update' => [$apartmentLock, fn () => $this->send($editForm, ['label_it' => '[TEST] In attesa', 'is_active' => '1'])],
            'rule update' => ['SELECT id FROM {{pricing_rules}} WHERE id = ' . $this->rule, fn () => $this->updateRule($ruleForm, ['label_it' => '[TEST] In attesa'])],
        ];
        foreach ($cases as $name => [$lock, $request]) {
            $response = $this->whileLocked($lock, $request);
            self::assertSame(409, $response->status, $name);
            self::assertStringContainsString('Il sistema è occupato', $response->body, $name);
            self::assertStringContainsString('value="[TEST] In attesa"', $response->body, $name);
        }
        $this->assertDatabaseUnchanged($before, 'nothing saved while busy');
    }

    public function testABusyDatabaseOnADeletionOrACopyGivesAMessage(): void
    {
        $apartmentLock = 'SELECT id FROM {{apartments}} WHERE id = ' . $this->apartmentId();
        $rateDelete = $this->deleteForm('rate_delete');
        $ruleDelete = $this->deleteForm('rule_delete');
        $copy = $this->copyForm();
        $before = $this->snapshot();

        $cases = [
            'rate delete' => [$apartmentLock, fn () => $this->send($rateDelete)],
            'rule delete' => ['SELECT id FROM {{pricing_rules}} WHERE id = ' . $this->rule, fn () => $this->send($ruleDelete)],
            'copy' => [$apartmentLock, fn () => $this->copy($copy, ['mode' => 'next_year', 'rates' => [(string) $this->rate]])],
        ];
        foreach ($cases as $name => [$lock, $request]) {
            $response = $this->whileLocked($lock, $request);
            self::assertSame(303, $response->status, $name);
            self::assertStringContainsString('Il sistema è occupato', $this->follow($response)->body, $name);
        }
        $this->assertDatabaseUnchanged($before, 'nothing done while busy');
    }
}
