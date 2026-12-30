<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Site\Routes;
use LaVolta\Service\ApartmentGalleryService;
use LaVolta\Service\MediaService;
use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\MediaHttpTestCase;

/** The gallery of an apartment over real HTTP: its admin page and what the public site shows. */
final class ApartmentPhotosHttpTest extends MediaHttpTestCase
{
    private const APARTMENTS = 'lavolta-appartamenti';
    private const ROSA = '/appartamenti/rosa';
    private const ROSA_EN = '/en/apartments/rosa';
    private const PUBLIC_PAGES = ['/', '/en', '/appartamenti', '/en/apartments'];

    // === Helpers ================================================================

    /** A generated photograph in the library, made by the service itself. */
    private function photo(string $alt = 'Soggiorno con camino acceso', string $altEn = '', int $width = 800, int $height = 600): int
    {
        static $n = 0;
        $n++;
        return (new MediaService($this->db))->upload(
            ['name' => 'p.jpg', 'tmp_name' => $this->fx->jpeg($width + $n, $height, "h{$n}.jpg"), 'error' => 0, 'size' => 1],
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

    private function path(string $slug, string $extra = ''): string
    {
        return self::adminPath(self::APARTMENTS, '&id=' . $this->apartmentId($slug) . $extra);
    }

    private function screen(string $slug): HttpResponse
    {
        return $this->admin->get($this->path($slug));
    }

    /** Sends a gallery form of the page of an apartment. @param array<string, string> $values */
    private function act(string $slug, string $kind, array $values = []): HttpResponse
    {
        return $this->submit($this->admin, $this->form($this->admin, $this->path($slug), 'lavolta_form', $kind), $values);
    }

    private function visit(string $path): string
    {
        $response = $this->client()->get($path);
        self::assertSame(200, $response->status, $path);
        return $response->body;
    }

    // === Access =================================================================

    public function testTheGalleryActionsNeedLoginItsOwnNonceAndThisSite(): void
    {
        $this->gallery()->add($this->apartmentId('rosa'), $this->photo('Prima foto di Rosa'));
        $this->gallery()->add($this->apartmentId('rosa'), $this->photo('Seconda foto di Rosa'));
        $this->photo('Foto ancora da aggiungere');
        $forms = [];
        foreach (['photo_add', 'photo_up', 'photo_down', 'photo_remove'] as $kind) {
            $forms[$kind] = $this->form($this->admin, $this->path('rosa'), 'lavolta_form', $kind);
        }
        $other = $this->form($this->admin, $this->path('rosa'), 'lavolta_form', 'apartment_update')->fields['_lavolta_nonce'];
        $before = $this->snapshot();

        foreach ($forms as $kind => $form) {
            $without = $form->fields;
            unset($without['_lavolta_nonce']);
            self::assertSame(302, $this->client()->post($form->action, $form->fields)->status, "$kind anonymous");
            self::assertSame(403, $this->editorClient()->post($form->action, $form->fields)->status, "$kind editor");
            self::assertSame(403, $this->admin->post($form->action, $without)->status, "$kind: no nonce");
            self::assertSame(403, $this->admin->post($form->action . '&_lavolta_nonce=' . $form->fields['_lavolta_nonce'], $without)->status, "$kind: nonce in the address");
            self::assertSame(403, $this->admin->post($form->action, ['_lavolta_nonce' => $other] + $form->fields)->status, "$kind: nonce of another action");
            self::assertSame(403, $this->admin->post($form->action, $form->fields, ['Origin' => 'https://altrove.example'])->status, "$kind: other site");
            self::assertSame(403, $this->admin->post($this->path('mimosa'), $form->fields)->status, "$kind: nonce of another apartment");
        }
        $this->assertDatabaseUnchanged($before, 'refused requests change nothing');
    }

    // === Gallery in the admin ===================================================

    public function testThePhotosOfAnApartmentAreManagedFromItsPage(): void
    {
        [$a, $b, $c] = [$this->photo('Prima foto di Rosa'), $this->photo('Seconda foto di Rosa'), $this->photo('Terza foto di Rosa')];
        $page = $this->screen('rosa');
        self::assertStringContainsString('Foto (0 di 20)', $page->body);
        self::assertStringContainsString('Nessuna foto in questa galleria', $page->body);
        self::assertStringContainsString('<option value="' . $a . '">', $page->body);

        foreach ([$a, $b, $c] as $media) {
            $response = $this->act('rosa', 'photo_add', ['media_id' => (string) $media]);
            self::assertSame(303, $response->status);
            self::assertStringContainsString('page=lavolta-appartamenti&id=' . $this->apartmentId('rosa'), (string) $response->location());
        }
        self::assertSame([$a, $b, $c], $this->order('rosa'));
        $page = $this->screen('rosa');
        self::assertStringContainsString('Foto (3 di 20)', $page->body);
        self::assertStringContainsString('<strong>Copertina</strong> · foto n. ' . $a, $page->body);
        self::assertStringContainsString('Prima foto di Rosa', $page->body);
        self::assertStringContainsString('manca EN', $page->body);

        $entries = array_column($this->gallery()->gallery($this->apartmentId('rosa')), 'entry_id', 'id');
        self::assertSame(303, $this->act('rosa', 'photo_up', ['entry_id' => (string) $entries[$c]])->status);
        self::assertSame([$a, $c, $b], $this->order('rosa'));
        self::assertSame(303, $this->act('rosa', 'photo_down', ['entry_id' => (string) $entries[$a]])->status);
        self::assertSame([$c, $a, $b], $this->order('rosa'));
        $removed = $this->act('rosa', 'photo_remove', ['entry_id' => (string) $entries[$b]]);
        self::assertSame(303, $removed->status);
        self::assertStringContainsString('Foto tolta dalla galleria (resta nella libreria).', $this->follow($removed)->body);
        self::assertSame([$c, $a], $this->order('rosa'));
        self::assertNotNull((new MediaService($this->db))->find($b), 'the photo is still in the library');
    }

    public function testChangingTheIdsInAFormCannotReachAnotherApartmentsGallery(): void
    {
        $photo = $this->photo('Foto di Rosa soltanto');
        $other = $this->photo('Foto di Mimosa soltanto');
        $this->gallery()->add($this->apartmentId('rosa'), $photo);
        $this->gallery()->add($this->apartmentId('mimosa'), $other);
        $this->gallery()->add($this->apartmentId('mimosa'), $this->photo('Seconda foto di Mimosa'));
        $entry = (string) $this->gallery()->gallery($this->apartmentId('rosa'))[0]['entry_id'];
        $mimosa = $this->order('mimosa');

        foreach (['photo_up', 'photo_down', 'photo_remove'] as $kind) {
            $response = $this->act('mimosa', $kind, ['entry_id' => $entry]);
            self::assertSame(409, $response->status, $kind);
            self::assertStringContainsString('Foto non trovata in questa galleria', $response->body);
        }
        self::assertSame([$photo], $this->order('rosa'), 'Rosa is untouched');
        self::assertSame($mimosa, $this->order('mimosa'));
    }

    public function testBadIdsAndRefusalsInGalleryActions(): void
    {
        $first = $this->photo('Prima foto di Rosa');
        $this->gallery()->add($this->apartmentId('rosa'), $first);
        $this->photo('Foto ancora da aggiungere');

        foreach (['abc', '0', '-1', ''] as $entry) {
            self::assertSame(404, $this->act('rosa', 'photo_remove', ['entry_id' => $entry])->status, "entry '$entry'");
        }
        $add = $this->form($this->admin, $this->path('rosa'), 'lavolta_form', 'photo_add');
        foreach (['999999', 'abc'] as $media) {
            $response = $this->submit($this->admin, $add, ['media_id' => $media]);
            self::assertSame(422, $response->status, $media);
            self::assertStringContainsString('Foto non trovata nella libreria', $response->body);
            self::assertStringContainsString('aria-describedby="err-media_id"', $response->body);
        }
        $twice = $this->submit($this->admin, $add, ['media_id' => (string) $first]);
        self::assertSame(409, $twice->status);
        self::assertStringContainsString('Questa foto è già nella galleria.', $twice->body);
        self::assertSame([$first], $this->order('rosa'));
    }

    public function testAGalleryHoldsTwentyPhotosAtMost(): void
    {
        $rosa = $this->apartmentId('rosa');
        for ($i = 1; $i <= 19; $i++) {
            $this->gallery()->add($rosa, $this->photo("Foto numero $i di Rosa", '', 60, 40));
        }
        $last = $this->photo('La ventesima foto', '', 60, 40);
        $extra = $this->photo('La ventunesima foto', '', 60, 40);
        $add = $this->form($this->admin, $this->path('rosa'), 'lavolta_form', 'photo_add');
        self::assertSame(303, $this->submit($this->admin, $add, ['media_id' => (string) $last])->status);

        $refused = $this->submit($this->admin, $add, ['media_id' => (string) $extra]);
        self::assertSame(409, $refused->status);
        self::assertStringContainsString('La galleria ha già 20 foto: toglierne una prima di aggiungerne altre.', $refused->body);
        self::assertStringContainsString('il massimo: toglierne una', $refused->body);
        self::assertStringNotContainsString('value="photo_add"', $refused->body);
        self::assertCount(20, $this->order('rosa'));
    }

    public function testAPhotoInUseCannotBeDeletedFromTheLibraryPage(): void
    {
        $photo = $this->photo('Foto che è in uso');
        $form = $this->deleteForm($photo); // as it was before the photograph was used
        $this->gallery()->add($this->apartmentId('rosa'), $photo);

        $confirm = $this->photoPage("&id=$photo&view=elimina");
        self::assertStringContainsString('Appartamento Rosa', $confirm->body);
        self::assertStringNotContainsString('value="media_delete"', $confirm->body);
        self::assertSame(303, $this->submit($this->admin, $form, [])->status);
        self::assertNotNull((new MediaService($this->db))->find($photo));
        self::assertStringContainsString('in uso', $this->photoPage()->body);
    }

    public function testTheApartmentListShowsHowManyPhotosEach(): void
    {
        $this->gallery()->add($this->apartmentId('rosa'), $this->photo());
        $this->gallery()->add($this->apartmentId('rosa'), $this->photo());
        $body = $this->page(self::APARTMENTS)->body;
        self::assertStringContainsString('<th scope="col">Foto</th>', $body);
        self::assertMatchesRegularExpression('#<td>rosa</td>(?:(?!</tr>).)*<td>2</td>\s*<td><a #s', $body);
        self::assertSame(5, substr_count($body, 'senza foto'));
    }

    // === The public site ========================================================

    public function testWithoutPhotosThePagesAreAsBefore(): void
    {
        foreach (['/', '/appartamenti', self::ROSA] as $path) {
            $body = $this->visit($path);
            self::assertStringContainsString('photo-placeholder', $body, $path);
            self::assertStringContainsString('Fotografia in arrivo', $body, $path);
            self::assertStringNotContainsString('<picture', $body, $path);
            self::assertStringNotContainsString('og:image', $body, $path);
            self::assertStringNotContainsString('class="gallery"', $body, $path);
        }
        self::assertStringContainsString('name="twitter:card" content="summary"', $this->visit(self::ROSA));
    }

    public function testTheGalleryHasACoverLazyPicturesAndTheirDescriptions(): void
    {
        $rosa = $this->apartmentId('rosa');
        foreach ([['Facciata del casale al mattino', 'Farmhouse front in the morning'], ['Il soggiorno con il camino', ''], ['La terrazza con vista sulle colline', '']] as [$it, $en]) {
            $this->gallery()->add($rosa, $this->photo($it, $en));
        }
        $it = $this->visit(self::ROSA);

        self::assertStringContainsString('<ul class="gallery">', $it);
        self::assertStringContainsString('>Foto</h2>', $it);
        self::assertSame(3, substr_count($it, '<picture'));
        self::assertSame(1, substr_count($it, 'fetchpriority="high"'), 'only the first picture has high priority');
        self::assertSame(2, substr_count($it, 'loading="lazy"'), 'the others load lazily');
        self::assertSame(3, preg_match_all('/<img [^>]*width="\d+" height="\d+"/', $it), 'every picture declares its size');
        self::assertStringContainsString('alt="Facciata del casale al mattino"', $it);
        self::assertStringContainsString('alt="Il soggiorno con il camino"', $it);
        self::assertStringContainsString('type="image/webp"', $it);
        self::assertStringNotContainsString('photo-placeholder', $it, 'the placeholder is gone');
        self::assertLessThan(strpos($it, 'loading="lazy"'), strpos($it, 'fetchpriority="high"'), 'the cover comes first');

        // English: the English description when there is one, else the Italian one (a short label).
        $en = $this->visit(self::ROSA_EN);
        self::assertStringContainsString('alt="Farmhouse front in the morning"', $en);
        self::assertStringNotContainsString('Facciata del casale', $en);
        self::assertStringContainsString('alt="Il soggiorno con il camino"', $en, 'no English text: the Italian one is used');
        self::assertStringContainsString('>Photos</h2>', $en);
    }

    public function testThePagesNameOnlyPublicFilesOfThisSiteAndNeverTheMaster(): void
    {
        $id = $this->photo('<script>alert("a")</script> Veduta');
        $this->gallery()->add($this->apartmentId('rosa'), $id);
        $key = (string) (new MediaService($this->db))->find($id)['file_key'];

        foreach ([self::ROSA, self::ROSA_EN, ...self::PUBLIC_PAGES] as $path) {
            $body = $this->visit($path);
            self::assertStringNotContainsString('<script>alert', $body, $path);
            self::assertStringNotContainsString('lavolta-storage', $body, $path);
            self::assertStringNotContainsString($key . '.jpg', $body, "$path: the master has no width in its name");
            preg_match_all('#(?:src|srcset)="([^"]+)"#', $body, $m);
            foreach ($m[1] as $list) {
                foreach (explode(', ', $list) as $address) {
                    if (str_contains($address, '/wp-content/themes/lavolta/assets/')) {
                        continue; // the script and the drawings of the theme
                    }
                    self::assertStringStartsWith(self::PUBLIC_URL . '/', $address, $path);
                }
            }
        }
    }

    public function testTheVariantsOfAGalleryPhotoAreServed(): void
    {
        $this->gallery()->add($this->apartmentId('rosa'), $this->photo('Una foto servita dal sito'));
        $response = $this->client()->get(self::ROSA);
        self::assertSame(1, preg_match('#<img src="(' . self::PUBLIC_URL . '/[0-9a-f]{2}/[0-9a-f]{32}-\d+\.jpg\?v=\d+)"#', $response->body, $m));
        $file = $this->client()->get($m[1]);
        self::assertSame(200, $file->status);
        self::assertStringStartsWith("\xFF\xD8", $file->body);
        self::assertStringContainsString("img-src 'self' data:;", (string) $response->header('Content-Security-Policy'));
    }

    public function testAMissingFileGivesThePlaceholderNotAnError(): void
    {
        $id = $this->photo('Foto di cui sono spariti i file');
        $this->gallery()->add($this->apartmentId('rosa'), $id);
        foreach (MediaService::variantFiles((new MediaService($this->db))->find($id)) as $file) {
            unlink($file);
        }
        $body = $this->visit(self::ROSA);
        self::assertStringContainsString('photo-placeholder', $body);
        self::assertStringNotContainsString('<picture', $body);
        self::assertStringNotContainsString('og:image', $body);
        $this->visit('/appartamenti');
        $this->visit('/');
    }

    public function testADeletedPhotoLeavesThePageWhole(): void
    {
        $rosa = $this->apartmentId('rosa');
        $first = $this->photo('La copertina che sparirà');
        $second = $this->photo('La foto che resta');
        $this->gallery()->add($rosa, $first);
        $this->gallery()->add($rosa, $second);
        $this->gallery()->remove($rosa, (int) $this->gallery()->gallery($rosa)[0]['entry_id']);
        (new MediaService($this->db))->delete($first);

        $body = $this->visit(self::ROSA);
        self::assertSame(1, substr_count($body, '<picture'));
        self::assertStringContainsString('alt="La foto che resta"', $body);
        self::assertStringNotContainsString('La copertina che sparirà', $body);
    }

    public function testTheCoverIsOnTheCardsAndInTheSocialPreview(): void
    {
        $rosa = $this->apartmentId('rosa');
        $first = $this->photo('Copertina di Rosa al tramonto', '', 2000, 1200);
        $this->gallery()->add($rosa, $first);
        $this->gallery()->add($rosa, $this->photo('Seconda foto di Rosa'));

        foreach (['/', '/appartamenti'] as $path) {
            $body = $this->visit($path);
            self::assertSame(1, substr_count($body, '<picture'), "$path: one cover on the card of the apartment that has photos");
            self::assertStringContainsString('alt="Copertina di Rosa al tramonto"', $body);
            self::assertStringContainsString('photo-placeholder', $body, 'the other apartments keep the placeholder');
            self::assertStringNotContainsString('og:image', $body, $path);
        }
        // The list opens with its cards: the first cover is the first picture. On the home page it is far down.
        self::assertSame(1, substr_count($this->visit('/appartamenti'), 'fetchpriority="high"'));
        self::assertStringNotContainsString('fetchpriority', $this->visit('/'));

        $page = $this->visit(self::ROSA);
        $key = (string) (new MediaService($this->db))->find($first)['file_key'];
        $url = self::BASE_URL . self::PUBLIC_URL . '/' . substr($key, 0, 2) . '/' . $key . '-1200.jpg';
        self::assertStringContainsString('<meta property="og:image" content="' . $url . '">', $page);
        self::assertStringContainsString('<meta property="og:image:width" content="1200">', $page);
        $row = (new MediaService($this->db))->find($first);
        self::assertStringContainsString('<meta property="og:image:height" content="' . (int) round($row['height'] * 1200 / $row['width']) . '">', $page);
        self::assertStringContainsString('name="twitter:card" content="summary_large_image"', $page);
        self::assertStringContainsString('"image":"' . $url . '"', $page);
        self::assertStringNotContainsString('og:image', $this->visit('/appartamenti/mimosa'));
    }

    public function testAFullGalleryCostsNoMoreQueriesThanOnePhoto(): void
    {
        $rosa = $this->apartmentId('rosa');
        $this->gallery()->add($rosa, $this->photo('Foto numero 1 di Rosa', '', 60, 40));
        $one = $this->queriesOf(self::ROSA);
        for ($i = 2; $i <= 20; $i++) {
            $this->gallery()->add($rosa, $this->photo("Foto numero $i di Rosa", '', 60, 40));
        }
        self::assertSame(20, substr_count($this->visit(self::ROSA), '<picture'));
        self::assertSame($one, $this->queriesOf(self::ROSA), 'no query per photograph');
    }

    /**
     * Statements the database server received while the page was built. The counter is of the whole server: the
     * smallest of several readings leaves out what something else did in the meantime.
     */
    private function queriesOf(string $path): int
    {
        $total = fn (): int => (int) $this->db->query("SHOW GLOBAL STATUS LIKE 'Questions'")->fetch(\PDO::FETCH_NUM)[1];
        $this->visit($path); // what a first visit computes and keeps
        $counts = [];
        for ($i = 0; $i < 7; $i++) {
            $before = $total();
            $this->visit($path);
            $counts[] = $total() - $before;
        }
        return min($counts);
    }

    public function testTheResultsShowTheCoverOfEachApartmentAndStayLight(): void
    {
        $this->gallery()->add($this->apartmentId('rosa'), $this->photo('Copertina di Rosa', 'Cover of Rosa', 1700, 1100));
        $this->gallery()->add($this->apartmentId('rosa'), $this->photo('Seconda foto di Rosa', '', 1700, 1100));
        foreach (['it' => 'Copertina di Rosa', 'en' => 'Cover of Rosa'] as $locale => $alt) {
            $path = Routes::path('request', $locale) . '?check_in=2027-06-10&check_out=2027-06-17&adults=2';
            $body = $this->visit($path);

            self::assertSame(1, substr_count($body, '<picture'), "$locale: the cover only");
            self::assertStringContainsString('alt="' . $alt . '"', $body);
            self::assertStringNotContainsString('Seconda foto', $body);
            // The apartments without a photograph keep the placeholder.
            self::assertGreaterThan(0, substr_count($body, 'class="photo-placeholder'));
            self::assertLessThan(22 * 1024, strlen($body), "$locale: too heavy");
        }
    }

    public function testPagesWithPhotosStayLight(): void
    {
        // The worst case: four widths per photograph and the longest descriptions, in a full gallery and on every card.
        $alt = str_pad('Soggiorno dell’appartamento con camino e divano ', 150, 'e travi a vista ');
        $alt = mb_substr($alt, 0, 150);
        $rosa = $this->apartmentId('rosa');
        for ($i = 1; $i <= 20; $i++) {
            $this->gallery()->add($rosa, $this->photo($alt, $alt, 1700, 1100));
        }
        foreach (['margherita', 'girasole', 'mimosa', 'ciclamino', 'viola'] as $slug) {
            $this->gallery()->add($this->apartmentId($slug), $this->photo($alt, $alt, 1700, 1100));
        }
        foreach ([self::ROSA => 20, self::ROSA_EN => 20, '/' => 6, '/appartamenti' => 6, '/en/apartments' => 6] as $path => $photos) {
            $body = $this->visit($path);
            self::assertSame($photos, substr_count($body, '<picture'), $path);
            // 1 KB for each photograph the page names, shown or opened by the viewer.
            $named = max($photos, substr_count($body, 'data-photo='));
            self::assertLessThan((20 + $named) * 1024, strlen($body), "$path is too heavy");
        }
    }
}
