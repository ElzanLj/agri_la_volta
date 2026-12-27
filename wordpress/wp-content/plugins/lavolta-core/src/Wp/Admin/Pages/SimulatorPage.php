<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Admin\ErrorMessages;
use LaVolta\Domain\GuestCounts;
use LaVolta\Domain\StayDates;
use LaVolta\Domain\ValidationException;
use LaVolta\Service\StaySimulator;
use LaVolta\Support\BusinessDay;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;
use LaVolta\Wp\Plugin;

/**
 * "What would a guest be told for these dates and people?", for every apartment, with the price line by line. A search
 * (GET): it changes nothing and stores nothing, so it accepts no POST at all. The same code as the public request answers.
 */
final class SimulatorPage extends RecordPage
{
    public function slug(): string
    {
        return AdminUrl::slug('simulatore');
    }

    public function title(): string
    {
        return __('Simulatore prezzi', 'lavolta');
    }

    protected function handlePost(): void
    {
        $this->refuse();
    }

    protected function prepare(): void
    {
        $values = [];
        foreach (['check_in', 'check_out', 'adults', 'children', 'pets'] as $field) {
            $values[$field] = Input::query($field);
        }
        if ($values['check_in'] === '' && $values['check_out'] === '') {
            $this->screen($values);
            return;
        }

        $errors = [];
        $stay = $guests = null;
        try {
            $stay = StayDates::fromStrings($values['check_in'], $values['check_out']);
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }
        try {
            $guests = GuestCounts::from($values['adults'] === '' ? 2 : $values['adults'], $values['children'] === '' ? 0 : $values['children'], $values['pets'] === '' ? 0 : $values['pets']);
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }
        if ($errors !== [] || $stay === null || $guests === null) {
            $this->screen($values, errors: ErrorMessages::forFields($errors), status: 422);
            return;
        }

        $simulator = new StaySimulator(Plugin::app()->db(), Plugin::app()->services()->priceQuoter(), BusinessDay::today());
        $this->screen($values, $simulator->simulate($stay, $guests), $stay);
    }

    /**
     * @param array<string, string> $values
     * @param array<string, mixed>|null $result of StaySimulator::simulate(); null when nothing was simulated
     * @param array<string, string> $errors
     */
    private function screen(array $values, ?array $result = null, ?StayDates $stay = null, array $errors = [], int $status = 200): void
    {
        $this->show('simulator/index', $this->title(), ['values' => $values, 'result' => $result, 'stay' => $stay, 'errors' => $errors], $status);
    }
}
