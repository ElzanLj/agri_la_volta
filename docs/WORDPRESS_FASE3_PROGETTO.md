# Fase WP 3 — progetto di dettaglio («Listino e configurazione»)

> Progetto di `wp-architect` del 2026-12-26 sul ramo `fase-wp-03-listino` (da `a519eb6`), verificato a campione sul codice (Input::post rifiuta gli array, `attempt()` non intercetta `InUseException`, `updateRate` salta il controllo con versione `null`, `Menu::has('simulatore')` già atteso). Le decisioni del §8 vanno registrate in `docs/DECISIONS.md` («Decisioni fase WP 3») dopo l'approvazione.

## 0. Cosa c'è già e cosa no

- **Già fatto in fase 2, fuori da questa fase:** modifica, ripristino e «Calcola il totale dal listino» (`BookingsPage`); blocco su tutti gli appartamenti (`BlocksPage::create` → `createBlockForAll`).
- **Dominio, servizi e test già portati in fase 1, da non toccare:** `src/Service/{PricingConfigService,StaySimulator,SiteSettingsService,ApartmentAdminService,AmenityService,ConfiguredPriceQuoter}`, `src/Site/{SiteSettings,SettingsCache}`, `src/Admin/{ErrorMessages,Labels}`, `src/Database/RowVersion`, `src/Repository/AdminQueryRepository`; test Integration `PricingConfigTest`, `PricingWarningsTest`, `BookingToolsTest`, `AmenitiesTest`, `ApartmentAdminServiceTest`, `SiteSettingsServiceTest`, `MinimumGuestsTest`, `BookingSettingsTest`.
- **Da fare:** solo pagine admin, template, menu e test HTTP. Nessuna migrazione, nessuna modifica a dominio o servizi.

## 1. Aree, codice riusato, pagine e slug

| Area | Si riusa (plugin) | Si riscrive | Menu | Slug e viste |
|---|---|---|---|---|
| Tariffe (periodi, minimo notti) | `PricingConfigService::createRate/updateRate/deleteRate/coverageGaps` | `Pages/PricingPage` da `PricingController`; template `pricing/{index,rate_form}` | Listino (principale) | `lavolta-listino&appartamento=N`; `&view=nuova-tariffa&appartamento=N`; `&view=tariffa&id=N` |
| Regole di prezzo (supplementi, regole che si sommano) | `createRule/updateRule/deleteRule/stackingWith/stackingPairs` | stessa pagina; `pricing/rule_form` | Listino | `&view=nuova-regola&appartamento=N`; `&view=regola&id=N` |
| Copia periodi (altri appartamenti, anno successivo) | `copyRatesToApartments`, `copyRatesToLaterYear` | modulo in `pricing/index` | Listino | POST a `lavolta-listino&appartamento=N` |
| Simulatore | `StaySimulator` + `Services::priceQuoter()` + `BusinessDay::today()` | `Pages/SimulatorPage` (solo GET); `simulator/index` | Listino | `lavolta-simulatore` |
| Appartamenti (minimo persone, conseguenze, avviso «Da X») | `ApartmentAdminService::update/indicativePriceNote`, `AmenityService::all` | `Pages/ApartmentsPage`; `apartments/{index,edit}` **senza galleria** | Sito (principale) | `lavolta-appartamenti`; `&id=N` |
| Servizi | `AmenityService::create/update/move/delete/usedBy/find` | `Pages/AmenitiesPage`; `amenities/{index,edit,delete}` | Sito | `lavolta-servizi`; `&id=N`; `&id=N&view=elimina` |
| Impostazioni | `SiteSettingsService::load/save`, `SiteSettings::FIELDS` | `Pages/SettingsPage`; `settings/index` | Sito | `lavolta-impostazioni` |

**Regole di prenotazione:** minimo persone → appartamento; minimo notti → tariffa; preavviso, condizioni, tassa → Impostazioni; supplementi → regole del Listino.

**Menu (`src/Wp/Admin/Menu.php`):** Listino a 3.1 (Listino, Simulatore); Sito a 3.2 (Appartamenti, Servizi, Impostazioni; Pagine e Foto in fase 6). Gestione resta a 3, Sistema a 4. La principale di Sito resta `lavolta-appartamenti` anche dopo la fase 6.

**Struttura:** tutte estendono `RecordPage` (POST in `load-{hook}`, smistamento su `lavolta_form`, poi `verifyPost(azione, id)`). Nonce: `rate_create`/0, `rate_update|rate_delete`/id, `rule_*` uguali, `rates_copy`/id dell'appartamento nell'indirizzo, `apartment_update`/id, `amenity_create`/0, `amenity_update|amenity_up|amenity_down|amenity_delete`/id, `settings_save`/0. POST su `lavolta-simulatore` → `refuse()` (403).

**Helper nuovo:** `Input::postList(string $name): list<string>` come `Request::inputList` (`app/Http/Request.php:54`): max 200 voci, solo stringhe, caratteri invisibili tolti, `wp_unslash`. Serve per `rates[]`, `to[]`, `amenity_ids[]` (oggi `Input::post()` restituisce `''` sugli array).

## 2. Concorrenza, versioni, storico, validazione, messaggi

- **Lucchetti** restano nei servizi: tariffe `apartments->lockForUpdate`; copia su tutti gli appartamenti coinvolti in ordine di id; appartamento con conseguenze dentro la transazione; impostazioni `FOR UPDATE` sulla riga unica.
- **Versione obsoleta → 409** con i valori scritti, per tariffa, regola, appartamento, servizio, impostazioni. Versione sempre da `RowVersion::parse(Input::post('_version'))`; mancante = 0 = rifiutata. **Mai passare `null`**: `updateRate/updateRule` salterebbero il controllo.

| Caso | Risposta |
|---|---|
| `ValidationException`, `StateException` su `apartment_id` | 422 |
| `WarningsException` (0 € o > 1.000 €) | 409 con «Ho controllato, salva comunque» |
| `ConsequencesException` | 409 con elenco e `confirm_consequences` |
| `StaleVersionException`, `BusyException` | 409 |
| id inesistente | 404 nella cornice |
| `appartamento` non valido sul Listino | primo appartamento (selettore, niente 400) |
| simulatore con dati non validi | 422 sullo stesso GET |

- **Azioni senza campi** (elimina tariffa/regola, copia, sposta/elimina servizio): `attempt()` con flash e 303. **`attempt()` non intercetta `InUseException`**: l'eliminazione del servizio la gestisce da sé con i nomi degli appartamenti, altrimenti 500.
- **Storico:** lo scrivono già i servizi; nulla da aggiungere nelle pagine.
- **Messaggi:** `ErrorMessages::forFields/forCode/warning/conflict`; rimappare `nightly_rate_cents` → `nightly_rate`, `amount_cents` → `amount`. Flash e testi di versione vecchia copiati parola per parola dai controller vecchi dentro `__()`. Unico testo che cambia: la cartella della cache diventa `wp-content/lavolta-storage/cache` (decisione WP 1).

## 3. Template

- 10 template da `templates/admin/{pricing,settings,simulator,apartments,amenities}`; `url('/admin/…')` → `admin_link(…)`; `csrf_field()` → `nonce_field(azione, id)`; `row_version_field()` ed `e()` invariati.
- Modulo GET del simulatore e selettore appartamento: campo nascosto `page`.
- **Galleria in fase 6:** `apartments/edit.php:50-80` e colonna del numero di foto esclusi; link «pagina Foto» solo se `Menu::has('foto')`. La query diretta su `apartment_photos` di `ApartmentController::index` non si porta.
- `confirm_warnings` e `confirm_consequences` **non** si ripopolano con `old()`.
- `notice` → `lv-notice`; niente `style=""` né `<script>`.

## 4. Sicurezza

- Ereditato: capability in `load`, intestazioni (`noindex`, `frame-ancestors`, `DONOTCACHEPAGE`), nonce solo da `$_POST` legato ad azione+id, `OriginCheck`, PRG 303. I GET non scrivono.
- **Nessuna riautenticazione** in questa fase (l'elenco deciso in WP 2 non comprende Listino, Appartamenti, Impostazioni).
- Testi liberi validati dai servizi (lunghezze, `no_bank_details`, `SafeUrl`), niente `sanitize_text_field`.

## 5. Test

**Da portare (HTTP, `wordpress-test`):**

| Origine | Metodi | Blocco |
|---|---|---|
| `AdminActionsTest` | listino: modifica prezzi, date senza tariffa e regole, validazione e voci mancanti | A |
| `RulesAndPricesHttpTest` | conferma 0/enorme, due schede sulla tariffa, regole che si sommano, versione della regola | A |
| `BookingToolsHttpTest` | copia (4) | A |
| `AdminActionsTest` | modifica appartamento, dati non validi, disattivazione (parte admin) | B |
| `ApartmentContentHttpTest` | 82 (senza galleria), 185, 203, 226, 243, 260, 305, 318, 341, 356, 375, 396 | B |
| `RulesAndPricesHttpTest` / `MinimumGuestsHttpTest` | nota «Da X»; minimo persone nel modulo | B |
| `SiteSettingsTest` | 49, 61, 70, 78, 95, 216, 244, 254, 282, 299, 193 (parte admin) | C |
| `RulesAndPricesHttpTest` / `BookingToolsHttpTest` | nuovi campi Impostazioni; 3 del simulatore | C |

**Da aggiornare:** `AdminAccessTest::REVIEWED_PAGES`, `HttpTestCase::PLUGIN_PAGES`; rovesciare «`lavolta-appartamenti` non esiste ancora» (`AdminAccessTest.php:322`); `admin.css` sulle pagine nuove.

**Nuovi:** per ogni pagina editor 403 e anonimo; nonce mancante, in query string, di altro record o azione (tariffa vs regola con stesso id); `Origin` estraneo; GET senza modifiche (`CHECKSUM TABLE`); database occupato → 409 con valori; servizio in uso senza 500; `&amp;` e `O'Brien` invariati; campo assente dalle Impostazioni non azzerato in silenzio; ordine dei 4 menu; simulatore con nota del preavviso; **Concurrency**: due `createRate` sovrapposti in parallelo (ne passa uno), due copie verso lo stesso appartamento (nessuna sovrapposizione, nessun deadlock).

**Esclusi:**

| Test | Motivo |
|---|---|
| `ApartmentContentHttpTest` 103, 136, 155, 168, 295 | galleria: fase 6 |
| `ApartmentContentHttpTest` 411–647 | pagine pubbliche: fasi 4 e 6 |
| `SiteSettingsTest` 106, 150, 162, 184, 316–408 | valori sul sito pubblico: fase 4 |
| `SiteSettingsTest` 434, 487 | 503 pubblica: fase 4 |
| `RulesAndPricesHttpTest` 241, 261; `MinimumGuestsHttpTest` 25–147; `AdminActionsTest::testApartmentLimitsAreAppliedByThePublicRequest` | modulo pubblico: fase 5 |
| `RulesAndPricesHttpTest` 37–97 | richieste: già in fase 2 |
| `EndToEndTest` | fase 5 |
| `AdminStyleHttpTest` | menu e cornice di WordPress; resta `AdminStyleTest` |

Documentare in `docs/WORDPRESS_FASE3_TEST.md`.

## 6. Blocchi di lavoro per `wp-builder`

- **A — Menu Listino e pagina Listino** (tariffe, regole, buchi dei prossimi 12 mesi, regole che si sommano, copia) + `Input::postList`. Verifica: test A, sicurezza di `lavolta-listino`, 2 test di concorrenza, suite non HTTP uguale alla baseline (2 fallimenti noti `MediaServiceTest`), `php -l`, `debug.log` pulito.
- **B — Menu Sito, Appartamenti (senza galleria), Servizi.** Verifica: test B, Home collegata a `lavolta-appartamenti`, servizio in uso senza 500, conseguenze 409, `&amp;` invariato.
- **C — Impostazioni, Simulatore e chiusura** (`WORDPRESS_FASE3_TEST.md`, `DECISIONS`, `SESSION_STATE`, `TODO`, allineamento documenti del §10). Verifica: test C; cache riscritta in `lavolta-storage/cache/settings.php` e 403 dal web; suite HTTP completa normale e casuale; tutte le suite del plugin.

## 7. Trappole

1. `SiteSettingsService::save` e `ApartmentAdminService::update` sostituiscono tutti i campi: nessun campo va tolto dai moduli (es. `media_quota_mb`, `amenities_it/en`, testi SEO).
2. `amenity_ids` va passato sempre, anche vuoto.
3. Versione `null` = nessun controllo.
4. `InUseException` non intercettata da `attempt()`.
5. Sistema a 4 collide con il separatore di WordPress: ordine dei menu verificato da un test.
6. Principale di Sito: tenere `lavolta-appartamenti` (cambiarla cambierebbe gli hook dei sottomenu).
7. `rates` come stringa invece di array → «scegli almeno un periodo», non un avviso PHP.
8. Nonce con il tipo nell'azione, non solo l'id.
9. Simulatore: «oggi» da `BusinessDay::today()`, mai `date('Y-m-d')`.
10. Il preavviso nel simulatore è una nota, non un blocco.
11. I test HTTP sull'appartamento mandano `_version`; servizi assegnati prima dei dettagli via SQL.
12. Cache delle impostazioni in cartella scrivibile; se la scrittura fallisce, il salvataggio riesce con flash di errore.

## 8. Decisioni proposte

| Data | Decisione | Alternative | Motivo | Impatto/file |
|---|---|---|---|---|
| 2026-12-26 | Listino e Simulatore in Listino; Appartamenti, Servizi, Impostazioni in Sito | Impostazioni in Sistema | CMS_DESIGN §8 / D9; Sistema è tecnico | `Menu.php` |
| 2026-12-26 | Una sola pagina `lavolta-listino` con viste `tariffa` e `regola` | pagine nascoste separate | stesso indirizzo di ritorno | `PricingPage` |
| 2026-12-26 | Galleria dell'appartamento in fase 6 | portarla ora sulla tabella `media` | in fase 6 diventa allegati WordPress | `apartments/edit` |
| 2026-12-26 | `media_quota_mb` resta nelle Impostazioni, rivisto in fase 6 | nasconderlo | si azzererebbe (trappola 1) | `settings/index` |
| 2026-12-26 | Copia: nonce legato all'appartamento dell'indirizzo | `from` dal corpo | regola «nonce legato all'id» | `PricingPage` |
| 2026-12-26 | `BusyException` → 409 | 503 come il vecchio sito | coerenza con fase 2 | pagine |

## 9. Domande per il titolare o l'utente

Nessuna: menu, moduli, regole, messaggi e codici sono già decisi da SPEC §14, CMS_DESIGN §8, prompt 18/20/23 e decisioni WP 2. La fase non introduce comportamenti, prezzi né testi nuovi.

## 10. Documenti non allineati (da sistemare nel blocco C)

1. `WORDPRESS_ARCHITETTURA.md` §2/§4: `admin-post.php`, `check_admin_referer`, ruolo `lavolta_gestore` superati dalle decisioni WP 2.
2. `WORDPRESS_FASE2_TEST.md:127, 179, 180`: «fase 3» per modulo e sito pubblico → fasi 5 e 4.
3. `DECISIONS.md:494`: «feed, scelta del tema, fase 3» → fase 4.
4. `CMS_DESIGN.md` §9 e il messaggio di `SettingsController.php:49`: cache in `storage/cache/` → `wp-content/lavolta-storage`.
5. `TODO.md:46` (riautenticazione sulle Impostazioni) chiudibile in base alla decisione WP 2.
6. `SESSION_STATE.md` «Note per il prossimo agente»: descrivono ancora il vecchio sito.
7. Il brief citava modifica, ripristino e blocco su tutti: già fatti in fase 2.
