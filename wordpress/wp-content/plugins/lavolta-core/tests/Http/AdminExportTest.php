<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\BookingHttpTestCase;
use LaVolta\Tests\Support\Http\Form;
use LaVolta\Tests\Support\Http\HttpResponse;

/** CSV exports: password asked again, format, filters, privacy and spreadsheet-formula neutralisation. */
final class AdminExportTest extends BookingHttpTestCase
{
    private const EXPORT = 'lavolta-export';

    private function exportForm(string $kind): Form
    {
        return $this->form($this->admin, self::adminPath(self::EXPORT), 'csv', $kind);
    }

    private function confirmPassword(): void
    {
        $form = $this->form($this->admin, self::adminPath('lavolta-conferma-password', '&to=' . rawurlencode('admin.php?page=lavolta-export')), 'to');
        self::assertSame(303, $this->send($form, ['password' => $this->accounts['ADMIN_PASSWORD']])->status);
    }

    /** @param array<string, string> $filters */
    private function download(string $kind, array $filters = []): HttpResponse
    {
        return $this->send($this->exportForm($kind), $filters);
    }

    /** @return array{header: list<string>, rows: list<list<string>>} */
    private function parse(HttpResponse $response): array
    {
        self::assertSame(200, $response->status);
        self::assertStringStartsWith("\xEF\xBB\xBF", $response->body, 'UTF-8 BOM so Excel reads accents correctly, and nothing before it');
        $stream = fopen('php://memory', 'w+');
        fwrite($stream, substr($response->body, 3));
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, 0, ';', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return ['header' => array_shift($rows) ?? [], 'rows' => $rows];
    }

    public function testTheDownloadAsksThePasswordFirstAndThenWorks(): void
    {
        $this->makeRequest('2027-06-10', '2027-06-12', ['first_name' => 'Riservato']);
        $form = $this->exportForm('richieste');

        $first = $this->send($form);

        self::assertSame(303, $first->status);
        self::assertStringContainsString('page=lavolta-conferma-password', (string) $first->location());
        self::assertStringNotContainsString('Riservato', $first->body);
        self::assertNull($first->header('Content-Disposition'));

        $confirm = $this->form($this->admin, (string) $first->location(), 'to');
        $wrong = $this->send($confirm, ['password' => 'sbagliata-xxxx']);
        self::assertSame(422, $wrong->status);
        self::assertSame(303, $this->send($form)->status, 'a wrong password opens nothing');

        $back = $this->send($confirm, ['password' => $this->accounts['ADMIN_PASSWORD']]);
        self::assertStringEndsWith('admin.php?page=lavolta-export', (string) $back->location());
        self::assertStringContainsString('Riservato', $this->send($form)->body);
    }

    public function testRequestsCsvFormatAndHeaders(): void
    {
        $request = $this->makeRequest('2027-06-10', '2027-06-15', ['adults' => 2, 'children' => 1, 'pets' => 1, 'notes' => "Arrivo tardi;\nporto il \"cane\""]);
        $this->confirmPassword();

        $response = $this->download('richieste');

        self::assertSame('text/csv; charset=UTF-8', $response->header('Content-Type'));
        self::assertMatchesRegularExpression('/^attachment; filename="richieste-\d{4}-\d{2}-\d{2}\.csv"$/', (string) $response->header('Content-Disposition'));
        self::assertStringContainsString('no-store', $response->headerLine('Cache-Control'));
        self::assertSame('nosniff', $response->header('X-Content-Type-Options'));
        self::assertStringContainsString("\r\n", $response->body);
        self::assertStringNotContainsString('<html', $response->body);

        $csv = $this->parse($response);
        self::assertSame(['Riferimento', 'Stato', 'Appartamento', 'Arrivo', 'Partenza', 'Notti', 'Adulti', 'Bambini', 'Animali', 'Nome', 'Cognome', 'Email', 'Telefono', 'Note', 'Lingua', 'Totale (EUR)', 'Ricevuta il', 'Decisa il', 'Città', 'Paese', 'Età dei bambini'], $csv['header']);
        self::assertCount(1, $csv['rows']);
        $row = array_combine($csv['header'], $csv['rows'][0]);
        self::assertSame($request['reference'], $row['Riferimento']);
        self::assertSame(['In attesa', 'Margherita', '2027-06-10', '2027-06-15', '5', '2', '1', '1'], [$row['Stato'], $row['Appartamento'], $row['Arrivo'], $row['Partenza'], $row['Notti'], $row['Adulti'], $row['Bambini'], $row['Animali']]);
        self::assertSame("Arrivo tardi;\nporto il \"cane\"", $row['Note'], 'delimiters, newlines and quotes survive a round trip');
        self::assertSame('', $row['Totale (EUR)'], 'no price list: empty total, not an invented one');
        self::assertMatchesRegularExpression('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}$#', $row['Ricevuta il']);
    }

    public function testBookingsCsvFormat(): void
    {
        $id = $this->service->createManualBooking($this->manualInput('2027-06-10', '2027-06-15', ['origin' => 'novasol', 'guest_name' => 'Famiglia Verdi', 'total_cents' => 12345, 'email' => 'verdi@example.com']));
        $gone = $this->service->createManualBooking($this->manualInput('2027-07-10', '2027-07-12', ['guest_name' => 'Annullato']));
        $this->service->cancelBooking($gone, 'ha cambiato idea');
        $this->confirmPassword();

        $response = $this->download('prenotazioni');

        self::assertMatchesRegularExpression('/filename="prenotazioni-\d{4}-\d{2}-\d{2}\.csv"/', (string) $response->header('Content-Disposition'));
        $csv = $this->parse($response);
        self::assertCount(2, $csv['rows']);
        $byName = [];
        foreach ($csv['rows'] as $r) {
            $row = array_combine($csv['header'], $r);
            $byName[$row['Ospite']] = $row;
        }
        self::assertSame([(string) $id, 'Confermata', 'Novasol', '123,45', 'verdi@example.com'], [$byName['Famiglia Verdi']['N.'], $byName['Famiglia Verdi']['Stato'], $byName['Famiglia Verdi']['Origine'], $byName['Famiglia Verdi']['Totale (EUR)'], $byName['Famiglia Verdi']['Email']]);
        self::assertSame(['Cancellata', 'ha cambiato idea'], [$byName['Annullato']['Stato'], $byName['Annullato']['Motivo cancellazione']]);
    }

    public function testNoCellCanBeInterpretedAsAFormula(): void
    {
        $evil = ['=HYPERLINK("http://evil.example","clicca")', '-2+3', '@SUM(1+1)'];
        $this->makeRequest('2027-06-10', '2027-06-12', ['first_name' => $evil[0], 'last_name' => $evil[2], 'phone' => '+39 333 1234567', 'notes' => $evil[1]]);
        $this->service->createManualBooking($this->manualInput('2027-07-10', '2027-07-12', ['guest_name' => $evil[1], 'notes' => $evil[0]]));
        $cancelled = $this->service->createManualBooking($this->manualInput('2027-08-10', '2027-08-12', ['guest_name' => 'x']));
        $this->service->cancelBooking($cancelled, "=cmd|' /C calc'!A0");
        $this->confirmPassword();

        foreach (['richieste', 'prenotazioni'] as $kind) {
            $csv = $this->parse($this->download($kind));
            $cells = 0;
            foreach ($csv['rows'] as $row) {
                foreach ($row as $cell) {
                    $cells++;
                    self::assertDoesNotMatchRegularExpression('/^[=+\-@\t\r]/', $cell, "$kind: a cell starts with a formula character: " . json_encode($cell));
                }
            }
            self::assertGreaterThan(10, $cells);
        }

        // The text is still there, only defused by a leading apostrophe.
        $requests = $this->download('richieste')->body;
        self::assertStringContainsString('"\'=HYPERLINK(""http://evil.example"",""clicca"")"', $requests);
        self::assertStringContainsString("'+39 333 1234567", $requests);
        self::assertStringContainsString("'@SUM(1+1)", $requests);
        self::assertStringContainsString("'=cmd|' /C calc'!A0", $this->download('prenotazioni')->body);
    }

    public function testFiltersApplyToTheExport(): void
    {
        $this->makeRequest('2027-06-10', '2027-06-15', ['first_name' => 'Giugno']);
        $this->makeRequest('2027-07-10', '2027-07-15', ['first_name' => 'Luglio', 'apartment_id' => $this->apartmentId('girasole')]);
        $rejected = $this->makeRequest('2027-09-10', '2027-09-15', ['first_name' => 'Rifiutato']);
        $this->service->rejectRequest($rejected['id']);
        $this->confirmPassword();

        $names = fn (array $filters): array => array_column($this->parse($this->download('richieste', $filters))['rows'], 9);

        self::assertEqualsCanonicalizing(['Giugno', 'Luglio', 'Rifiutato'], $names([]));
        self::assertSame(['Luglio'], $names(['dal' => '2027-07-01', 'al' => '2027-08-01']));
        self::assertSame(['Rifiutato'], $names(['stato' => 'rejected']));
        self::assertSame(['Luglio'], $names(['appartamento' => (string) $this->apartmentId('girasole')]));
        self::assertEqualsCanonicalizing(['Giugno', 'Rifiutato'], $names(['appartamento' => (string) $this->apartmentId()]));
        self::assertSame([], $names(['dal' => '2030-01-01', 'al' => '2030-02-01']), 'an empty export still has its header');

        $this->service->createManualBooking($this->manualInput('2027-06-10', '2027-06-15', ['guest_name' => 'Telefono']));
        $this->service->createManualBooking($this->manualInput('2027-07-10', '2027-07-15', ['origin' => 'agency', 'guest_name' => 'Agenzia']));
        $bookings = fn (array $filters): array => array_column($this->parse($this->download('prenotazioni', $filters))['rows'], 10);
        self::assertSame(['Agenzia'], $bookings(['origine' => 'agency']));
        self::assertSame(['Telefono'], $bookings(['dal' => '2027-06-01', 'al' => '2027-07-01']));
    }

    public function testBadFiltersAreRefused(): void
    {
        $this->makeRequest('2027-06-10', '2027-06-12', ['first_name' => 'Riservato']);
        $this->confirmPassword();

        foreach ([['richieste', ['stato' => 'nope']], ['prenotazioni', ['dal' => 'ieri']], ['prenotazioni', ['origine' => "' OR 1=1"]], ['richieste', ['csv' => 'clienti']]] as [$kind, $filters]) {
            $response = $this->download($kind, $filters);
            self::assertSame(400, $response->status, json_encode($filters));
            self::assertNull($response->header('Content-Disposition'));
            self::assertStringNotContainsString('Riservato', $response->body);
        }
    }

    public function testNeitherAnonymousNorAGetObtainsTheFile(): void
    {
        $this->makeRequest('2027-06-10', '2027-06-12', ['first_name' => 'Riservato']);
        $this->confirmPassword();
        $form = $this->exportForm('richieste');

        $anonymous = $this->client()->post($form->action, $form->fields);
        self::assertSame(302, $anonymous->status);
        self::assertStringNotContainsString('Riservato', $anonymous->body);

        // Even with the password just confirmed, an address (a link in an e-mail, say) downloads nothing.
        $get = $this->admin->get($form->action . '&' . http_build_query($form->fields));
        self::assertSame(200, $get->status);
        self::assertNull($get->header('Content-Disposition'));
        self::assertStringNotContainsString('Riservato', $get->body);
    }

    public function testExportPageOffersBothDownloads(): void
    {
        $page = $this->page(self::EXPORT);

        self::assertSame(200, $page->status);
        self::assertNotNull(Form::find($page->body, 'csv', 'richieste'));
        self::assertNotNull(Form::find($page->body, 'csv', 'prenotazioni'));
    }

    public function testAnEmptyExportIsOnlyTheHeader(): void
    {
        $this->confirmPassword();

        $csv = $this->parse($this->download('richieste'));

        self::assertSame([], $csv['rows']);
        self::assertCount(21, $csv['header']);
    }
}
