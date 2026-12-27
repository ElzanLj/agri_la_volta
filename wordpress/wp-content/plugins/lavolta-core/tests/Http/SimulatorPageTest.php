<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use DOMDocument;
use DOMXPath;
use LaVolta\Service\PricingConfigService;
use LaVolta\Support\BusinessDay;
use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\SettingsHttpTestCase;
use LaVolta\Tests\Support\PricingFixtures as F;

/** The price simulator: a search that stores nothing. All prices are FICTITIOUS. */
final class SimulatorPageTest extends SettingsHttpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->db->exec('DELETE FROM {{pricing_rules}}');
        (new PricingConfigService($this->db))->createRate(F::rateInput($this->apartmentId(), '[TEST] Estate', '2027-05-01', '2027-09-01', 10000));
    }

    /** @param array<string, string> $query */
    private function simulate(array $query): HttpResponse
    {
        return $this->page(self::SIMULATOR, '&' . http_build_query($query));
    }

    public function testTheSimulatorShowsEveryApartmentWithItsPriceLineByLine(): void
    {
        $form = $this->page(self::SIMULATOR);
        self::assertSame(200, $form->status);
        self::assertStringContainsString('Simulatore prezzi', $form->body);
        self::assertStringContainsString('name="page" value="lavolta-simulatore"', $form->body);
        self::assertStringNotContainsString('<h2>Dal ', $form->body, 'nothing is simulated before a search');

        $stored = $this->snapshot();
        $page = $this->simulate(['check_in' => '2027-06-10', 'check_out' => '2027-06-14', 'adults' => '3', 'children' => '0', 'pets' => '0']);
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Dal 10/06/2027 al 14/06/2027 (4 notti)', $page->body);
        foreach (['Margherita', 'Girasole', 'Rosa', 'Mimosa', 'Ciclamino', 'Viola'] as $name) {
            self::assertStringContainsString($name, $page->body);
        }
        self::assertStringContainsString('">si può chiedere</span>', $page->body);
        self::assertStringContainsString('[TEST] Estate', $page->body, 'the lines of the price');
        self::assertStringContainsString('400,00', $page->body);
        self::assertStringContainsString('da confermare', $page->body, 'apartments without a price list say so');
        $this->assertDatabaseUnchanged($stored, 'a search stores nothing');
    }

    public function testTakenDatesAreExplained(): void
    {
        $booking = $this->book('2027-06-11', '2027-06-13');

        $page = $this->simulate(['check_in' => '2027-06-10', 'check_out' => '2027-06-14']);

        self::assertStringContainsString("Date occupate: prenotazione n. $booking dal 11/06/2027 al 13/06/2027.", $page->body);
        self::assertStringContainsString('">non si può chiedere</span>', $page->body);
        self::assertStringContainsString('value="2"', $page->body, 'two adults when not said');
    }

    public function testTheNoticeOfTheSettingsIsANoteAndThePriceIsStillShown(): void
    {
        $this->saveSettings(['min_notice_days' => '3']);
        $today = BusinessDay::today();
        $query = ['check_in' => $today, 'check_out' => (new \DateTimeImmutable($today))->modify('+2 days')->format('Y-m-d')];

        $page = $this->simulate($query);
        self::assertSame(200, $page->status);
        self::assertStringContainsString('class="lv-notice" role="note">Dal sito questa richiesta non si potrebbe fare:', $page->body);
        self::assertStringContainsString('Il prezzo è calcolato lo stesso.', $page->body);
        self::assertStringContainsString('<h2>Dal ', $page->body);
        self::assertStringContainsString('Margherita', $page->body);

        $this->saveSettings(['min_notice_days' => '0']);
        self::assertStringNotContainsString('Dal sito questa richiesta non si potrebbe fare', $this->simulate($query)->body);
    }

    public function testTheSimulatorExplainsAndKeepsTypedValuesOnErrors(): void
    {
        $page = $this->simulate(['check_in' => '2027-06-14', 'check_out' => '2027-06-10', 'adults' => '0']);

        self::assertSame(422, $page->status);
        self::assertStringContainsString('Controlla i campi evidenziati', $page->body);
        self::assertStringContainsString('La data di partenza deve essere successiva a quella di arrivo.', $page->body);
        self::assertStringContainsString('Numero di adulti non valido', $page->body);
        self::assertStringContainsString('value="2027-06-14"', $page->body);
    }

    public function testTheSimulatorEscapesWhatIsTyped(): void
    {
        $page = $this->simulate(['check_in' => '"><script>alert(1)</script>', 'check_out' => '2027-06-14']);
        self::assertSame(422, $page->status);
        self::assertStringNotContainsString('<script>alert(1)</script>', $page->body);
    }

    public function testTheBookingFormLinksToTheSimulatorWithItsValues(): void
    {
        $booking = $this->book('2027-06-10', '2027-06-14');
        $edit = $this->page(self::BOOKINGS, "&id=$booking&view=modifica");

        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $edit->body);
        $link = (new DOMXPath($document))->query("//p[@id='total-hint']/a")->item(0);
        self::assertNotNull($link, 'no link to the simulator');
        self::assertSame('Cosa darebbe il listino', $link->textContent);

        $page = $this->admin->get($link->getAttribute('href'));
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Dal 10/06/2027 al 14/06/2027 (4 notti)', $page->body);
        self::assertStringContainsString('name="check_in" value="2027-06-10"', $page->body);
        self::assertStringContainsString('name="check_out" value="2027-06-14"', $page->body);
        self::assertStringContainsString('name="adults" min="1" max="20" value="2"', $page->body);
    }
}
