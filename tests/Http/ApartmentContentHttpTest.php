<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Media\MediaPaths;
use App\Service\AmenityService;
use App\Service\ApartmentAdminService;
use App\Service\ApartmentGalleryService;
use App\Service\MediaService;
use Tests\Support\HttpClient;
use Tests\Support\HttpResponse;
use Tests\Support\ImageFixtures;
use Tests\Support\PublicSiteTestCase;

/** Prompt 20, over real HTTP: the admin pages for galleries, amenities and details, and what the public site shows. */
final class ApartmentContentHttpTest extends PublicSiteTestCase
{
    private ImageFixtures $fx;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fx = new ImageFixtures();
    }

    // === Helpers ================================================================

    private function photo(string $alt = 'Soggiorno con camino acceso', string $altEn = ''): int
    {
        static $n = 0;
        $n++;
        return (new MediaService($this->db))->upload(
            ['name' => 'p.jpg', 'tmp_name' => $this->fx->jpeg(800 + $n, 600, "h{$n}.jpg"), 'error' => 0, 'size' => 1],
            ['alt_it' => $alt, 'alt_en' => $altEn, 'credit' => '', 'provenance' => '1'],
        )['id'];
    }

    private function gallery(): ApartmentGalleryService
    {
        return new ApartmentGalleryService($this->db);
    }

    /** @return list<int> media ids of an apartment's gallery */
    private function order(string $slug): array
    {
        return array_map(static fn (array $r): int => (int) $r['id'], $this->gallery()->gallery($this->apartmentId($slug)));
    }

    /** The whole edit form as a browser would send it back, with changes. @param array<string, string|list<string>> $over @return array<string, mixed> */
    private function editFields(HttpClient $client, string $slug, array $over = []): array
    {
        $page = $client->get('/admin/appartamenti/' . $this->apartmentId($slug));
        self::assertSame(200, $page->status);
        $fields = $this->hiddenFields($page->body);
        $values = [
            'name' => ucfirst($slug), 'sort_order' => '0', 'is_active' => '1', 'accepts_online_requests' => '1', 'management_mode' => 'direct',
        ];
        return $over + $values + $fields;
    }

    private function amenityId(string $name): int
    {
        return (int) $this->scalar('SELECT id FROM amenities WHERE name_it = ?', [$name]);
    }

    private function assignAndActivate(string $slug, string $name, string $nameEn = ''): int
    {
        $id = $this->amenityId($name);
        $amenities = new AmenityService($this->db);
        $row = $amenities->find($id);
        $amenities->update($id, ['name_it' => $name, 'name_en' => $nameEn, 'is_active' => '1'], (int) $row['row_version']);
        $admin = new ApartmentAdminService($this->db);
        $current = array_map('strval', $this->db->query('SELECT amenity_id FROM apartment_amenities WHERE apartment_id = ' . $this->apartmentId($slug))->fetchAll(\PDO::FETCH_COLUMN));
        $admin->update($this->apartmentId($slug), ['name' => ucfirst($slug), 'is_active' => '1', 'accepts_online_requests' => '1', 'management_mode' => 'direct', 'amenity_ids' => [...$current, (string) $id]]);
        return $id;
    }

    // === Access =================================================================

    public function testNewAdminActionsNeedLoginAndAToken(): void
    {
        $id = $this->apartmentId();
        $entry = 1;
        $amenity = $this->amenityId('Piscina');
        $posts = ["/admin/appartamenti/$id/foto", "/admin/appartamenti/$id/foto/$entry/su", "/admin/appartamenti/$id/foto/$entry/giu", "/admin/appartamenti/$id/foto/$entry/togli",
            '/admin/servizi', "/admin/servizi/$amenity", "/admin/servizi/$amenity/su", "/admin/servizi/$amenity/giu", "/admin/servizi/$amenity/elimina"];
        $client = $this->loggedInClient();
        foreach ($posts as $path) {
            self::assertSame(401, $this->client()->post($path, ['name_it' => 'Intruso'])->status, "$path anonymous");
            self::assertSame(403, $client->post($path, ['name_it' => 'Intruso'])->status, "$path without token");
        }
        foreach (['/admin/servizi', "/admin/servizi/$amenity", "/admin/servizi/$amenity/elimina"] as $path) {
            self::assertSame(303, $this->client()->get($path)->status, "$path anonymous");
        }
        self::assertSame(7, (int) $this->scalar('SELECT COUNT(*) FROM amenities'));
        self::assertStringContainsString('href="/admin/servizi"', $client->get('/admin')->body);
    }

    // === Gallery in the admin ===================================================

    public function testThePhotosOfAnApartmentAreManagedFromItsPage(): void
    {
        $client = $this->loggedInClient();
        $apartment = $this->apartmentId('rosa');
        [$a, $b, $c] = [$this->photo('Prima foto di Rosa'), $this->photo('Seconda foto di Rosa'), $this->photo('Terza foto di Rosa')];
        $page = $client->get("/admin/appartamenti/$apartment");
        self::assertStringContainsString('Foto (0 di 20)', $page->body);
        self::assertStringContainsString('Nessuna foto in questa galleria', $page->body);
        self::assertStringContainsString('<option value="' . $a . '">', $page->body);

        foreach ([$a, $b, $c] as $media) {
            $token = $this->tokenFor($client, "/admin/appartamenti/$apartment");
            $response = $client->post("/admin/appartamenti/$apartment/foto", ['_csrf' => $token, 'media_id' => (string) $media]);
            self::assertSame(303, $response->status);
        }
        self::assertSame([$a, $b, $c], $this->order('rosa'));
        $page = $client->get("/admin/appartamenti/$apartment");
        self::assertStringContainsString('Foto (3 di 20)', $page->body);
        self::assertStringContainsString('<strong>Copertina</strong> · foto n. ' . $a, $page->body);
        self::assertStringContainsString('Prima foto di Rosa', $page->body);
        self::assertStringContainsString('manca EN', $page->body);

        $entries = array_column($this->gallery()->gallery($apartment), 'entry_id', 'id');
        $token = $this->tokenFor($client, "/admin/appartamenti/$apartment");
        self::assertSame(303, $client->post("/admin/appartamenti/$apartment/foto/{$entries[$c]}/su", ['_csrf' => $token])->status);
        self::assertSame([$a, $c, $b], $this->order('rosa'));
        self::assertSame(303, $client->post("/admin/appartamenti/$apartment/foto/{$entries[$a]}/giu", ['_csrf' => $token])->status);
        self::assertSame([$c, $a, $b], $this->order('rosa'));
        self::assertSame(303, $client->post("/admin/appartamenti/$apartment/foto/{$entries[$b]}/togli", ['_csrf' => $token])->status);
        self::assertSame([$c, $a], $this->order('rosa'));
        self::assertNotNull((new MediaService($this->db))->find($b), 'the photo is still in the library');
    }

    public function testChangingTheIdsInAFormCannotReachAnotherApartmentsGallery(): void
    {
        $client = $this->loggedInClient();
        $rosa = $this->apartmentId('rosa');
        $mimosa = $this->apartmentId('mimosa');
        $photo = $this->photo('Foto di Rosa soltanto');
        $this->gallery()->add($rosa, $photo);
        $entry = (int) $this->gallery()->gallery($rosa)[0]['entry_id'];
        $token = $this->tokenFor($client, "/admin/appartamenti/$mimosa");

        foreach (['su', 'giu', 'togli'] as $action) {
            $response = $client->post("/admin/appartamenti/$mimosa/foto/$entry/$action", ['_csrf' => $token]);
            self::assertSame(303, $response->status, $action);
            self::assertStringContainsString('Foto non trovata in questa galleria', $client->get("/admin/appartamenti/$mimosa")->body);
        }
        self::assertSame([$photo], $this->order('rosa'), 'Rosa is untouched');
        self::assertSame([], $this->order('mimosa'));
    }

    public function testBadIdsInGalleryActionsAreNotFound(): void
    {
        $client = $this->loggedInClient();
        $apartment = $this->apartmentId();
        $token = $this->tokenFor($client, "/admin/appartamenti/$apartment");
        foreach (["/admin/appartamenti/999999/foto", "/admin/appartamenti/abc/foto", "/admin/appartamenti/999999/foto/1/su", "/admin/appartamenti/$apartment/foto/abc/su", "/admin/appartamenti/$apartment/foto/0/togli"] as $path) {
            self::assertSame(404, $client->post($path, ['_csrf' => $token, 'media_id' => '1'])->status, $path);
        }
        $page = $client->post("/admin/appartamenti/$apartment/foto", ['_csrf' => $token, 'media_id' => '999999']);
        self::assertSame(303, $page->status);
        self::assertStringContainsString('Foto non trovata nella libreria', $client->get("/admin/appartamenti/$apartment")->body);
    }

    public function testAPhotoInUseCannotBeDeletedFromTheLibraryPage(): void
    {
        $client = $this->loggedInClient();
        $photo = $this->photo('Foto che è in uso');
        $this->gallery()->add($this->apartmentId('rosa'), $photo);

        $confirm = $client->get("/admin/foto/$photo/elimina");
        self::assertStringContainsString('Appartamento Rosa', $confirm->body);
        self::assertStringNotContainsString('Sì, elimina la foto', $confirm->body);
        $token = $this->tokenFor($client, '/admin/foto');
        $client->post("/admin/foto/$photo/elimina", ['_csrf' => $token]);
        self::assertNotNull((new MediaService($this->db))->find($photo));
        self::assertStringContainsString('è in uso', $client->get('/admin/foto')->body);
    }

    // === The apartment form =====================================================

    public function testTheFormShowsTheNewFieldsWithTheirHints(): void
    {
        $page = $this->loggedInClient()->get('/admin/appartamenti/' . $this->apartmentId());
        $body = $page->body;
        foreach (['floor', 'step_free', 'short_description_it', 'short_description_en'] as $field) {
            self::assertStringContainsString('name="' . $field . '"', $body);
        }
        self::assertStringContainsString('name="_version" value="1"', $body);
        self::assertStringContainsString('Servizi di questo appartamento', $body);
        self::assertStringContainsString('Piscina (non attivo: non compare sul sito)', $body);
        self::assertStringContainsString('name="amenity_ids[]"', $body);
        self::assertStringContainsString('solo dopo aver verificato di persona', $body, 'the accessibility warning');
        self::assertStringContainsString('Massimo 160 caratteri', $body);
        self::assertStringContainsString('Se la lasci vuota', $body);
        self::assertStringContainsString('Non indicato', $body);
        self::assertStringNotContainsString('<script', $body);
    }

    public function testTheFormSavesDetailsAndAmenities(): void
    {
        $client = $this->loggedInClient();
        $pool = $this->amenityId('Piscina');
        $fields = $this->editFields($client, 'margherita', [
            'floor' => 'Piano terra', 'step_free' => '1', 'short_description_it' => 'Una casa luminosa', 'short_description_en' => 'A bright home',
            'amenity_ids' => [(string) $pool],
        ]);
        $response = $client->post('/admin/appartamenti/' . $this->apartmentId(), $fields);
        self::assertSame(303, $response->status, $response->body);

        $row = $this->row('SELECT * FROM apartments WHERE slug = ?', ['margherita']);
        self::assertSame('Piano terra', $row['floor']);
        self::assertSame(1, (int) $row['step_free']);
        self::assertSame(2, (int) $row['row_version']);
        self::assertSame(1, (int) $this->scalar('SELECT COUNT(*) FROM apartment_amenities WHERE amenity_id = ?', [$pool]));

        $edit = $client->get('/admin/appartamenti/' . $this->apartmentId());
        self::assertMatchesRegularExpression('/id="f-amenity-' . $pool . '"[^>]*checked/', $edit->body);
        self::assertStringContainsString('value="Piano terra"', $edit->body);
        self::assertStringContainsString('<option value="1" selected>', $edit->body);
    }

    public function testErrorsAreShownNextToTheFieldsAndEverythingTypedIsKept(): void
    {
        $client = $this->loggedInClient();
        $fields = $this->editFields($client, 'margherita', [
            'max_guests' => '4', 'max_children' => '6', 'floor' => str_repeat('a', 60), 'step_free' => 'forse',
            'short_description_it' => str_repeat('b', 170), 'amenity_ids' => ['99999'], 'name' => 'Nome da non perdere',
        ]);
        $response = $client->post('/admin/appartamenti/' . $this->apartmentId(), $fields);
        self::assertSame(422, $response->status);
        foreach (['I bambini massimi non possono superare la capienza massima', 'Piano troppo lungo', 'Scelta non valida', 'Testo troppo lungo', 'Servizio non valido'] as $message) {
            self::assertStringContainsString($message, $response->body);
        }
        self::assertMatchesRegularExpression('/id="f-max_children"[^>]*aria-describedby="[^"]*err-max_children/', $response->body);
        self::assertStringContainsString('value="Nome da non perdere"', $response->body);
        self::assertSame('Margherita', $this->scalar('SELECT name FROM apartments WHERE slug = ?', ['margherita']));
    }

    public function testTwoTabsOnTheApartmentFormAreHandled(): void
    {
        $client = $this->loggedInClient();
        $first = $this->editFields($client, 'margherita', ['floor' => 'Primo piano']);
        $second = $this->editFields($client, 'margherita', ['floor' => 'Secondo piano', 'name' => 'Scritto nella seconda scheda']);

        self::assertSame(303, $client->post('/admin/appartamenti/' . $this->apartmentId(), $first)->status);
        $refused = $client->post('/admin/appartamenti/' . $this->apartmentId(), $second);
        self::assertSame(409, $refused->status);
        self::assertStringContainsString('Qualcun altro ha modificato questo appartamento', $refused->body);
        self::assertStringContainsString('value="Scritto nella seconda scheda"', $refused->body);
        self::assertSame('Primo piano', $this->scalar('SELECT floor FROM apartments WHERE slug = ?', ['margherita']));
        $noVersion = $second;
        unset($noVersion['_version']);
        self::assertSame(409, $client->post('/admin/appartamenti/' . $this->apartmentId(), $noVersion)->status, 'a form without a version is refused');
    }

    public function testDeactivatingAnApartmentWithFutureDemandAsksForConfirmation(): void
    {
        $client = $this->loggedInClient();
        $id = $this->apartmentId();
        // Dates relative to today (a public request cannot be more than two years ahead).
        [$bookingIn, $bookingOut] = $this->stay(100, 7);
        [$requestIn, $requestOut] = $this->stay(200, 4);
        $this->service->createManualBooking($this->manualInput($bookingIn, $bookingOut, ['apartment_id' => $id, 'adults' => 2]));
        $request = $this->service->createRequest($this->requestInput($requestIn, $requestOut, ['apartment_id' => $id]));
        $checksum = $this->db->query('CHECKSUM TABLE bookings, booking_requests')->fetchAll();

        // Without confirmation: nothing is saved and the page lists what is touched.
        $fields = $this->editFields($client, 'margherita', ['is_active' => '0', 'name' => 'Nome nuovo']);
        unset($fields['is_active']);
        $response = $client->post("/admin/appartamenti/$id", $fields);
        self::assertSame(409, $response->status);
        self::assertStringContainsString('questa modifica tocca richieste e prenotazioni che esistono già', $response->body);
        self::assertStringContainsString($request['reference'], $response->body);
        self::assertStringContainsString((new \DateTimeImmutable($bookingIn))->format('d/m/Y'), $response->body);
        self::assertStringContainsString('Ho capito, salva comunque', $response->body);
        self::assertStringContainsString('value="Nome nuovo"', $response->body, 'what was typed is kept');
        self::assertSame(1, (int) $this->scalar('SELECT is_active FROM apartments WHERE id = ?', [$id]));
        self::assertSame('Margherita', $this->scalar('SELECT name FROM apartments WHERE id = ?', [$id]));

        // With the box ticked: saved, and the history says so.
        $fields['confirm_consequences'] = '1';
        $saved = $client->post("/admin/appartamenti/$id", $fields);
        self::assertSame(303, $saved->status);
        self::assertSame(0, (int) $this->scalar('SELECT is_active FROM apartments WHERE id = ?', [$id]));
        self::assertSame($checksum, $this->db->query('CHECKSUM TABLE bookings, booking_requests')->fetchAll(), 'nothing that existed was changed');
        $audit = (string) $this->scalar("SELECT new_values FROM audit_log WHERE entity_type = 'apartment' AND action = 'updated' ORDER BY id DESC LIMIT 1");
        self::assertStringContainsString('"consequences_confirmed":2', $audit);
        self::assertStringContainsString('Appartamento modificato', $client->get('/admin/storico')->body);
    }

    public function testTheApartmentListShowsHowManyPhotosEach(): void
    {
        $this->gallery()->add($this->apartmentId('rosa'), $this->photo());
        $page = $this->loggedInClient()->get('/admin/appartamenti');
        self::assertStringContainsString('<th scope="col">Foto</th>', $page->body);
        self::assertStringContainsString('senza foto', $page->body);
    }

    // === The catalogue page =====================================================

    public function testTheCataloguePageListsTheSeededInactiveServices(): void
    {
        $page = $this->loggedInClient()->get('/admin/servizi');
        self::assertSame(200, $page->status);
        foreach (['Piscina', 'Posto auto', 'Terrazzo o portico', 'Televisione', 'Barbecue', 'Animali ammessi', 'Ricarica auto elettriche'] as $name) {
            self::assertStringContainsString($name, $page->body);
        }
        self::assertSame(7, substr_count($page->body, 'non attivo</td>'));
        self::assertStringContainsString('tutti non attivi', $page->body);
        self::assertStringContainsString('maxlength="60"', $page->body);
        self::assertStringContainsString('Da 2 a 60 caratteri', $page->body);
    }

    public function testAServiceIsAddedEditedMovedAndDeleted(): void
    {
        $client = $this->loggedInClient();
        $token = $this->tokenFor($client, '/admin/servizi');
        self::assertSame(303, $client->post('/admin/servizi', ['_csrf' => $token, 'name_it' => 'Lavatrice', 'name_en' => 'Washing machine', 'is_active' => '1'])->status);
        $id = $this->amenityId('Lavatrice');

        $edit = $client->get("/admin/servizi/$id");
        self::assertStringContainsString('value="Lavatrice"', $edit->body);
        self::assertSame(303, $client->post("/admin/servizi/$id", ['name_it' => 'Lavatrice', 'name_en' => 'Washer', 'is_active' => '0'] + $this->hiddenFields($edit->body))->status);
        self::assertSame('Washer', $this->scalar('SELECT name_en FROM amenities WHERE id = ?', [$id]));

        $client->post("/admin/servizi/$id/su", ['_csrf' => $token]);
        $names = array_column((new AmenityService($this->db))->all(), 'name_it');
        self::assertSame('Lavatrice', $names[6]);

        $confirm = $client->get("/admin/servizi/$id/elimina");
        self::assertStringContainsString('Non si può annullare', $confirm->body);
        self::assertSame(8, (int) $this->scalar('SELECT COUNT(*) FROM amenities'), 'looking at the page deletes nothing');
        self::assertSame(303, $client->post("/admin/servizi/$id/elimina", $this->hiddenFields($confirm->body))->status);
        self::assertSame(7, (int) $this->scalar('SELECT COUNT(*) FROM amenities'));
    }

    public function testBadServicesShowErrorsAndKeepWhatWasTyped(): void
    {
        $client = $this->loggedInClient();
        $token = $this->tokenFor($client, '/admin/servizi');
        $duplicate = $client->post('/admin/servizi', ['_csrf' => $token, 'name_it' => 'piscina', 'name_en' => '']);
        self::assertSame(422, $duplicate->status);
        self::assertStringContainsString('Esiste già un servizio con questo nome', $duplicate->body);
        self::assertStringContainsString('value="piscina"', $duplicate->body);
        self::assertStringContainsString('aria-invalid="true"', $duplicate->body);
        $short = $client->post('/admin/servizi', ['_csrf' => $token, 'name_it' => 'A', 'name_en' => 'x']);
        self::assertSame(422, $short->status);
        self::assertSame(2, substr_count($short->body, 'Nome non valido (da 2 a 60 caratteri).'), 'both names are reported');
        self::assertSame(7, (int) $this->scalar('SELECT COUNT(*) FROM amenities'));
    }

    public function testAServiceInUseCannotBeDeletedAndTheRefusalNamesTheApartments(): void
    {
        $client = $this->loggedInClient();
        $id = $this->assignAndActivate('rosa', 'Piscina');
        $this->assignAndActivate('mimosa', 'Piscina');

        $confirm = $client->get("/admin/servizi/$id/elimina");
        self::assertStringContainsString('è assegnato a: ', $confirm->body);
        self::assertStringContainsString('Rosa', $confirm->body);
        self::assertStringNotContainsString('Sì, elimina il servizio', $confirm->body);

        $token = $this->tokenFor($client, '/admin/servizi');
        $client->post("/admin/servizi/$id/elimina", ['_csrf' => $token]);
        self::assertNotFalse($this->row('SELECT id FROM amenities WHERE id = ?', [$id]));
        $page = $client->get('/admin/servizi');
        self::assertStringContainsString('Questo servizio è assegnato a: ', $page->body);
        self::assertStringContainsString('Mimosa', $page->body);
    }

    public function testTwoTabsOnAServiceAreHandledAndUnknownIdsAreNotFound(): void
    {
        $client = $this->loggedInClient();
        $id = $this->amenityId('Barbecue');
        $first = $this->hiddenFields($client->get("/admin/servizi/$id")->body);
        $second = $this->hiddenFields($client->get("/admin/servizi/$id")->body);
        self::assertSame(303, $client->post("/admin/servizi/$id", ['name_it' => 'Barbecue', 'name_en' => 'BBQ', 'is_active' => '1'] + $first)->status);
        $refused = $client->post("/admin/servizi/$id", ['name_it' => 'Barbecue', 'name_en' => 'Scritto dopo', 'is_active' => '1'] + $second);
        self::assertSame(409, $refused->status);
        self::assertStringContainsString('value="Scritto dopo"', $refused->body);
        self::assertSame('BBQ', $this->scalar('SELECT name_en FROM amenities WHERE id = ?', [$id]));

        $token = $this->tokenFor($client, '/admin/servizi');
        foreach (['/admin/servizi/999999', '/admin/servizi/abc', '/admin/servizi/999999/elimina'] as $path) {
            self::assertSame(404, $client->get($path)->status, "GET $path");
        }
        foreach (['/admin/servizi/999999', '/admin/servizi/999999/su', '/admin/servizi/999999/giu', '/admin/servizi/999999/elimina'] as $path) {
            self::assertSame(404, $client->post($path, ['_csrf' => $token])->status, "POST $path");
        }
    }

    public function testHtmlInServiceNamesIsShownAsText(): void
    {
        $client = $this->loggedInClient();
        $token = $this->tokenFor($client, '/admin/servizi');
        $client->post('/admin/servizi', ['_csrf' => $token, 'name_it' => '<script>alert(1)</script>', 'name_en' => '<b>Bold</b>', 'is_active' => '1']);
        $page = $client->get('/admin/servizi');
        self::assertStringNotContainsString('<script>alert', $page->body);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $page->body);
        $id = $this->amenityId('<script>alert(1)</script>');
        self::assertStringNotContainsString('<script>alert', $client->get("/admin/servizi/$id")->body);
        self::assertStringNotContainsString('<script>alert', $client->get('/admin/appartamenti/' . $this->apartmentId())->body);
    }

    // === The public site ========================================================

    public function testWithoutPhotosThePagesAreAsBefore(): void
    {
        $public = $this->client();
        foreach ([self::path('home'), self::path('apartments'), self::path('apartment', 'it', ['slug' => 'rosa'])] as $path) {
            $body = $public->get($path)->body;
            self::assertStringContainsString('photo-placeholder', $body, $path);
            self::assertStringContainsString('Fotografia in arrivo', $body, $path);
            self::assertStringNotContainsString('<picture', $body, $path);
            self::assertStringNotContainsString('og:image', $body, $path);
            self::assertStringNotContainsString('class="gallery"', $body, $path);
        }
        self::assertStringContainsString('name="twitter:card" content="summary"', $public->get(self::path('apartment', 'it', ['slug' => 'rosa']))->body);
    }

    public function testTheGalleryHasACoverLazyPicturesAndTheirDescriptions(): void
    {
        $rosa = $this->apartmentId('rosa');
        $ids = [$this->photo('Facciata del casale al mattino', 'Farmhouse front in the morning'), $this->photo('Il soggiorno con il camino'), $this->photo('La terrazza con vista sulle colline')];
        foreach ($ids as $id) {
            $this->gallery()->add($rosa, $id);
        }
        $it = $this->client()->get(self::path('apartment', 'it', ['slug' => 'rosa']));

        self::assertSame(200, $it->status);
        self::assertStringContainsString('<ul class="gallery">', $it->body);
        self::assertSame(3, substr_count($it->body, '<picture'));
        self::assertSame(1, substr_count($it->body, 'fetchpriority="high"'), 'only the first picture has high priority');
        self::assertSame(2, substr_count($it->body, 'loading="lazy"'), 'the others load lazily');
        self::assertSame(3, preg_match_all('/<img [^>]*width="\d+" height="\d+"/', $it->body), 'every picture declares its size');
        self::assertStringContainsString('alt="Facciata del casale al mattino"', $it->body);
        self::assertStringContainsString('alt="Il soggiorno con il camino"', $it->body);
        self::assertStringContainsString('type="image/webp"', $it->body);
        self::assertStringNotContainsString('photo-placeholder', $it->body, 'the placeholder is gone');
        self::assertLessThan(strpos($it->body, 'loading="lazy"'), strpos($it->body, 'fetchpriority="high"'), 'the cover comes first');

        // English: the English description when there is one, else the Italian one (a short label).
        $en = $this->client()->get(self::path('apartment', 'en', ['slug' => 'rosa']));
        self::assertStringContainsString('alt="Farmhouse front in the morning"', $en->body);
        self::assertStringContainsString('alt="Il soggiorno con il camino"', $en->body, 'no English text: the Italian one is used');
    }

    public function testTheVariantsOfAGalleryPhotoAreServed(): void
    {
        $id = $this->photo('Una foto servita dal sito');
        $this->gallery()->add($this->apartmentId('rosa'), $id);
        $body = $this->client()->get(self::path('apartment', 'it', ['slug' => 'rosa']))->body;
        self::assertSame(1, preg_match('#<img src="(/media/[0-9a-f]{2}/[0-9a-f]{32}-\d+\.jpg\?v=\d+)"#', $body, $m));
        $file = $this->client()->get($m[1]);
        self::assertSame(200, $file->status);
        self::assertStringStartsWith("\xFF\xD8", $file->body);
    }

    public function testAMissingFileGivesThePlaceholderNotAnError(): void
    {
        $id = $this->photo('Foto di cui sono spariti i file');
        $this->gallery()->add($this->apartmentId('rosa'), $id);
        foreach (MediaService::variantFiles((new MediaService($this->db))->find($id)) as $file) {
            unlink($file);
        }
        $page = $this->client()->get(self::path('apartment', 'it', ['slug' => 'rosa']));
        self::assertSame(200, $page->status);
        self::assertStringContainsString('photo-placeholder', $page->body);
        self::assertStringNotContainsString('<picture', $page->body);
        self::assertStringNotContainsString('og:image', $page->body);
        self::assertSame(200, $this->client()->get(self::path('apartments'))->status);
        self::assertSame(200, $this->client()->get(self::path('home'))->status);
    }

    public function testTheCoverIsOnTheCardsAndInTheSocialPreview(): void
    {
        $rosa = $this->apartmentId('rosa');
        $first = $this->photo('Copertina di Rosa al tramonto');
        $this->gallery()->add($rosa, $first);
        $this->gallery()->add($rosa, $this->photo('Seconda foto di Rosa'));

        foreach ([self::path('home'), self::path('apartments')] as $path) {
            $body = $this->client()->get($path)->body;
            self::assertSame(1, substr_count($body, '<picture'), "$path: one cover on the card of the apartment that has photos");
            self::assertStringContainsString('alt="Copertina di Rosa al tramonto"', $body);
            self::assertStringContainsString('photo-placeholder', $body, 'the other apartments keep the placeholder');
        }

        $page = $this->client()->get(self::path('apartment', 'it', ['slug' => 'rosa']));
        $key = (string) (new MediaService($this->db))->find($first)['file_key'];
        self::assertSame(1, preg_match('#<meta property="og:image" content="http://127\.0\.0\.1:\d+(/media/' . substr($key, 0, 2) . '/' . $key . '-\d+\.jpg)">#', $page->body, $m));
        self::assertLessThanOrEqual(1200, (int) preg_replace('/.*-(\d+)\.jpg$/', '$1', $m[1]), 'the variant is at most 1200 px wide');
        self::assertStringContainsString('name="twitter:card" content="summary_large_image"', $page->body);
        // Other apartments without photos still have no og:image.
        self::assertStringNotContainsString('og:image', $this->client()->get(self::path('apartment', 'it', ['slug' => 'mimosa']))->body);
        // And the structured data carries the image.
        self::assertSame(1, preg_match('#"image":"http://127\.0\.0\.1:\d+/media/#', $page->body));
    }

    public function testAnInactiveApartmentStaysNotFoundWhateverItHas(): void
    {
        $rosa = $this->apartmentId('rosa');
        $this->gallery()->add($rosa, $this->photo());
        $this->db->exec("UPDATE apartments SET is_active = 0 WHERE slug = 'rosa'");
        self::assertSame(404, $this->client()->get(self::path('apartment', 'it', ['slug' => 'rosa']))->status);
        self::assertStringNotContainsString('/media/', $this->client()->get(self::path('apartments'))->body);
    }

    public function testShortDescriptionsAppearOnTheCardsOnlyInTheLanguageThatHasThem(): void
    {
        $id = $this->apartmentId('rosa');
        $this->db->prepare("INSERT INTO apartment_translations (apartment_id, locale, short_description) VALUES (?, 'it', ?), (?, 'en', NULL)")
            ->execute([$id, 'Due camere con vista <sulle> colline', $id]);
        $it = $this->client()->get(self::path('apartments'))->body;
        self::assertStringContainsString('<p>Due camere con vista &lt;sulle&gt; colline</p>', $it);
        $en = $this->client()->get(self::path('apartments', 'en'))->body;
        self::assertStringNotContainsString('Due camere', $en, 'an Italian text is never put on an English page');
        self::assertStringContainsString('Due camere', $this->client()->get(self::path('home'))->body);
    }

    public function testAmenitiesFromTheCatalogueAreShownAndTheInactiveOnesAreNot(): void
    {
        $this->assignAndActivate('rosa', 'Piscina', 'Swimming pool');
        $this->assignAndActivate('rosa', 'Barbecue');
        // Posto auto is assigned but stays inactive.
        $parking = $this->amenityId('Posto auto');
        $current = array_map('strval', $this->db->query('SELECT amenity_id FROM apartment_amenities WHERE apartment_id = ' . $this->apartmentId('rosa'))->fetchAll(\PDO::FETCH_COLUMN));
        (new ApartmentAdminService($this->db))->update($this->apartmentId('rosa'), ['name' => 'Rosa', 'is_active' => '1', 'accepts_online_requests' => '1', 'management_mode' => 'direct', 'amenity_ids' => [...$current, (string) $parking]]);

        $it = $this->client()->get(self::path('apartment', 'it', ['slug' => 'rosa']))->body;
        self::assertStringContainsString('<li>Piscina</li>', $it);
        self::assertStringContainsString('<li>Barbecue</li>', $it);
        self::assertStringNotContainsString('Posto auto', $it);
        self::assertStringContainsString('apt-amenities', $it);

        $en = $this->client()->get(self::path('apartment', 'en', ['slug' => 'rosa']))->body;
        self::assertStringContainsString('<li>Swimming pool</li>', $en);
        self::assertStringContainsString('<li>Barbecue</li>', $en, 'no English name: the Italian one');
        self::assertStringContainsString('"amenityFeature"', $it);
        self::assertStringNotContainsString('Posto auto', $it);
    }

    public function testAnApartmentWithoutAmenitiesHasNoServicesSectionAndTheOldTextStillWorks(): void
    {
        self::assertStringNotContainsString('apt-amenities', $this->client()->get(self::path('apartment', 'it', ['slug' => 'rosa']))->body);

        $this->db->prepare("INSERT INTO apartment_translations (apartment_id, locale, amenities) VALUES (?, 'it', ?)")->execute([$this->apartmentId('rosa'), "Piscina\nCamino"]);
        $body = $this->client()->get(self::path('apartment', 'it', ['slug' => 'rosa']))->body;
        self::assertStringContainsString('<li>Camino</li>', $body, 'the old free-text list is used while no amenity is assigned');

        $this->assignAndActivate('rosa', 'Barbecue');
        $body = $this->client()->get(self::path('apartment', 'it', ['slug' => 'rosa']))->body;
        self::assertStringContainsString('<li>Barbecue</li>', $body);
        self::assertStringNotContainsString('<li>Camino</li>', $body, 'once amenities are assigned the old text is not used');
    }

    public function testFloorAndAccessibilityAreShownOnlyWhenStated(): void
    {
        $rosa = $this->apartmentId('rosa');
        $page = static fn (self $t): string => $t->client()->get(self::path('apartment', 'it', ['slug' => 'rosa']))->body;
        $body = $page($this);
        self::assertStringNotContainsString('Piano:', $body);
        self::assertStringNotContainsString('senza scale', $body);

        $this->db->prepare('UPDATE apartments SET floor = ?, step_free = 1 WHERE id = ?')->execute(['Piano terra <b>', $rosa]);
        $body = $page($this);
        self::assertStringContainsString('<li>Piano: Piano terra &lt;b&gt;</li>', $body);
        self::assertStringContainsString('<li>Accessibile senza scale</li>', $body);
        self::assertStringContainsString('Floor: Piano terra', $this->client()->get(self::path('apartment', 'en', ['slug' => 'rosa']))->body);
        self::assertStringContainsString('Step-free access', $this->client()->get(self::path('apartment', 'en', ['slug' => 'rosa']))->body);

        $this->db->exec('UPDATE apartments SET step_free = 0 WHERE id = ' . $rosa);
        self::assertStringContainsString('<li>Non accessibile senza scale</li>', $page($this));
    }

    public function testTheComparisonTableIsBuiltFromTheData(): void
    {
        // (the amenities go through the admin service, which saves the whole form: assign them first, then set the details)
        $this->assignAndActivate('rosa', 'Piscina');
        $this->assignAndActivate('rosa', 'Barbecue');
        $this->db->exec("UPDATE apartments SET max_guests = 4, bedrooms = 2, beds = 5, max_pets = 0, floor = 'Primo piano', indicative_price_cents = 8000 WHERE slug = 'rosa'");
        $this->db->exec("UPDATE apartments SET max_guests = 6, max_pets = 2 WHERE slug = 'mimosa'");

        $body = $this->client()->get(self::path('apartments'))->body;
        self::assertStringContainsString('<div class="table-wrap" role="region" aria-labelledby="compare-h" tabindex="0">', $body, 'scrolls inside its own container');
        self::assertStringContainsString('<caption class="visually-hidden">', $body);
        foreach (['Persone', 'Camere', 'Letti', 'Animali', 'Piano', 'Servizi principali', 'Prezzo da (a notte)'] as $header) {
            self::assertStringContainsString('<th scope="col">' . $header . '</th>', $body);
        }
        self::assertMatchesRegularExpression('#<th scope="row"><a href="/appartamenti/rosa">Rosa</a></th>\s*<td>4</td>\s*<td>2</td>\s*<td>5</td>\s*<td>Non ammessi</td>\s*<td>Primo piano</td>\s*<td>Piscina, Barbecue</td>#', $body);
        self::assertStringContainsString('<td>Fino a 2</td>', $body);
        self::assertStringContainsString('<span aria-hidden="true">—</span><span class="visually-hidden">non indicato</span>', $body, 'a missing value is a dash with a hidden "not stated"');

        $en = $this->client()->get(self::path('apartments', 'en'))->body;
        self::assertStringContainsString('<th scope="col">Bedrooms</th>', $en);
        self::assertStringContainsString('<td>Not allowed</td>', $en);
    }

    public function testTheComparisonTableNeedsAtLeastTwoApartments(): void
    {
        $this->db->exec("UPDATE apartments SET is_active = 0 WHERE slug <> 'rosa'");
        $body = $this->client()->get(self::path('apartments'))->body;
        self::assertStringNotContainsString('compare-h', $body);
        self::assertStringContainsString('Rosa', $body);
    }

    public function testTextsOfTheAdminAreEscapedOnThePublicPages(): void
    {
        $rosa = $this->apartmentId('rosa');
        $photo = $this->photo('<script>alert("a")</script> Veduta');
        $this->gallery()->add($rosa, $photo);
        $this->assignAndActivate('rosa', 'Piscina', '<b>Pool</b>');
        $this->db->prepare("INSERT INTO apartment_translations (apartment_id, locale, short_description) VALUES (?, 'it', ?)")->execute([$rosa, '"><img src=x onerror=alert(1)>']);

        foreach ([self::path('apartment', 'it', ['slug' => 'rosa']), self::path('apartment', 'en', ['slug' => 'rosa']), self::path('apartments'), self::path('home')] as $path) {
            $body = $this->client()->get($path)->body;
            self::assertStringNotContainsString('<script>alert', $body, $path);
            self::assertStringNotContainsString('<img src=x', $body, $path);
            self::assertStringNotContainsString('<b>Pool</b>', $body, $path);
        }
    }

    public function testTheDescriptionForSearchEnginesFallsBackToTheShortOneAndThenTheStartOfTheText(): void
    {
        $id = $this->apartmentId('rosa');
        $path = self::path('apartment', 'it', ['slug' => 'rosa']);
        $meta = fn (): string => (preg_match('/<meta name="description" content="([^"]*)">/', $this->client()->get($path)->body, $m) === 1) ? html_entity_decode($m[1], ENT_QUOTES) : '';

        self::assertSame('', $meta());
        $long = str_repeat('Una frase di prova molto lunga. ', 12);
        $this->db->prepare("INSERT INTO apartment_translations (apartment_id, locale, description) VALUES (?, 'it', ?)")->execute([$id, $long]);
        $fromText = $meta();
        self::assertSame(155, mb_strlen($fromText), 'the start of the description, 155 characters');
        self::assertStringEndsWith('…', $fromText);

        $this->db->prepare("UPDATE apartment_translations SET short_description = ? WHERE apartment_id = ? AND locale = 'it'")->execute(['Descrizione breve per le schede', $id]);
        self::assertSame('Descrizione breve per le schede', $meta());

        $this->db->prepare("UPDATE apartment_translations SET meta_description = ? WHERE apartment_id = ? AND locale = 'it'")->execute(['Descrizione per Google', $id]);
        self::assertSame('Descrizione per Google', $meta());
    }

    public function testPublicPagesAreStillFastToBuildWithManyPhotos(): void
    {
        // Photos and amenities of all the apartments are read with two queries however many there are (see the integration test);
        // here the pages simply keep answering with every apartment dressed.
        foreach (['margherita', 'girasole', 'rosa', 'mimosa', 'ciclamino', 'viola'] as $slug) {
            $this->gallery()->add($this->apartmentId($slug), $this->photo('Foto di ' . $slug . ' in giardino'));
        }
        foreach ([self::path('home'), self::path('apartments'), self::path('apartments', 'en')] as $path) {
            $response = $this->client()->get($path);
            self::assertSame(200, $response->status, $path);
            self::assertSame(6, substr_count($response->body, '<picture'), $path);
        }
        self::assertStringStartsWith(MediaPaths::publicRoot(), MediaPaths::variantDir((string) $this->scalar('SELECT file_key FROM media LIMIT 1')));
    }
}
