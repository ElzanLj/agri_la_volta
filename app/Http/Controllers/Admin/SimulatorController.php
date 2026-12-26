<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\GuestCounts;
use App\Domain\StayDates;
use App\Domain\ValidationException;
use App\Http\Admin\ErrorMessages;
use App\Http\Request;
use App\Http\Response;
use App\Service\StaySimulator;

/**
 * Admin > Simulatore (prompt 23, D13): "what would a guest be told for these dates and people?", for every apartment, with the price
 * line by line. A search (GET): it changes nothing and stores nothing. The same code as the public request answers.
 */
final class SimulatorController extends BasePage
{
    public function index(Request $request): Response
    {
        $values = [];
        foreach (['check_in', 'check_out', 'adults', 'children', 'pets'] as $field) {
            $values[$field] = trim($request->query($field));
        }
        if ($values['check_in'] === '' && $values['check_out'] === '') {
            return $this->render('admin/simulator/index', ['title' => 'Simulatore prezzi', 'values' => $values + [], 'errors' => [], 'result' => null, 'searched' => false]);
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
            return $this->render('admin/simulator/index', ['title' => 'Simulatore prezzi', 'values' => $values, 'errors' => ErrorMessages::forFields($errors), 'result' => null, 'searched' => true], 422);
        }

        $simulator = new StaySimulator($this->app->db(), $this->app->services()->priceQuoter(), $this->today());
        return $this->render('admin/simulator/index', [
            'title' => 'Simulatore prezzi',
            'values' => $values,
            'errors' => [],
            'result' => $simulator->simulate($stay, $guests),
            'searched' => true,
            'stay' => $stay,
            'guests' => $guests,
        ]);
    }
}
