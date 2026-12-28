# Fase WP 3 — test portati, nuovi ed esclusi

Progetto: `docs/WORDPRESS_FASE3_PROGETTO.md`. Dominio, servizi e loro test Integration (listino, avvisi, copia, servizi, appartamenti, impostazioni, minimo persone, preavviso) erano già nel plugin dalla fase 1 e non sono cambiati. Questa fase aggiunge le pagine dell'admin e i test che le provano.

## Come si eseguono

- Suite HTTP: `sh docker/wordpress-test/run.sh` (vedi `docs/COMMANDS.md`).
- Unit, Integration e Concurrency del plugin: comando di `docs/COMMANDS.md`, da root nel container `web`.

## Risultati

Eseguiti il 2026-12-27, a fine fase, una suite alla volta.

| Esecuzione | Test | Fallimenti |
|---|---|---|
| HTTP, ordine normale | 260 (3762 asserzioni) | 0 |
| HTTP, `--order-by=random` (seed 1798329137) | 260 (3762 asserzioni) | 0 |
| Unit, Integration, Concurrency, ordine normale | 1375 (16732 asserzioni) | 2 (i noti di `MediaServiceTest`) |

1375 = i 1373 della fase 2 più i 2 di concorrenza sul listino. Nessun avviso PHP in `debug.log` durante la suite HTTP (ogni test fallisce se ne compare uno).

Due test dei blocchi precedenti si aspettavano che i collegamenti a Impostazioni (`ApartmentsPageTest`) e Simulatore (`BookingsPageTest`) non ci fossero ancora: ora ne verificano la presenza.

## Blocco A (menu Listino, tariffe, regole, copia)

| File | Metodi | Origine |
|---|---|---|
| `tests/Support/Http/PricingHttpTestCase.php` | - | base comune: listino fittizio, moduli letti dalle pagine |
| `tests/Http/PricingPageTest.php` | 14 | listino di `AdminActionsTest` (modifica prezzi, date senza tariffa e regole, validazione e voci mancanti); `RulesAndPricesHttpTest` (conferma per 0 € o importi enormi, due schede sulla tariffa, regole che si sommano, versione della regola); copia periodi di `BookingToolsHttpTest` (4); nuovi: record eliminato nel frattempo (404), appartamento sconosciuto, `&amp;` e virgolette invariati |
| `tests/Http/PricingSecurityTest.php` | 6 | nuovo: nonce mancante, errato, nell'indirizzo, di un'altra azione o record, origine esterna, editor 403, anonimo, GET senza modifiche, database occupato |
| `tests/Concurrency/PricingConcurrencyTest.php` | 2 | nuovo: due tariffe sovrapposte in parallelo, due copie verso lo stesso appartamento |

## Blocco B (menu Sito, appartamenti senza galleria, servizi)

| File | Metodi | Origine |
|---|---|---|
| `tests/Support/Http/SiteHttpTestCase.php` | - | base comune: moduli inviati come fa un browser, dati ripristinati |
| `tests/Http/ApartmentsPageTest.php` | 14 | appartamenti di `AdminActionsTest` (modifica, dati non validi, disattivazione); `ApartmentContentHttpTest` (campi e suggerimenti, dettagli e servizi, errori con i valori, due schede, avviso sulle conseguenze); nota «Da X» di `RulesAndPricesHttpTest`; minimo persone di `MinimumGuestsHttpTest`; nuovi: elenco senza foto, testi invariati, id sconosciuti |
| `tests/Http/AmenitiesPageTest.php` | 8 | catalogo dei servizi di `ApartmentContentHttpTest`, più nomi invariati |
| `tests/Http/SiteSecurityTest.php` | 6 | nuovo: come per il listino, su appartamenti e servizi |

## Blocco C (impostazioni, simulatore)

| File | Metodi | Origine |
|---|---|---|
| `tests/Support/Http/SettingsHttpTestCase.php` | - | base comune: riga delle impostazioni e cache del sito di test ripristinate dopo ogni test |
| `tests/Http/SettingsPageTest.php` | 15 | parte admin di `SiteSettingsTest` (collegamento, tutti i campi, valori e testi con caratteri speciali mostrati come testo, salvataggio, modulo non valido, avviso senza testo, due schede, versione falsa, Storico); nuovi campi di `RulesAndPricesHttpTest`; nuovi: modulo inviato com'è, campo assente dalla richiesta, cache riscritta e non leggibile dal web (403), cache non scrivibile |
| `tests/Http/SimulatorPageTest.php` | 6 | i 3 del simulatore di `BookingToolsHttpTest`; nuovi: date occupate, preavviso come nota, collegamento dalla modifica della prenotazione |
| `tests/Http/SettingsSecurityTest.php` | 5 | nuovo: nonce mancante, errato, nell'indirizzo o di un'altra azione, origine esterna, POST sul simulatore 403, editor 403, anonimo, GET senza modifiche, database occupato |

Cambiati: `AdminAccessTest` (pagine nuove nell'elenco controllato, ordine dei menu e delle voci di Listino e Sito, Home collegata agli appartamenti), `HttpTestCase` (`PLUGIN_PAGES`; `amenities`, `apartment_amenities` e `site_settings` nel controllo `CHECKSUM TABLE`), `tests/Support/worker.php` (azioni per la concorrenza sul listino).

## Aspettative cambiate rispetto al vecchio sito

| Vecchio sito | Plugin | Perché |
|---|---|---|
| Database occupato: 503 | 409 con il messaggio e i valori scritti (azioni senza campi: messaggio e redirect) | coerenza con la fase 2 |
| POST anonimo alle Impostazioni: 401 | 302 verso `wp-login.php` | lo fa WordPress |
| Token CSRF | nonce legato ad azione e record, letto solo dal POST, più controllo dell'origine | decisione di fase 2 |
| Un campo assente dalle Impostazioni si svuota | mantiene il valore salvato | decisione di fase 3 |
| Cache non scritta: «controlla i permessi della cartella storage/cache» | `wp-content/lavolta-storage/cache` | cartella privata di WordPress |

## Esclusi

| Test | Motivo |
|---|---|
| `ApartmentContentHttpTest` 103, 136, 155, 168, 295 (righe) | galleria e numero di foto: fase 6 |
| `ApartmentContentHttpTest` 411–647 | pagine pubbliche: fasi 4 e 6 |
| `SiteSettingsTest` 106, 150, 162, 184, 316–408 | valori mostrati sul sito pubblico: fase 4 |
| `SiteSettingsTest` 434, 487 | pagina 503 pubblica: fase 4 |
| `RulesAndPricesHttpTest` 241, 261; `MinimumGuestsHttpTest` 25–147; `AdminActionsTest::testApartmentLimitsAreAppliedByThePublicRequest` | modulo pubblico: fase 5 (i metodi di `MinimumGuestsHttpTest` sul pannello, dal 147, sono già coperti qui in fase 3) |
| `RulesAndPricesHttpTest` 37–97 | richieste: già in fase 2 |
| `EndToEndTest` | fase 5 |
| `AdminStyleHttpTest` | menu e cornice sono di WordPress; resta `AdminStyleTest` |

## Non provato

- Aspetto a schermo delle pagine Impostazioni e Simulatore: nessuna verifica visiva.
- Permessi della cartella privata e rifiuto dal web della cache su un hosting vero (il test usa l'`.htaccess` con Apache).
