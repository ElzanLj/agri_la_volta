# Fase WP 8: progetto di dettaglio («Grafica del sito definitivo»)

> Progetto di `wp-architect` del 2026-12-29 sul ramo `fase-wp-08-grafica` (da `7948759`, con le fasi WP 0–7). Salvato e controllato a campione da Claude (`SecurityHeaders.php:13`, `0002_seed.sql` `max_guests` NULL, `0001_schema.sql:82` CHECK `provenance_declared = 1`: confermati). Le risposte alle domande sono in fondo, in «Risposte».

## Decisione dell'utente (vincolante)

- Il mockup `docs/mockup-sito-v2/` (di Martina, 28/12/2026) **è il sito finale**: stile, impaginazione, forme, colori, caratteri, ordine delle sezioni, menu, testi IT/EN e comportamento si prendono dal mockup. Sostituisce `docs/mockup-sito-pubblico/` come riferimento.
- Ciò che nel mockup manca (dati legali, pagine non disegnate: singolo appartamento, `/appartamenti`, privacy, cookie, 404, 503, ricevuta) si prende dal sito attuale. I prezzi del mockup sono provvisori e **non si caricano**: vengono dal Listino.
- **Tutto modificabile in WordPress**: testi, titoli, sezioni, foto, video, servizi, luoghi, recapiti, dati legali, mappa, marchio. I testi del mockup sono il contenuto iniziale. Nei template restano solo le etichette di interfaccia.
- Il mockup è fuori da Git (`.git/info/exclude`): contiene foto e video reali, alcuni senza permesso.

## Novità emerse dal progetto

1. CSP pubblica oggi `style-src 'self' 'unsafe-inline'`, ma nessuna pagina pubblica usa più stili in linea (`PublicPagesTest.php:146`): si può stringere a `style-src 'self'` (domanda 16).
2. Caratteri e licenze vanno copiati nel tema (tracciato). Foto e video restano fuori dal repository.
3. Foto «da verificare»: lo schema obbliga `provenance_declared = 1`; serve un campo nuovo (migrazione nuova).
4. Messaggi senza prenotazione: vincolo nuovo su `email_outbox` (tolto e rimesso in migrazione nuova) e colonna di collegamento.
5. I «Servizi» della home non sono gli `amenities` (quelli sono per appartamento).
6. Dati mockup ↔ sito attuale:
   - cellulare 335 676 1181 nel mockup, +39 338 577 2918 nel vecchio sito (`legacy/.../ContactUs.jsx`, `DoveSiamo.jsx`, commit `523dbd2^`);
   - indirizzo «Località Marzano 74, 43039» nel mockup, «Marzano, Salsomaggiore Terme (PR)» nel vecchio;
   - email `info@agriturismolavolta.com` come SPEC §1 e `.env.example` (il vecchio piè di pagina diceva `.it`);
   - P.IVA 02331450342 e REA 229178 coincidono; CIN `IT034032B5ZNNK7ZX8` nuovo;
   - nel vecchio database locale ci sono telefoni, P.IVA e REA mai importati (`MISSING_DATA.md:110`): confronto con `wp lavolta import legacy --dry-run`, mai `--apply`.
7. Capienze vuote: il mockup dice Mimosa e Viola 4, gli altri «6 da confermare».
8. Contrasti con la SPEC: §22 (carosello automatico, video di sfondo, parole che si accendono, parallasse), §8.7 (manca il riepilogo prima dell'invio), §19 (manca WhatsApp), §27 (manca la breadcrumb), §33 (video di 4 MB subito).
9. «Verifica disponibilità» è una rotta virtuale, non una pagina WordPress: i titoli sono etichette in `content/*.php`.
10. Home con modulo in cache: il token vale 2 ore; oltre, il modulo va rimandato una volta.
11. «Il totale comprende la pulizia finale» e «a notte per due» non si scrivono fisse: si ricavano dal calcolo o si tolgono.

## 0. Sintesi

- Il sito pubblico diventa il mockup v2.
- Restano invariati: URL, lingua, SEO, 404 e 503 (fase 4); logica di prenotazione, prezzi e disponibilità; antispam, token, origine, limite 6/ora, deduplica, niente cache (fase 5); pipeline foto, «`post_content` mai stampato», lettore dei blocchi (fase 6); privacy (fase 7).
- Contenuto editoriale dal pannello: editor a blocchi con schemi bloccati (home, storia, dintorni); blocchi propri a campi per servizi, luoghi, foto; Sito › Foto per foto e video; Impostazioni per recapiti, dati legali, mappa, marchio; Appartamenti per descrizioni, capienze, gallerie; Listino per i prezzi.
- Testi del mockup = contenuto iniziale scritto una volta, mai sopra testi già modificati.
- Un solo JS (`assets/site.js`, `defer`, nessuna libreria, nessuna build); sito e moduli funzionano senza.
- Novità: verifica disponibilità a pagina unica; «Scriveteci» a due strade; video mp4 ripulito senza ricodifica; foto «da verificare»; comando di sviluppo che carica le foto del mockup su 8081 via `MediaService`.
- Migrazioni nuove `0004`, `0005`, `0006`; nessuna modifica alle esistenti.

## 1. Mappa: mockup, URL e fonte dei dati

| Mockup | URL IT / EN | Modificabile da | Note |
|---|---|---|---|
| Intestazione (hamburger, Galleria, Appartamenti, Dintorni, marchio, Richiedi, EN) | tutte | etichette `content/*.php`; marchio `ViewData::SITE_NAME` | lingua via `ViewData::switchUrl()`; voci verso ancore solo se la sezione esiste |
| Menu a scomparsa (7 voci + 2 telefoni + lingua) | tutte | etichette; telefoni da Impostazioni | senza JS con `:target`; WhatsApp se configurato (SPEC §19) |
| `eroe` (h1, intro, video, «Guarda il video», barra date/ospiti) | `/` · `/en` | meta box home: sopratitolo (`_lavolta_kicker`, nuovo), titolo (`_lavolta_heading`), intro (riassunto), poster (immagine in evidenza), video di sfondo e completo (B) | barra = GET verso `request` (domanda 5) |
| `parla` «Benvenuti» | home | schema `lavolta/welcome` | parola fantasma `aria-hidden` |
| `sfila` «Galleria foto» | home `#galleria` | schema `lavolta/gallery` (titolo + `lavolta/photos`, max 20) | rapporto da `width`/`height`, niente `--r` in linea |
| `perno` «Appartamenti» | home `#appartamenti` | schema `lavolta/apartments` (titolo, testo); schede da Appartamenti; prezzo dal Listino (domanda 3) | colore per slug (`card-<slug>`) |
| `servizi` | home `#servizi` | schema `lavolta/services` con `lavolta/service` (nome ≤ 60, testo ≤ 200) | non gli `amenities` |
| `vista` «Le colline» | home | schema `lavolta/band` (sopratitolo, titolo, testo, link, foto) | link solo `https` o percorso di `Routes` |
| `vasca` «La piscina» | home, storia | schema `lavolta/feature` (titolo, testo, nota, foto, link) | |
| `mosaico` | home `#sala` | schema `lavolta/mosaic`: 3 riquadri con «Mostra il cellulare» | numero da Impostazioni |
| Dove siamo | home, `/contatti`, richiesta | indirizzo e `maps_url` da Impostazioni; titolo da sezione `lavolta/where` di Contatti; mappa = asset del tema sostituibile con foto (`map_media_id`) | attribuzione OSM col disegno |
| Scriveteci | home, `/contatti`, richiesta | titolo = `post_title`, testo = riassunto di Contatti | §5 |
| Piè di pagina | tutte | indirizzo, telefoni, email, ragione sociale, P.IVA, REA, **CIN**, **marchio** (`footer_mark_media_id`) | firma = `SITE_NAME` |
| La nostra storia | `/agriturismo` · `/en/the-farm` | titolo, riassunto, immagine in evidenza; `lavolta/section` («detto» o scacchi), `lavolta/feature` | |
| Dintorni | `/dintorni` · `/en/around-us` | titolo, riassunto, immagine in evidenza; `lavolta/places` con `lavolta/place` (nome ≤ 40, luogo ≤ 80, cosa fare ≤ 80, testo ≤ 400, minuti 0–240 o km 0–100, foto) | credito e link dalla foto |
| Verifica disponibilità | `/richiedi-disponibilita` · `/en/request-availability` | etichette; prezzi dal Listino; appartamenti dal pannello | §4 |
| Non disegnate (`/appartamenti`, `/appartamenti/{slug}`, privacy, cookie, 404, 503, ricevuta) | invariati | come oggi | costruite con i componenti del mockup |

## 2. Contenuti modificabili

**Due tipi di sezione, entrambi letti come dati:**
1. **Schemi di blocchi core bloccati**: `core/group` `contentOnly` con classi `lv-section lv-kind-<tipo>` (`welcome`, `gallery`, `apartments`, `services`, `band`, `feature`, `mosaic`, `where`, `section`). `BlockContent` legge per ruolo e restituisce `kind` + campi.
2. **Blocchi propri a campi** solo per elementi ripetuti: `lavolta/photos`, `lavolta/service`, `lavolta/place`. `register_block_type` con schema di attributi, salvataggio `null`, interfaccia in script solo nell'editor (`wp.element`, `TextControl`, `MediaUpload`), nessuna build; `InnerBlocks` solo col figlio previsto.

**Lettura:** `BlockContent::load` → `sections: list<{kind, …}>`; template `template-parts/sections/<kind>.php` sempre con `e()`; tipo sconosciuto ignorato e segnalato in «Sito › Pagine».

**Salvataggio (`BlockRules` esteso):** tipi ammessi per pagina (home: tutti tranne `where`; farm: `section`, `feature`; around: `places`, `section`; contact: solo `where`; privacy e cookie come oggi); `apartments` max una volta; lunghezze e numeri dallo schema; foto solo dai nostri allegati; link solo `https:` o `Routes::PATHS`; mai `tel:` a mano; max 30 sezioni e 20 foto per galleria; errori `WP_Error` 400 in italiano; Storico invariato.

**Editor:** blocchi ammessi per pagina in `EditorSettings::allowedBlocks`, nove schemi nella categoria «La Volta», avviso con l'ordine consigliato.

**Contenuto iniziale (`ContentSeeder`):** comando idempotente `wp lavolta content mockup [--dry-run]`, eseguito anche una volta in `Plugin::upgrade`; scrive le 14 pagine IT/EN solo se `post_content` è vuoto o identico all'uscita di `ContentConverter` sul seed (`_lavolta_content_version` = 1 e hash uguale), poi versione 2; altrimenti elenca e non scrive. `short_description` IT/EN degli appartamenti solo se vuota, con voce nello Storico. Testi in `content/initial/{it,en}.php`, letti solo dal comando. Nessun ripiego in esecuzione.

**Restano nel codice:** menu, pulsanti, mesi (`Intl`), errori, frasi del flusso, consenso, attribuzione OSM.

## 3. Foto, video, mappa

**Migrazione `0005_media_rights_video`:** `media.rights_status` (`verified`|`to_verify`, predefinito `verified`), `media.credit_url` (solo `https`), `media.focus` (9 valori → classe `lv-focus-*`); tabella `videos` (`file_key`, `bytes`, `width`, `height`, `duration_ms`, `poster_media_id` FK RESTRICT, `label_it`/`label_en`, `credit`, `rights_status`, `row_version`).

**Video:**
- Entrata solo da Sito › Foto, sezione «Video» (capability, nonce, origine, 30/ora). Non è un allegato WordPress; `upload_mimes` invariato.
- `Media/Mp4Inspector` rifiuta: `ftyp` non `isom`/`mp42`/`avc1` (no .mov `qt  `), traccia non H.264 (HEVC no), > 120 s, > 1920×1080, > 10 MB (`LAVOLTA_VIDEO_MAX_MB`, sotto `upload_max_filesize`), box troncati o 64 bit incoerenti.
- `Media/Mp4Cleaner`: `udta`, `meta`, `©xyz`, `loci`, `uuid` XMP diventano `free` azzerati, senza spostare byte; rilettura e rifiuto se resta `ISO6709`/`©xyz`.
- Solo la copia pulita, nome casuale, `uploads/lavolta/<aa>/<key>.mp4`; conta nella quota; `UploadsHtaccess` ammette mp4 con `video/mp4` e `nosniff`.
- Meta box home: video di sfondo e completo; poster obbligatorio.
- Sito: `<video muted loop playsinline preload="none">` senza `src`; JS mette `src` solo con schermo ≥ 901 px, senza movimento ridotto e senza `saveData`; «Guarda il video» = link al file, aperto dal JS in sovrapposizione; pulsante Pausa sempre (WCAG 2.2.2).

**Foto «da verificare»:** badge e filtro in Sito › Foto; «Segna come verificata» chiede la casella della provenienza; Salute del sito critica se in uso e sito indicizzabile o in produzione; `doctor` errore.

**`wp lavolta dev load-mockup --from=/mockup [--dry-run]`:** solo con ambiente `local`/`development` e senza `LAVOLTA_ENV=production`; manifesto `src/Wp/Dev/mockup-manifest.php` (alt IT/EN da `logica.js`, credito e link CC, destinazione, `rights_status=to_verify`); ogni foto via `MediaService::upload` e `Library`; video via `VideoService`; idempotente sull'hash; `export-ignore`; `docker-compose.yml`: solo `wpcli` monta `./docs/mockup-sito-v2:/mockup:ro`.

**Mappa:** disegno OSM → `assets/map.svg` con segnaposto posizionato dal CSS; Impostazioni: `maps_url` (se manca, dall'indirizzo) e «Immagine della mappa» (`map_media_id`, 0004) che sostituisce il disegno; nessuna mappa incorporata (SPEC §25).

**Prestazioni:** `<picture>` WebP + JPEG, `srcset`, `width`/`height`; poster home `fetchpriority=high`, il resto `lazy`; copie del carosello create dal JS (`aria-hidden`, `inert`).

## 4. Verifica disponibilità a pagina unica

`GET request` (`?check_in&check_out&adults&children&pets&apartment`):
1. **Senza date:** calendario e contatori; senza JS `<input type=date>` (min dal server: oggi + preavviso) e tre `<select>`; con JS il calendario del mockup scrive negli stessi campi; «Cerca appartamenti liberi» = GET con `#risultati`.
2. **Con date:** `checkSearch` invariato; errori → 422; altrimenti l'elenco dell'ex passo 2 (logica di `RequestFlow::apartments()` in un metodo condiviso: `availableApartments`, `PriceQuoter::quote`/`summary`, `problemText`, `AlternativeDates`, gruppi, WhatsApp, copertina); «Scegli» = GET con `apartment=slug#scrivici`.
3. **Con appartamento prenotabile:** dettaglio del prezzo; sopra il modulo il riepilogo (date, notti, ospiti, appartamento, totale, righe, `conditions`, `touristTaxNote`); «Scriveteci» precompilato e modificabile.

Frasi: «È una richiesta, non una prenotazione…» resta; «Il totale comprende la pulizia finale» si toglie.

Indirizzi vecchi: `request.apartments` e `request.details` GET → 303 verso `request` con la sola ricerca e l'appartamento; `request.details`/`request.summary` POST → 303 senza dati personali; `Routes::PATHS` invariato.

Invio (`request.submit`, gestore del §5): origine, token `public-enquiry`, trappola, **tempo minimo 3 s spostato qui**; `RateLimiter`, `submissionKey`, `createRequest` (ricalcolo sotto lock); 303 a `request.received?rif`; 409/422/429 come oggi; errori di campo → 422 con valori e token nuovo.

Si riusa: `StayDates`, `GuestCounts`, `GuestRules`, `BookingService::{previewRequest,createRequest}`, `AlternativeDates`, `FormToken`, `OriginCheck`, `RateLimiter`, `ClientAddress`, `Headers::flow`, `PublicInput`, `recentRequestReference`, `WhatsApp`, `Format`.

## 5. Modulo «Scriveteci»

**Campi:** `first_name`, `last_name`, `email`, `phone` (obbligatori), `city`, `country` (≤ 100), `check_in`, `check_out`, `adults`, `children`, `pets`, `children_ages` (≤ 80, solo con bambini), `apartment` (slug o vuoto = «Non so ancora»), `message` (≤ 2000; obbligatorio senza date), `privacy_accepted` (non spuntata), `_form`, `contact_website` (trappola). Senza JS: radio e `<select>`; opzioni oltre la capienza disabilitate dal server.

**Indirizzi:** `contact.submit` (`/contatti/invia` · `/en/contact/send`) per home e Contatti, `request.submit` per la pagina di richiesta, stesso gestore `Front/Enquiry`; `contact.received` (`/contatti/grazie` · `/en/contact/thank-you`, `noindex`, senza cache); voci nuove in `Routes::PATHS`, `Rewrites::VERSION` + 1, escluse da robots e sitemap.

**Due strade:** date valide + appartamento prenotabile → `BookingService::createRequest` → ricevuta esistente (se non più libero: errore e proposta «inviatelo come messaggio»); tutto il resto → `ContactMessageService::create` → `contact.received` (ringraziamento generico).

**Errori:** 422 sulla pagina di richiesta se ci sono date, altrimenti su Contatti, con i valori.

**Antispam:** stesso token, trappola, origine, 3 s, stesso contenitore `public_request` (6/ora totali), `submission_key` UNIQUE.

**Migrazione `0006_contact_messages`:** tabella `contact_messages` (`reference`, `submission_key`, dati persona, date nullabili con CHECK entrambe-o-nessuna e uscita dopo entrata, ospiti con i limiti di `booking_requests`, `children_ages`, `apartment_id` FK RESTRICT NULL, `message`, `locale`, `privacy_accepted_at`, `status` `new`/`handled`, `handled_at`, `created_at`, `anonymised_at`); `booking_requests` + `city`, `country`, `children_ages` NULL; `email_outbox` + `contact_message_id` (FK) e `chk_email_outbox_type` rimesso con `contact_admin`.

**Email `contact_admin`:** al `MAIL_ADMIN_ADDRESS`, in italiano, Reply-To ospite, oggetto `oneLine`; accodata in transazione, inviata dopo il commit (`PostCommitNotifier`); `new_request_admin` + città, paese, età bambini; nessuna email automatica all'ospite.

**Pannello:** «Gestione › Messaggi» (elenco, dettaglio, «Rispondi» = `mailto:`, «Segna come gestito»); `Menu.php`, `AdminAccessTest::REVIEWED_PAGES`, `HttpTestCase::PLUGIN_PAGES`; Storico solo l'evento; CSV + 3 campi; messaggi non nel CSV (SPEC §31).

**Privacy:** `PersonalDataService` esporta e anonimizza `contact_messages` e i campi nuovi, senza `DELETE`; gruppo «Messaggi» in `Privacy`; conservazione li include; `privacy.data.p` e informativa da rivedere [titolare]; link all'informativa nella frase del consenso.

## 6. Tema: grafica, caratteri, JS

- **CSS:** `assets/site.css` riscritto da `stile.css`; ogni `style=""` diventa classe o attributo (`lv-focus-*`, `width`/`height`, `data-*`); un file versionato con `filemtime`; `theme.json` con la palette (`#1F2822`, `#F2F1ED`, `#E8E6E0`, `#4A534B`, `#A9583A`, …) controllata da `ContrastTest`.
- **Caratteri:** `assets/fonts/` con i 10 `woff2` e i due `OFL-*.txt`, `@font-face` con `unicode-range` latin/latin-ext, `font-display: swap`, preload di Libre Caslon Condensed 400 e Alegreya Sans 400 latin; nessuna chiamata esterna.
- **JS `assets/site.js`:** `wp_enqueue_script(..., ['strategy' => 'defer', 'in_footer' => true])`, senza dipendenze (mai `jquery`), ≤ 30 KB. Moduli attivi solo col loro `data-*`: menu (`aria-expanded`, Esc, focus); carosello galleria (Pausa, spento con movimento ridotto) e nastro appartamenti; `<dialog>` foto; video; dintorni (solo computer); parole che si accendono e parallasse; calendario e contatori; età bambini; controlli del modulo solo come aiuto.
- **Senza JS:** `scroll-snap` orizzontale; foto con link alla variante 1600; menu con `:target`; dintorni come elenco con ancore; calendario come input data; modulo = vero POST.
- **Divieti JS:** `innerHTML` con dati, `eval`, `document.write`, richieste ad altre origini, dati personali in `localStorage`. Testi per il JS in `data-*` scritti con `e()`; mesi e giorni con `Intl.DateTimeFormat`.
- **Pagine non disegnate:** schede = griglia di `perno`; singolo appartamento con galleria a finestra, descrizione, `_facts`, servizi, «Richiedi» → `request?apartment=slug`; privacy e cookie stile «detto»; 404 e 503 senza database.
- **Breadcrumb** discreta tranne in home; **WhatsApp** nel menu, in Scriveteci e nei risultati se configurato.

## 7. Sicurezza, privacy, prestazioni

- `post_content` mai stampato; attributi validati da `BlockRules` e resi con `e()`; id solo di allegati nostri; link con elenco di ammessi; nonce e capability sulle pagine nuove; `PublicInput` coi campi nuovi; CSP più stretta; nessun `onX=`.
- Nessun nome nella pagina di ringraziamento; niente dati personali negli URL; log senza valori.
- HTML ≤ 20 KB + 1 KB per foto; un CSS, un JS, max 4 file di carattere; mai video di sfondo su telefono; query contate.

## 8. Riuso e aggiunte

- **Invariati:** dominio, `AvailabilityRepository`, `PriceCalculator`/`ConfiguredPriceQuoter`, `AlternativeDates`, `MediaService`, `ImageInspector`, `ImageProcessor`, `Library`, `UploadGate`, `FormToken`, `RateLimiter`, `OriginCheck`, `PostCommitNotifier`, `Delivery`, `ContentConverter`.
- **Modificati:** `BookingService::prepareRequest`/`storeRequest`, `MessageBuilder`, `PersonalDataService`, `Privacy`, `SiteSettings::FIELDS`, `SiteSettingsService::validate`, `SettingsPage` (il salvataggio sostituisce tutti i campi), `MediaService::usages`, `BlockContent`, `BlockRules`, `EditorSettings`, `PageMetaBox`, `PageAdminService::SECTION_PAGES` (+ `contact`), `RequestFlow`, `ViewData`, `Routes`, `Rewrites`, `ImageSet`, `PricingRepository::minFutureNightly` (nuovo, sola lettura), `SecurityHeaders`, `SiteChecks`/`ProductionHealth`, `ConsistencyChecker`, `UploadsHtaccess`, `ExportPage`.
- **Nuovi:** `Media/{Mp4Inspector,Mp4Cleaner}`, `Service/{VideoService,ContactMessageService}`, `Repository/ContactMessageRepository`, `Wp/Front/Enquiry`, `Wp/Admin/Pages/MessagesPage`, `Wp/{ContentSeeder,Dev/MockupCommand}`, template `sections/*`, `_enquiry_form`, `_calendar`, `site.js`, `fonts/`, `map.svg`.

## 9. Test

Senza perdere: escaping, `lang`, hreflang, canonical, 404, sitemap, robots, 503, `no-store`, landmark, h1 unico, label, errori collegati, id unici, bersagli 44 px, movimento ridotto.

- `PublicSeoTest`, `PublicPagesTest`, `HreflangTest`, `SeoEndpointsTest`, `UrlRegressionTest`: selettori nuovi; `PublicPagesTest:146` ammette solo `<script src=".../assets/site.js?ver=..." defer>` e il JSON-LD; nessun `<style`, `style=`, `on*=`, `javascript:`; `PublicSeoTest:209` resta.
- `ThemeBoundaryTest`: un solo `wp_enqueue_script` del file del tema; vietati `<script`, `wp_add_inline_script`, `style=`.
- `ContrastTest`: nuova palette, testo chiaro sul verde scuro, testo sul velo di foto e video, focus nel piè di pagina.
- Fase 5 riscritti sulla pagina unica: `PublicRequestFlowTest`, `RequestFlowSecurityTest`, `PublicAntispamTest`, `RequestFlowCacheTest`, `HomeToFlowTest`, `FlowLanguageSwitchTest`, `AlternativeDatesHttpTest`, `MinimumGuestsHttpTest`, `RequestFlowConcurrencyTest`; tutto senza JS.
- Nuovi A: `SectionKindsTest`, `BlockKindsValidationTest`, `ContentSeederTest`, `SettingsV2Test`, `ScriptGuardTest`, `FontFilesTest`, `NoJsNavigationTest`.
- Nuovi B: `Mp4InspectorTest`, `Mp4CleanerTest` (mp4 generati nei test: `udta`/`©xyz` fittizi, `largesize`, `moov` in fondo, `qt  `, HEVC), `VideoAdminTest`, `RightsStatusTest`, `UploadsHtaccessTest` (mp4), `DevMockupCommandTest`.
- Nuovi C: `EnquiryRoutesTest`, `ContactMessagesTest`, `MessagesPageTest`, `ContactMailTest`, `PrivacyToolsTest` e `PersonalDataTest` estesi, `AdminExportTest`, `DataConstraintsTest`, `MigratorTest`/`CHECKSUMS`.
- Durante i blocchi solo `--filter`; a fine fase una volta: HTTP normale, HTTP casuale, plugin, `php -l`, `debug.log`, `doctor`. Esiti in `docs/WORDPRESS_FASE8_TEST.md`.
- Prove a mano (NOT RUN finché non eseguite): tastiera, telefono 320 px, zoom 400 %, lettore di schermo su calendario e finestra, JS spento, Lighthouse.

## 10. Blocchi per `wp-builder`

### A. Grafica e contenuti modificabili
- Tema: `assets/site.css`, `assets/fonts/*`, `assets/site.js` (menu, carosello, nastro, finestra, dintorni), `assets/map.svg`, `theme.json`, `functions.php`, `header.php`, `footer.php`, `template-parts/{home,farm,around,apartments,apartment,contact,privacy,cookies,error,unavailable}.php`, `template-parts/sections/*.php`, `_apartment_card.php`, `_photo.php`.
- Plugin: `migrations/0004_site_settings_v2.sql` (`cin_code`, `footer_mark_media_id`, `map_media_id` FK RESTRICT) + `CHECKSUMS`; `SiteSettings`, `SiteSettingsService`, `templates/admin/settings`, `MediaService::usages`; `Front/{BlockContent,BlockRules,EditorSettings,PageMetaBox,ViewData}`, `PageAdminService`; `PricingRepository::minFutureNightly`; `Wp/ContentSeeder` + comando, `content/initial/*`, `content/{it,en}.php`; `SecurityHeaders`.
- Verifica: test A mirati, `PublicPagesTest`, `PublicSeoTest`, `ContrastTest`, `ThemeBoundaryTest`, `ContentParityTest`; prova nell'editor e con JS spento su 8081.

### B. Foto, video e caricamento di sviluppo
- `migrations/0005_media_rights_video.sql`; `Media/{Mp4Inspector,Mp4Cleaner}`, `Service/VideoService`; `Admin/Pages/MediaPage` (+ template: video, badge, punto d'interesse); `UploadsHtaccess`, `ImageSet`, `SiteChecks`/`ProductionHealth`, `ConsistencyChecker`; `PageMetaBox` (video), modulo video di `site.js`; `Wp/Dev/MockupCommand` + manifesto, `.gitattributes`, `docker-compose.yml` (`wpcli` in sola lettura).
- Verifica: test B; `load-mockup` su 8081 con controllo `exif_read_data` e assenza di `©xyz`; Salute del sito con foto da verificare; peso della home.

### C. Verifica disponibilità e Scriveteci
- `migrations/0006_contact_messages.sql`; `Repository/ContactMessageRepository`, `Service/ContactMessageService`, `BookingService`, `MessageBuilder`; `Front/{RequestFlow,Enquiry,PublicInput,Headers}`, `Routes`, `Rewrites`, `SeoEndpoints`; template `request.php`, `request/*.php`, `_enquiry_form.php`, `_calendar.php`, calendario e contatori in `site.js`; `Admin/Pages/MessagesPage`, `Menu`, `ExportPage`, `PersonalDataService`, `Privacy`, `PrivacyCommand`.
- Documenti: `WORDPRESS_FASE8_TEST.md`, `DECISIONS`, `SESSION_STATE`, `TODO`, `MISSING_DATA`, `CAMPI_CONTENUTI.md`, `WORDPRESS_ARCHITETTURA.md` (§13), contraddizioni del §14.
- Verifica: §9 «fine fase».

## 11. Rischi e trappole

1. `contentOnly` con `InnerBlocks` di blocchi propri su WP 7.2: verificare che si aggiungano servizi, luoghi e foto; il server valida comunque.
2. Blocchi propri registrati solo nell'editor: validazione sul server (`rest_pre_insert_page` + riserva su `wp_insert_post_data`).
3. Home in cache col token: dopo 2 ore un 422 con dati conservati; da dire nella guida.
4. Mp4: `largesize` 64 bit; `meta` full box; `moov` in fondo; .mov e HEVC rifiutati con spiegazione.
5. Video su Nginx/LiteSpeed: `Range` e `video/mp4` anche senza `.htaccess`; prova sull'hosting.
6. `DROP CONSTRAINT`: MariaDB vs MySQL < 8.0.19; MySQL 8 NOT RUN.
7. `SiteSettingsService::save` sostituisce tutti i campi: un campo nuovo assente dal modulo si svuoterebbe.
8. `ContentSeeder` mai sopra un testo modificato; revisioni e autosalvataggi non lo fanno ripartire.
9. Movimento vs SPEC §22 e WCAG 2.2.2: Pausa e movimento ridotto; nulla oltre 5 s senza controllo.
10. Testo su foto e video: velo scuro, contrasto sul colore peggiore (a mano).
11. Copie del carosello: `aria-hidden` e `inert`.
12. `:target` senza JS: `scroll-margin`.
13. `<dialog>`: focus, Esc, ritorno del focus; senza `showModal` resta il link.
14. «Oggi» dal server (`BusinessDay` + preavviso).
15. Campi nuovi nel CSV: formule neutralizzate (`Csv`).
16. Header injection sull'email nuova (`oneLine`).
17. Un solo contenitore di limite (altrimenti 12/ora).
18. Foto e video veri mai nel repository né nella `uploads` di prova (`.dev-test-uploads`).
19. Prezzo «da X» può non corrispondere al totale: scrivere «da», mai «per due».
20. Voci del menu verso sezioni tolte: si nascondono.
21. Errore nel JS: non ferma gli altri moduli né l'invio.
22. Font: CLS con `swap`, limitato dal preload.
23. Marchio «Agriturismo Italia»: uso da autorizzare [titolare].

## 12. Decisioni proposte

| Data | Decisione | Alternative scartate | Motivo | Impatto/file |
|---|---|---|---|---|
| 2026-12-29 | Mockup v2 = sito finale; sostituisce `mockup-sito-pubblico` e i caratteri di sistema | tenere la fase 4 | scelta dell'utente | tema |
| 2026-12-29 | Schemi core bloccati + blocchi propri a campi solo per gli elenchi | solo core; solo propri; Customizer | dati validabili, editor nativo, nessuna build | `BlockContent`, `BlockRules`, `EditorSettings` |
| 2026-12-29 | Contenuto iniziale dal mockup scritto una volta, nessun ripiego | ripiego nei template | niente testo editoriale nel codice | `ContentSeeder` |
| 2026-12-29 | Servizi della struttura come blocchi della home | estendere `amenities` | cose diverse | home |
| 2026-12-29 | Un solo `site.js`, `defer`, nessuna libreria, sito funzionante senza | nessun JS; libreria | mockup; SPEC §2, §33 | tema, `ThemeBoundaryTest` |
| 2026-12-29 | CSP `style-src 'self'` | `'unsafe-inline'` | nessuno stile in linea pubblico | `SecurityHeaders` |
| 2026-12-29 | Video in registro del plugin, mp4 H.264 pulito senza ricodifica, poster obbligatorio, mai sfondo su telefono | allegati WP; niente video; ffmpeg | privacy, peso, porte chiuse | `0005`, `VideoService` |
| 2026-12-29 | `rights_status` sulle foto, avviso critico in produzione | caricare come «dichiarate» | non mentire sulla provenienza | `0005`, `SiteChecks` |
| 2026-12-29 | Pagina unica di verifica sopra il codice esistente; vecchi indirizzi 303 | 4 passi con grafica nuova | mockup; stessi controlli | `RequestFlow` |
| 2026-12-29 | Un gestore «Scriveteci» a due strade; `contact_messages`; `contact_admin` | sempre messaggio; plugin moduli | `modulo-mail.md` | `0006`, `Enquiry` |
| 2026-12-29 | Città, paese, età bambini come colonne di `booking_requests` | nelle note | dati strutturati | `0006`, `BookingService` |
| 2026-12-29 | Mappa disegnata nel tema, sostituibile con foto; link a Maps | mappa incorporata | SPEC §25 | `map.svg`, `0004` |
| 2026-12-29 | `load-mockup` attraverso `MediaService` | copia nella `uploads` | stessa pulizia, «da verificare» | `Dev/MockupCommand` |
| 2026-12-29 | Breadcrumb discreta tranne in home; WhatsApp mantenuto | toglierli | SPEC §19 e §27 | tema |

**Modifiche a `docs/SPEC.md` che servono il consenso dell'utente** (non applicate):
- **S1 §8:** «I passi 1–8 possono stare in una sola pagina: il riepilogo (date, ospiti, appartamento, prezzo e condizioni) compare prima del modulo dei dati, che contiene il consenso.»
- **S2 §17:** «Messaggio dal modulo "Scriveteci" al gestore, con Rispondi a = l'ospite; nessuna email automatica all'ospite.»
- **S3 §9 e §32:** campi facoltativi città, paese, età dei bambini; i messaggi senza prenotazione sono dati personali conservati, esportabili e anonimizzabili come le richieste.
- **S4 §22:** ammessi carosello automatico lento con Pausa, video di sfondo solo su computer ed effetti allo scorrimento, tutti spenti con `prefers-reduced-motion`.
- **S5 §30:** (insieme alla modifica aperta dalla fase 7) «I video sono registrati in una tabella del plugin e non sono allegati.»

## 13. Domande

### Per l'utente (consigliata = a)

1. Sezioni: (a) schemi core bloccati + blocchi propri; (b) solo propri; (c) solo core.
2. Testi del mockup: (a) contenuto iniziale una volta, nessun ripiego; (b) anche ripiego.
3. Prezzo sulle schede: (a) «da X € a notte» dal Listino, niente se manca; (b) prezzo indicativo; (c) nessuno.
4. Verifica disponibilità: (a) pagina unica (serve S1); (b) 4 passi.
5. Barra della home: (a) direttamente ai risultati, animali compresi; (b) passo precompilato.
6. Testi del flusso e del consenso: (a) del mockup, con link all'informativa; (b) attuali.
7. Scriveteci: (a) due strade; (b) sempre messaggio.
8. Campi nuovi: (a) colonne; (b) note.
9. Limite: (a) un contenitore 6/ora; (b) due.
10. Ringraziamento: (a) generico; (b) col nome.
11. JS: (a) un file, `defer`, ≤ 30 KB, sito funzionante senza; (b) nessun JS.
12. Movimento: (a) tenerlo con Pausa e movimento ridotto (serve S4); (b) togliere gli automatismi.
13. Video: (a) registro del plugin, H.264 ≤ 10 MB, pulizia, poster, sfondo solo su computer; (b) nessun video.
14. Foto «da verificare»: (a) mostrate con avviso critico in produzione; (b) nascoste in produzione.
15. Sviluppo: (a) `load-mockup` e montaggio in sola lettura nel solo `wpcli`; (b) a mano.
16. CSP: (a) `style-src 'self'`; (b) invariata.
17. Caratteri: (a) `woff2` con `unicode-range` e preload di 2; (b) solo latin.
18. Mappa: (a) disegno sostituibile + link; (b) solo link.
19. Menu senza JS: (a) `:target`; (b) menu in fondo.
20. Breadcrumb: (a) discreta tranne in home; (b) solo dati strutturati.
21. Pagine non disegnate: (a) componenti del mockup; (b) aspetto attuale.
22. Titolo di Verifica disponibilità: (a) etichetta; (b) pagina WordPress nuova.
23. Dati del mockup: (a) inseriti nelle Impostazioni di 8081 dall'agente, in produzione dal titolare; (b) a mano dall'utente.
24. Cellulare: (a) quello del mockup, segnalando il vecchio; (b) da confermare.
25. Capienze in sviluppo: (a) Mimosa e Viola 4, gli altri vuoti; (b) tutti vuoti.
26. Messaggi nel pannello: (a) «Gestione › Messaggi»; (b) solo email.
27. Modifiche SPEC S1–S5: approvarle una per una.

### Per il [titolare]

- T1 capienza dei quattro «da 6», camere e letti.
- T2 listino reale, pulizia, supplementi.
- T3 «Animali benvenuti» coerente con `max_pets` e supplementi.
- T4 permessi foto dei dintorni (tranne le due CC), Macelleria Paccini, testo Black Angus, punto sulla mappa.
- T5 marchio «Agriturismo Italia» e «quattro soli».
- T6 CIN, ragione sociale, dati legali obbligatori.
- T7 cellulare corretto, indirizzo completo, email pubblica.
- T8 informativa privacy e cookie con campi e messaggi nuovi; conservazione dei messaggi.
- T9 fatti dei testi («due chilometri», «dieci ettari», «circa 120 persone», Wi-Fi, «aperti tutto l'anno», mountain bike).
- T10 revisione dei testi inglesi.
- T11 tempi di risposta e soggiorno minimo.

## 14. Contraddizioni tra documenti (da sistemare nel blocco C)

1. `DECISIONS.md:537-538` (mockup fase 4, caratteri di sistema) ↔ mockup v2.
2. `WORDPRESS_ARCHITETTURA.md:101`, `FASE4_PROGETTO.md:102` («il pubblico non ha script», `unsafe-inline`) ↔ `site.js` e CSP più stretta.
3. `FASE7_PROGETTO.md` §3 («nessuno script pubblico») ↔ un JS.
4. `DECISIONS.md:564`, `:566` ↔ domande 5 e 6.
5. `FASE6_PROGETTO.md` §1 (nessuna sezione su Contatti; piè di pagina e recapiti nel codice) ↔ `where` su Contatti, marchio e mappa nelle Impostazioni.
6. `FASE5_PROGETTO.md` §1 (4 passi, tempo minimo al passo 4) ↔ pagina unica, tempo minimo all'invio.
7. `MISSING_DATA.md:22,27,84` ↔ dati del mockup accettati dall'utente.
8. `SESSION_STATE.md` «Note per il prossimo agente» ↔ nessuno stile in linea, un solo script del tema.

## Risposte (2026-12-29)

- L'utente ha deciso: il mockup è il sito finale; i dati mancanti dal sito attuale; tutto modificabile in WordPress. Per la regola permanente («via libero»), Claude adotta le opzioni consigliate:
  - **1–23, 25, 26 = (a).**
  - **24 = (a):** il mockup è il sito finale, quindi il cellulare è 335 676 1181; il vecchio 338 577 2918 resta segnalato in `MISSING_DATA.md` per il titolare (T7).
- **27 (SPEC S1–S5): approvate tutte dall'utente** («Sì, tutte», 2026-12-29) e applicate a `docs/SPEC.md` (§8, §9, §17, §22, §30, §32). La modifica di §30 sulle foto aperta dalla fase 7 resta separata e aperta.
- T1–T11 restano al titolare.
