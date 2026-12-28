# Fase WP 5 — progetto di dettaglio («Modulo pubblico di richiesta»)

> Progetto di `wp-architect` del 2026-12-27 sul ramo `fase-wp-05-modulo` (da `70cf168`). Verificato a campione: `Resolver.php:88-100` (passi `request.*` → 404, POST → 405), `Headers::private()` senza `DONOTCACHEPAGE`, ricerca in home senza `pets`, `lurl(key, params, locale)`, vecchio `RequestFlowController` senza sessioni né cookie. Le decisioni del §8 vanno in `docs/DECISIONS.md` («Decisioni fase WP 5») dopo l'approvazione; le risposte alle domande del §9 sono registrate lì.

## 0. Cosa c'è già e cosa no

- **Già nel plugin, da non toccare:** `Site/FormToken`, `Security/AppSecret` (`LAVOLTA_SECRET` con ripiego), `Security/OriginCheck::allowed`, `Security/RateLimiter` (PDO, `rate_limit_hits`, HMAC dell'IP), `Http/InvisibleChars`; `BookingService::createRequest` (idempotente su `submission_key`) e `previewRequest`; `BookingRepository::recentRequestReference`, `AvailabilityRepository`, `ApartmentRepository::{find,findPublicBySlug}`, `Service/AlternativeDates`, `Services::{priceQuoter,bookingService}`; `GuestRules`, `SiteSettings::{minNoticeDays,conditions,touristTaxNote}`, `Contacts::whatsappLink`, `WhatsApp::businessMessage`, `Format`, `BusinessDay`; testi `request.*`, `flow.*`, `form.*`, `summary.*`, `err.*`, `alt.*`, `group.*`; email `new_request_admin`, `PostCommitNotifier`, `Delivery::sendDeferred`.
- **Già nel tema/front:** le 6 regole `request*`; il segnaposto `request.php` con `ViewData::searchSummary()` e `request.phase5`; ricerca in home (GET `check_in`, `check_out`, `adults`, `children`); robots e sitemap escludono i passi.
- **Non c'è:** il gestore dei passi; il POST nel `Resolver`; `DONOTCACHEPAGE` sul pubblico; i testi del 403 (in `app/Http/View.php:17,30`); la lettura dell'indirizzo del visitatore e dei campi pubblici; le costanti di test `LAVOLTA_SECRET` e `LAVOLTA_PUBLIC_FORM_MIN_SECONDS`.
- **Nessuna migrazione, nessuna modifica a dominio o servizi.** Unica aggiunta in lettura: `ApartmentRepository::onlineCapacity()` (il controllo «gruppo troppo grande» faceva SQL nel controller, `RequestFlowController.php:394-398`), con test di integrazione.

## 1. Mappa dei passi

| Rotta | IT / EN | Metodi | Mostra | Controlla | Va a |
|---|---|---|---|---|---|
| `request` | `/richiedi-disponibilita` · `/en/request-availability` | GET, HEAD | passo 1: date, adulti (2), bambini, animali | niente, rimostra i valori | GET → `request.apartments` |
| `request.apartments` | `…/appartamenti` · `…/apartments` | GET, HEAD | passo 2: appartamenti con prezzo o motivo, date alternative, gruppi, WhatsApp | `StayDates` + `assertBookableFromPublic`, `GuestCounts` | senza date 303 al passo 1; errori: passo 1 con 422; «Scegli» → GET `request.details` |
| `request.details` | `…/dati` · `…/details` | GET, HEAD; POST (modifica dal riepilogo) | passo 3: nome, cognome, email, telefono, note, campo trappola, `_form` | `bookableApartment`; il POST controlla solo l'origine | scelta non più valida: 303 al passo 2 |
| `request.summary` | `…/riepilogo` · `…/summary` | POST | passo 4: riepilogo, prezzo, condizioni, tassa, consenso, nuovo token, «Modifica i miei dati» | origine, token, trappola, tempo minimo (3 s), `bookableApartment`, `previewRequest` | errori: passo 3 con 422 |
| `request.submit` | `…/invia` · `…/submit` | POST | — | guardie, limite di frequenza, `bookableApartment`, `createRequest` | 303 a `request.received?rif=…`; consenso mancante: passo 4 con 422; altri errori: passo 3 con 422; 409/422/429 pagina «problema» |
| `request.received` | `…/ricevuta` · `…/received` | GET, HEAD | «Richiesta ricevuta» e riferimento solo se reale e di meno di 15 minuti | formato + `recentRequestReference(rif, 15)` | — |

- Metodo sbagliato: 405 con `Allow` dalla tabella.
- **Aggancio:** `Resolver::run` (priorità 2) → nuovo `src/Wp/Front/RequestFlow.php` (controller portato, restituisce un esito); letture e scritture prima dell'output (503 del tema invariato); dati al tema in un contenitore statico (`ThemeBoundaryTest`); `request.php` smista su `template-parts/request/{search,apartments,details,summary,received,problem,_steps,_errors,_alternatives}.php` con la grafica di `s1`–`s4`/`ok`; redirect `wp_safe_redirect(…, 303)` + `exit`.
- **Stato tra i passi senza sessione** (come il vecchio sito): passi 1→2→3 nella query GET (solo ricerca e `apartment`); 3→4→invio in campi nascosti; `FormToken` firmato. Niente `session_start`, transient, opzioni o cookie. **Mai dati personali in un URL.**
- **Selettore di lingua sui passi:** passo 1 dell'altra lingua con i soli campi di ricerca.

## 2. Sicurezza

- **FormToken** `public-request` (2 h): emesso nei passi 3 e 4; controllato su `summary` (tempo minimo) e `submit`; `invalid` → 403; `expired`/`too_fast` → 422 con i dati rimostrati. Niente nonce WP.
- **Campo trappola** `contact_website` (`.hp`, `aria-hidden`, `tabindex=-1`, `autocomplete=off`): pieno → 303 a `received` senza `rif`, nulla salvato, log `info` senza dati.
- **Origine:** `OriginCheck::allowed` con `wp_unslash`, sui tre POST.
- **Limite:** 6 invii/ora per indirizzo, solo su `submit` dopo le guardie, `RateLimiter` su PDO (24 h); senza PDO 503. Indirizzo = solo `REMOTE_ADDR` (`src/Http/ClientAddress.php`, riusato da `LoginGuard`).
- **Deduplica:** `submissionKey = sha256(token|json(input senza consenso))`: doppio clic = una riga, una email.
- **Ricevuta:** riferimento solo se reale e recente.
- **Niente cache:** su ogni risposta dei passi (200, 303, 403, 405, 409, 422, 429, 503) `nocache_headers()`, `DONOTCACHEPAGE`, `X-Robots-Tag: noindex`, `<meta robots noindex>`, niente canonical né hreflang.
- **CSP invariata, niente script:** moduli HTML veri, `novalidate`, niente `onsubmit`/`data-go`.
- **Lettura dei campi:** `Front/PublicInput`, elenco ammesso, `wp_unslash`, `trim`, `InvisibleChars::strip`, array → `''`; niente `sanitize_text_field`; `locale` dal browser ignorato.
- **Privacy:** consenso obbligatorio (`privacy_accepted_at`), link alla privacy in una nuova finestra.
- **Log:** solo eventi, mai valori; controllare anche `debug.log`.

## 3. Email

- **Gestore:** `new_request_admin` accodata nella transazione, spedita dopo il commit (`PostCommitNotifier`, `Delivery::sendDeferred`); link al pannello; `Reply-To` = ospite; testo esistente (da approvare, `MISSING_DATA`).
- **Cliente:** nessuna email «richiesta ricevuta» (SPEC §17); conferma e rifiuto dal pannello.
- **Coda:** invariata. Senza SMTP o indirizzo del gestore la richiesta si salva e l'email resta in coda.
- Il percorso pubblico usa `Plugin::app()->services()->bookingService()`, mai `new BookingService`.

## 4. Riuso senza modifiche

Aggiunte: `ApartmentRepository::onlineCapacity()` (lettura); `src/Http/ClientAddress.php`; `error.forbidden_title`/`error.forbidden` copiati da `View.php`; via `request.phase5`.

## 5. Test

**Ambiente:** `LAVOLTA_SECRET` (solo test) e `LAVOLTA_PUBLIC_FORM_MIN_SECONDS=3` in `wordpress-test`/`wptests`; token falsificati vecchi di 100 s negli aiuti (tranne «troppo veloce»); `WATCHED` con `booking_requests`, `email_outbox`, `rate_limit_hits`.

**Da portare:**

| Origine | Metodi | Blocco |
|---|---|---|
| `PublicRequestFlowTest` | 147–233, 265, 293 (GET) | B |
| `PublicRequestFlowTest` | 23–132, 248, 306–425 | C |
| `AlternativeDatesHttpTest` | 23, 46, 59, 73, 92 | B |
| `MinimumGuestsHttpTest` | 25, 40, 54, 68, 102, 119 | B |
| `MinimumGuestsHttpTest` | 81; 147–189 se non già in fase 3 | C |
| `PublicAntispamTest` | 43–189 | C |
| `ExistingFixesTest` | 84, 111, 128, 143, 156, 171, 202 | C |
| `EndToEndTest` | 36, 105, 137 | C |
| `SecurityTest` | 160, 215 | C |
| `PublicPagesTest` | 290 (`no-store`), 318 | A/B |
| `PublicSeoTest` | 248; `allPages()` e id unici estesi ai passi | B |
| `RulesAndPricesHttpTest` | 241, 261 | C |
| `AdminActionsTest` | `testApartmentLimitsAreAppliedByThePublicRequest` | C |
| `AdminMailTest` | `testNoAcknowledgementIsEverSentToTheGuestOnSubmission` | C |
| `HardeningUnitTest` | indirizzo del visitatore (`ClientAddress`) | A |
| `ScopeTest` | solo dati della richiesta, solo richieste in attesa | C |

**Esclusi:** `SecurityTest` 179 (dimensione richiesta: rischio accettato in fase 2); `ExistingFixesTest` 187 (login, fase 2: verificare che ci sia); variazione del tempo minimo per singolo test (costanti fisse: token falsificati).

**Da aggiornare:** test della fase 4 sul segnaposto e su «ricerca in home e riepilogo».

**Nuovi:** `RequestFlowRoutesTest` (rotta × metodo, IT/EN, barra, maiuscole); `RequestFlowCacheTest` (`no-store`, `noindex`, nessun `Set-Cookie`, niente canonical/hreflang); `NoSessionTest`; `HomeToFlowTest`; `FlowLanguageSwitchTest`; `PublicInputTest` esteso ai POST (`O'Brien` senza `\`); **concorrenza HTTP** (10 invii uguali simultanei → 1 riga, 1 email; 20 moduli dallo stesso IP → al massimo 6; due visitatori stesse date → due richieste in attesa); statici (nessun `<script>`, `on*=`, dato personale in GET o `href`); escaping, contrasto, 20 KB.

## 6. Blocchi per `wp-builder`

- **A — Rotte, guardie e intestazioni:** metodi per rotta nel `Resolver`, scheletro `RequestFlow`, `PublicInput`, `ClientAddress` (+ `LoginGuard::client`), `Headers::flow()`, `isIndexable`/`alternates` per i passi, testi del 403, costanti e aiuti di test. *Verifica:* `RequestFlowRoutesTest`, `RequestFlowCacheTest` (GET), `PublicPagesTest` 290, unitario `ClientAddress`, suite della fase 4 verde, `debug.log` pulito.
- **B — Passi 1–3, date alternative, home:** `search`, `apartments`, `details` (GET e POST di modifica), template con la grafica `s1`–`s3`, `onlineCapacity()`, home → flusso, via il segnaposto. *Verifica:* test B, `NoSessionTest` sui GET, `PublicSeoTest` 248, contrasto, 20 KB, prova a mano da tastiera e telefono.
- **C — Riepilogo, invio, ricevuta, antispam, email:** `summary`, `submit`, `received`, `problem`, limite, trappola, deduplica, `bookingService()`, concorrenza HTTP; documenti (`WORDPRESS_FASE5_TEST.md`, `DECISIONS`, `SESSION_STATE`, `TODO`, `MISSING_DATA`, contraddizioni del §10). *Verifica:* test C, tutte le suite normale e casuale, prova a mano con SMTP finto (email al gestore, nessuna all'ospite).

## 7. Trappole

1. `wp_magic_quotes`: senza `wp_unslash` «O\'Brien», deduplica instabile, origine non riconosciuta.
2. `sanitize_text_field` sui dati dell'ospite toglie `<…>` e gli a capo.
3. Nomi dei campi = query var di WordPress (`name`, `s`, `p`, `page`…): non rinominare quelli attuali.
4. `lurl()` ha la firma `(key, params, locale)`: per la query serve `Routes::url(...)` o un helper `qurl`.
5. `new BookingService` invece di `services()->bookingService()`: nessuna email fino al cron.
6. Stampare prima di finire le letture: niente più 503.
7. `DONOTCACHEPAGE` anche su 303, 403, 422, 429.
8. Proxy dell'hosting: con `REMOTE_ADDR` del proxy il limite diventa globale (da verificare in fase 7).
9. Selettore di lingua sui passi POST → 405 (risolto dal §1).
10. Concorrenza e limite insieme: accettare 429, ma sempre una sola riga.
11. Tempo minimo fisso a 3 s nei test: token falsificati.
12. Senza FPM l'invio SMTP in linea ritarda il 303.
13. HEAD sui passi 2 e 3 non deve mai scrivere.
14. `{earliest}` in `d/m/Y` anche in inglese, come oggi.
15. Viste del mockup con `style=""`, `onsubmit`, `data-go`: niente di tutto questo nel tema.

## 8. Decisioni proposte

| Data | Decisione | Alternative | Motivo | Impatto/file |
|---|---|---|---|---|
| 2026-12-27 | Passi in `template_redirect` (`Resolver` → `RequestFlow`), PRG 303 dopo l'invio | `admin-post.php` nopriv; REST | URL invariati e nella lingua giusta; REST chiusa agli anonimi | `RequestFlow.php`, `Resolver.php` |
| 2026-12-27 | Stato tra i passi solo in query GET e campi nascosti; niente sessione, cookie, transient | sessione PHP; transient | come il vecchio sito; regge su hosting condiviso e cache; nessun cookie | `RequestFlow`, tema |
| 2026-12-27 | Template dei passi nel tema; dati dal plugin | template nel plugin | coerenza con la fase 4 | tema |
| 2026-12-27 | Limite su PDO senza ripiego `$wpdb` | ripiego come il login | senza PDO la richiesta non si salva | `RequestFlow` |
| 2026-12-27 | Indirizzo = `REMOTE_ADDR` in `ClientAddress`, condiviso col login | `X-Forwarded-For` | intestazioni falsificabili | `src/Http/ClientAddress.php` |
| 2026-12-27 | `BusyException` sul pubblico → 409 | 503 | coerenza con fasi 2 e 3 | `RequestFlow` |
| 2026-12-27 | Selettore di lingua sui passi → passo 1 dell'altra lingua con i soli campi di ricerca | stesso passo | niente dati personali negli URL | `ViewData::alternates` |
| 2026-12-27 | `ApartmentRepository::onlineCapacity()` (solo lettura) | SQL nel livello `Wp` | l'SQL resta nei repository | repository + test |
| 2026-12-27 | Costanti di test `LAVOLTA_SECRET`, `LAVOLTA_PUBLIC_FORM_MIN_SECONDS=3`; token falsificati | tempo minimo 0 nei test | si prova il valore di produzione | `docker-compose.yml` (solo test) |

## 9. Domande per il titolare o l'utente

1. **Dove porta «Cerca» della home:** (a) passo 1 precompilato, mostra la domanda sugli animali (consigliata); (b) direttamente al passo 2, come il mockup e il sottotitolo («ti mostriamo subito…»), ma chi ha un animale salta la domanda; (c) passo 2 con un campo «Animali» aggiunto alla ricerca in home.
2. **Prova con una cache di pagina:** (a) plugin di cache gratuito installato solo nel container di sviluppo, non committato e rimosso dopo (consigliata); (b) solo controllo delle intestazioni, prova reale in fase 7.
3. **Testi del mockup per il flusso, non approvati:** ricevuta «Grazie! … Non è ancora una prenotazione confermata: ti risponderemo via email dopo averla valutata.»; consenso abbreviato «Ho letto l'informativa sulla privacy.» (toglie «e acconsento al trattamento…»: effetto legale, da vedere col consulente); passo 2 «Soggiorno minimo: [N] notti per il periodo scelto»; passo 4 «Indietro» come link (senza JavaScript perderebbe i dati). Proposta: (a) testi esistenti con la sola grafica del mockup (consigliata); (b) approvarli uno per uno.

### Risposte dell'utente (2026-12-27)

1. **«Cerca» della home → passo 1 precompilato** (date, adulti, bambini già scritti; il visitatore conferma e risponde sugli animali). Il sottotitolo approvato resta invariato.
2. **Prova con una cache di pagina: sì, solo nel sito di sviluppo.** Plugin di cache gratuito da wordpress.org installato nel container di sviluppo per la prova del blocco C, poi disattivato e rimosso; mai nel repository. Prima del download si conferma nome e dimensione del pacchetto.
3. **Testi del flusso: quelli attuali** di `content/*.php` con la sola grafica del mockup; nessun testo nuovo del mockup (consenso completo invariato).

**Dati mancanti:** nessuno blocca la fase (SMTP e indirizzo del gestore: email in coda; listino: «prezzo da confermare»; condizioni, tassa, recapiti, WhatsApp: omessi finché vuoti; `LAVOLTA_SECRET` di produzione: ripiego; conservazione dei dati: nessuna pulizia automatica). **Bloccano la messa in linea, non la fase:** testo definitivo dell'informativa privacy e testi delle email.

## 10. Contraddizioni tra documenti (da sistemare nel blocco C)

1. `DECISIONS.md:157` ricevuta «senza leggere il database», superata da `DECISIONS.md:227` ma non segnata.
2. Sottotitolo della home («subito») ↔ DECISIONS fase 4 «valori iniziali» (domanda 1).
3. `WORDPRESS_ARCHITETTURA.md` §1 template dei passi nel plugin ↔ fase 4 e §8.
4. `WORDPRESS_ARCHITETTURA.md` §8 e `TODO.md:21` «6 passi»: sono 4 passi più invio e ricevuta.
5. `MISSING_DATA.md:61`, `DECISIONS.md:149` `APP_SECRET` → `LAVOLTA_SECRET`; `MISSING_DATA.md:17` «solo in environment» ↔ costanti in `wp-config`.
6. SPEC §32 «informativa breve nei moduli» ↔ solo etichetta con link: da confermare col consulente.
7. `WORDPRESS_FASE3_TEST.md:71` rinvia `MinimumGuestsHttpTest` 25–147 alla fase 5, ma il 147 è del pannello.
8. `WORDPRESS_ARCHITETTURA.md` §6 `DONOTCACHEPAGE` obbligatoria ↔ segnaposto della fase 4 senza (blocco A).
