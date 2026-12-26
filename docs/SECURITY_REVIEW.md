# Security review

Stato: **ESEGUITA il 2026-10-06 (Fase 7)** sul codice reale, con prove automatiche (HTTP reale, database, processi) e verifiche manuali su Apache nel container. Non sostituisce un penetration test indipendente né una verifica legale della privacy.

## Ambiente / commit

- Data: 2026-10-06
- Branch/commit: `main`, partendo da `c90d6d6`; le correzioni sono nel commit della Fase 7
- PHP 8.2.34 (container `php:8.2-apache`), MariaDB 10.11, PHPMailer 6.x; `composer audit`: nessun avviso di sicurezza
- Non verificato: hosting reale, HTTPS reale, PHP-FPM, versioni diverse di PHP/MySQL

## Finding

| ID | Severità | Area/file | Evidenza / scenario | Correzione | Verifica | Stato |
|---|---|---|---|---|---|---|
| F1 | Media | `app/Security/RateLimiter.php` | Il limitatore salvava `sha256(IP)`: senza chiave un hash di un indirizzo IPv4 si inverte provando tutti gli indirizzi, quindi chi legge il database (backup, SQL injection altrove) ricavava gli IP dei visitatori per 24 h | HMAC-SHA256 con il segreto dell'applicazione (`app/Security/AppSecret.php`: `APP_SECRET`, in mancanza derivato dalle credenziali DB) | `SecurityIntegrationTest` (valore atteso = HMAC, diverso da SHA-256 semplice, il conteggio per client funziona); prova di sensibilità M2 rilevata | **Corretto** |
| F2 | Media | privacy / intero sistema | Nessun modo tecnico di esportare o cancellare i dati di una persona (SPEC §32) né una conservazione definita: richieste e prenotazioni restano per sempre | `app/Service/PersonalDataService.php` e `bin/privacy.php`: `export <email>` (JSON), `erase <email>` e `purge --months=N` che **anonimizzano** (nome, email, telefono, note, motivi, testi di email) mantenendo date e appartamento; simulazione di default, `--apply` per eseguire; richieste in attesa e soggiorni non finiti saltati salvo `--include-active`; voce di audit senza dati personali | `PersonalDataTest` (10 test, anche da riga di comando); prove M5, M6, M8 rilevate | **Riaperto il 2026-10-07 e chiuso di nuovo** (vedi "Riesame" sotto): lo Storico conservava il motivo scritto a mano di cancellazioni e blocchi e la correzione di Fase 7 non lo raggiungeva. La durata di conservazione resta una decisione del titolare: `DATA_RETENTION_MONTHS` vuoto = nessuna pulizia automatica |
| F3 | Bassa | `app/Http/Response.php`, `public/.htaccess` | Mancavano `Permissions-Policy`, `Cross-Origin-Opener-Policy`, `X-Permitted-Cross-Domain-Policies` e HSTS; `X-Powered-By: PHP/8.2.34` rivelava la versione | Intestazioni aggiunte a ogni risposta dell'applicazione; `X-Powered-By` rimosso (anche da Apache per i file statici); HSTS (`max-age=15552000`, senza `includeSubDomains`/`preload`) **solo** se `APP_URL` inizia con `https://` e `HSTS_MAX_AGE` non è 0 | `SecurityTest` su 11 tipi di risposta (home, 404, 405, 403, login, redirect admin, robots, sitemap…) e su 4 configurazioni HSTS; verificato con curl su Apache; prove M1, M3, M7 rilevate | **Corretto** |
| F4 | Bassa | `public/.htaccess`, `public/index.php` | Il limite di 1 MB si basava su `Content-Length`: un invio a blocchi (chunked) arrivava fino al limite di PHP (8 MB) | `LimitRequestBody 1048576` in `.htaccess` | Apache nel container: chunked 2 MB → 413, con `Content-Length` 2 MB → 413, richiesta piccola → risposta normale; `SecurityTest::testRequestBodiesAboveTheLimitAreRefused` per il controllo a livello applicazione | **Corretto** (il limite di Apache non è provabile con PHPUnit: verificato a mano) |
| F5 | Bassa | `app/Http/Controllers/AdminController.php` | Il blocco del login è per IP (5 errori in 15 minuti): un attacco da molti indirizzi non è limitato | Nessuna modifica: account unico, password minima di 12 caratteri scelta dal titolare, confronto a tempo costante anche per utenti inesistenti, sessioni legate alla password | `AdminSessionTest`, `AdminAccessTest` | **Rischio accettato** (vedi sotto) |
| F6 | Informativa | `FormToken`, `RateLimiter` | Il token del modulo pubblico non è monouso (un replay dello stesso modulo può creare più richieste) e il rate limit è per IP (utenti dietro lo stesso NAT lo condividono; dietro un proxy inverso `REMOTE_ADDR` potrebbe essere l'IP del proxy) | Nessuna modifica in Fase 7: replay limitato da rate limit (6 invii/ora), validazione e controllo di disponibilità. **Aggiornamento 2026-10-07:** lo stesso modulo inviato due volte (stesso token, stessi dati) ora produce una sola richiesta (chiave di invio, A2); il limite per IP resta | `PublicAntispamTest`, `ExistingFixesTest` | **Replay chiuso**; il rischio per IP condiviso resta accettato (`TRUSTED_PROXIES` non adottata: D4 = A), da verificare con l'hosting scelto |

Nessun finding di gravità alta o critica.

## Riesame del 2026-10-07 (prompt 15)

La review `docs/REVIEW_PRE_ROADMAP.md` ha trovato punti che la Fase 7 non copriva. Quelli del codice esistente sono stati corretti nel prompt 15, ciascuno con test (vedi `docs/TEST_REPORT.md`); gli altri hanno la fase indicata in `docs/TODO.md`.

| Rif. | Severità | Problema | Correzione | Stato |
|---|---|---|---|---|
| F2 / A1 | Alta | Il motivo di una cancellazione o di un blocco finiva in `audit_log` e **restava dopo l'anonimizzazione** dell'ospite. `PersonalDataTest` controllava solo la voce nuova, non le tracce: falso senso di sicurezza | Lo Storico registra solo `reason_present: true/false`; `bin/privacy.php audit-clean [--apply]` ripulisce le voci precedenti (idempotente); avviso sotto i campi "motivo" e "note"; la chiave di invio (derivata dai dati) viene azzerata con l'ospite. Test che legge **ogni** colonna di testo di **ogni** tabella dopo l'anonimizzazione | **Corretto** |
| A2 | Media | Doppio invio del modulo = due richieste e due email | `booking_requests.submission_key` UNIQUE (hash del token e dei dati), migrazione `0006`; secondo invio identico = stessa pagina "ricevuta", niente richiesta né email. Provato con 8 processi in parallelo | **Corretto** |
| A3 | Alta | "Rifiuta richiesta" era un clic irreversibile che inviava subito l'email | Pagina di conferma con riepilogo e anteprima dell'email reale; un POST diretto senza conferma non modifica nulla | **Corretto** |
| A7 | Alta | `.htaccess` era l'unica barriera davanti a `.env`, sessioni e log | `.htaccess` di negazione in `storage/`, `app/`, `migrations/`, `bin/`, `templates/`, `content/`, `docs/`, `prompts/`, `tests/`, `docker/`. **Difesa parziale**: serve solo dove il server legge i `.htaccess`; la difesa vera è il document root su `public/` e la verifica HTTP (prompt 26 e 32) | **Mitigato** (la verifica sull'hosting reale resta aperta) |
| A9 | Media | Moduli in 403 se il sito risponde anche su `www` | Redirect 301 delle GET verso l'host di `APP_URL`; nessun redirect senza `APP_URL`, dietro `X-Forwarded-Host` o per i POST; il passaggio a https resta all'hosting | **Corretto** |
| A10 | Media | Rate limit: "conta poi registra" lasciava passare più tentativi in parallelo | `RateLimiter::attempt()` registra prima e conta dopo (il tentativo corrente conta subito); un tentativo negato non viene conservato. Provato con 20 processi in parallelo: mai più del limite. Header di proxy ignorati (`TRUSTED_PROXIES` non adottata, D4 = A) | **Corretto** |
| A11 | Alta | Lo splitter delle migrazioni spezzava testi con `;` e righe che iniziano con `--` | Parser che rispetta apici, virgolette, backtick e commenti | **Corretto** |
| A12 | Media | Migrazioni senza lock né protezione dalle modifiche | `GET_LOCK` (due esecuzioni insieme: una sola applica), solo file `NNNN_nome.sql`, `migrations/CHECKSUMS` e test che fallisce se una migrazione rilasciata cambia; pre-controllo dei dati prima della `0007` | **Corretto** (checksum nel DB e registro: prompt 27) |
| A14 | Media | Invio "dopo la risposta" solo con PHP-FPM, nessun `ignore_user_abort` | Supporto a `litespeed_finish_request`; `ignore_user_abort(true)` prima dei lavori differiti | **Corretto** |
| A15 | Media | Messaggi di errore del database nei log (email, credenziali) | Per le eccezioni PDO si registrano solo SQLSTATE e codice del driver | **Corretto** |
| A16 | Bassa | `APP_ENV` sbagliato (es. `prod`) spegneva le protezioni | Valori ammessi `production`, `development`, `testing`; ogni altro valore = produzione, con un avviso nel log | **Corretto** |
| A17 | Bassa | La pagina "ricevuta" mostrava qualsiasi riferimento passato nell'indirizzo | Il riferimento si mostra solo se esiste ed è stato creato negli ultimi 15 minuti | **Corretto** |
| A18 | Bassa | Nessun avviso su cosa non scrivere in "motivo" e "note" | Frase sotto i campi della cancellazione, dei blocchi e delle prenotazioni manuali | **Corretto** (il modulo pubblico non è stato modificato) |
| B1 | Alta | Nessun controllo indipendente dell'unicità delle notti | `ConsistencyChecker` (sola lettura) e `bin/check-consistency.php`; pagina admin e allarme: prompt 26 | **Corretto** (parte comando) |
| B21 | Bassa | Caratteri invisibili e di direzione nei testi | Rimossi in `Request::input()` e `query()` (le password no) | **Corretto** |
| C12–C15 | Media | Stati impossibili possibili nel database | Migrazione `0007` con `CHECK` (cancellata ⇔ data di cancellazione, decisione ⇔ stato, limiti degli ospiti, email inviata ⇒ data di invio); la migrazione si ferma prima di toccare nulla se i dati esistenti li violano | **Corretto** |
| — | — | Test architetturali | Cinque guardiani sempre attivi: checksum delle migrazioni, ogni `<?=` dei template è escapato o in elenco, nessuna funzione che esegue comandi o codice in `app/`, nessun indirizzo esterno in `templates/` e `public/`, rotte admin in una matrice rivista | **Attivi** |

## Account e riautenticazione (prompt 17, 2026-10-08)

| Controllo | Come funziona | Prova |
|---|---|---|
| Cambio password dall'admin | `/admin/account`: password attuale + nuova due volte; tutte le regole di `PasswordPolicy`; la nuova password è controllata **prima** (un modulo con un errore evidente non consuma un tentativo); la password attuale è verificata con confronto a tempo costante (`password_verify`) | `AccountTest`, `PasswordPolicyTest` |
| Tentativi sulla password attuale | stesso `RateLimiter` (`attempt()`, 5 in 15 minuti per indirizzo, bucket proprio `admin_reauth`); anche con la password giusta, finché il limite è attivo, risposta 429; ogni errore conta tra gli accessi falliti (dashboard e Account) | `AccountTest`, `ReauthGuardTest` |
| Sessioni | un cambio password riallinea la sessione **corrente** (nuovo id, nuovo token CSRF, nuova impronta) e fa decadere le altre alla richiesta successiva; «Esci da tutti i dispositivi» alza `admin.session_version` (migrazione `0008`) senza cambiare la password | `AccountTest` |
| Riautenticazione riusabile (`ReauthGuard`) | conferma valida **5 minuti**, solo nella sessione che l'ha fatta; azzerata da cambio password, «Esci da tutti» e da un errore; indirizzo di ritorno ammesso solo se è un percorso semplice sotto `/admin` (niente schema, host, `//`, `..`, query), altrimenti `/admin`; orologio all'indietro non rende valida una conferma | `ReauthGuardTest` (26 test), `AccountTest` |
| Storico e log | «password cambiata» e «sessioni chiuse» senza hash, password né valori; i log non contengono mai le password (test che le cerca nell'intero file) | `AccountTest::testThePasswordIsNeverWrittenAnywhere` |
| Senza SSH | `create-admin.php --print-sql`: nessun accesso al database (provato con un database irraggiungibile), password mai tra gli argomenti (un secondo argomento è rifiutato), output solo SQL con l'hash, stesse regole della pagina; l'SQL crea l'account se la tabella è vuota, altrimenti aggiorna l'unico esistente, e si può importare due volte senza creare un secondo account | `CreateAdminCommandTest` |
| Nessun installer web | non esiste una pagina che crei l'amministratore | — |

Decisioni: D3 = A (nessun secondo fattore per ora, da riconsiderare se l'admin resta di una persona sola) e D6 = B (data dell'accesso precedente e accessi falliti in Account; nessuna email «nuovo accesso»). Il blocco del login resta per indirizzo (F5): per un attacco distribuito vedi l'email dopo molti tentativi nel prompt 24.

### Rischi che restano aperti dopo il prompt 15

1. **Blocco del login per IP** (F5): in dashboard si vede il numero di accessi falliti nelle ultime 24 ore; l'email al titolare dopo molti tentativi è nel prompt 24.
2. **IP dietro proxy o CDN** (D4 = A): si usa solo `REMOTE_ADDR`; se l'hosting usa un proxy tutti i visitatori condividerebbero lo stesso limite. L'avviso in "Stato del sistema" è nel prompt 26.
3. **I `.htaccess` di negazione non sostituiscono il document root su `public/`** (A7).
4. **Il motivo di un blocco resta nella tabella dei blocchi** (non è collegato a un ospite, quindi l'anonimizzazione non lo raggiunge): per questo c'è l'avviso sotto il campo.

## Impostazioni del sito (prompt 18, 2026-10-10)

| Controllo | Come funziona | Prova |
|---|---|---|
| Testi e link degli amministratori | ogni valore passa da `e()` (anche in JSON-LD con `JSON_HEX_*`); link solo `https://` con host, senza credenziali, spazi, virgolette, `<>`; nessun HTML interpretato | `SiteSettingsTest`, `SiteSettingsUnitTest` |
| Cache delle impostazioni | file di dati («`<?php exit; ?>` + JSON»), letto come testo, mai incluso; scrittura atomica; solo campi pubblici | `SiteSettingsUnitTest` |
| Database spento | 503 generico solo per errori di connessione temporanei, senza dettagli tecnici; gli altri errori restano 500 nel registro | `SiteSettingsTest`, `SecurityTest` |
| Due schede | blocco ottimistico (`row_version`), 409 senza perdere ciò che si è scritto | `SiteSettingsTest` |

## Libreria foto (prompt 19, 2026-10-10)

La superficie di attacco più grande della roadmap: un file scelto dall'utente viene letto, decodificato e riscritto.

| Controllo | Come funziona | Prova |
|---|---|---|
| Tipo di file | deciso dal **contenuto** (byte iniziali, `finfo`, `getimagesize`); estensione e `Content-Type` del browser ignorati; solo JPEG, PNG, WebP statici | `MediaServiceTest` (13 file ostili), `MediaUnitTest` |
| Codice nascosto nell'immagine | GD decodifica e riscrive i soli pixel: commenti JPEG, chunk di testo PNG, EXIF e miniature non sopravvivono | `testCodeHiddenInACommentOrATextChunk…` (cerca `<?php` e `system(` in master e varianti) |
| Esecuzione dalla cartella pubblica | `public/media/.htaccess`: nessun `php_*`, `Options -ExecCGI -Indexes`, `FilesMatch (?i)` su php/phtml/phar/cgi/pl/py/sh/htm/html/svg → 403; nomi e estensioni scritti solo dall'applicazione (`.jpg`/`.webp`) | `MediaAdminTest::testApacheDoesNotRunAScriptPlacedInThePhotoFolder` (5 varianti, anche `.PHP`) |
| Bomba di decompressione | il numero di pixel dichiarato nell'intestazione è confrontato con la memoria disponibile **prima** di `imagecreatefrom*` (stima 5 byte/pixel + riserva); massimo 40 megapixel; lato massimo 30000; picco di memoria misurato nel test | `MediaServiceTest` (PNG 20000×20000 di 100 byte; `memory_limit` basso) |
| Nomi e percorsi | solo `file_key` casuale di 128 bit; `MediaPaths` rifiuta ogni chiave non valida (`../`, byte nulli, maiuscole, lunghezza); il nome caricato non entra in percorsi, log, risposte né Storico | `MediaServiceTest::testOnlyTheFilesTheApplicationNamed…`, `MediaUnitTest` |
| Privacy | nessun EXIF/GPS in master e varianti; il file grezzo non è conservato; il credito (può essere una persona) non entra nello Storico | `MediaServiceTest`, `MediaAdminTest` |
| Disco e memoria | quota (1500 MB per default) con avviso all'80% e rifiuto; scrittura in una transazione con cancellazione di ciò che è già stato spostato; limite di frequenza (30/ora/indirizzo, risposta 429) | `MediaServiceTest`, `MediaAdminTest` |
| Dimensione della richiesta | solo `POST /admin/foto` può superare 1 MB (12 MB, o `post_max_size` se minore); ogni altra rotta resta a 1 MB, anche `POST /admin/foto/{id}` | `MediaAdminTest::testEveryOtherRouteStillRefusesMoreThanOneMegabyte` |
| Accesso | solo admin autenticato (303/401), CSRF su ogni POST (403), id non valido o inesistente → 404, l'eliminazione passa da una pagina di conferma | `MediaAdminTest`, `AdminAccessTest` |
| Output | descrizioni e crediti con `e()` ovunque (pagina Foto, modifica, attributo `alt`) | `MediaAdminTest::testADescriptionWithHtmlIsShownAsText` |

Limiti noti: nessuna scansione antivirus (C39: overkill, la ricodifica neutralizza i file poliglotti); non provato su un hosting reale né con PHP-FPM; `Options -ExecCGI` richiede che l'hosting consenta `AllowOverride Options` (come già fa `public/.htaccess` con `Options -Indexes`).

## Foto, servizi e dettagli degli appartamenti (prompt 20, 2026-10-10)

| Controllo | Come funziona | Prova |
|---|---|---|
| IDOR sulla galleria | spostare, togliere o aggiungere una foto richiede l'appartamento **e** la voce; una voce di un altro appartamento → «non trovata», nulla cambia; id non validi → 404 | `ApartmentContentTest::testNothingCanBeDoneWithTheGalleryOfAnotherApartment`, `ApartmentContentHttpTest::testChangingTheIdsInAForm…` |
| Integrità | chiavi esterne: foto in galleria non eliminabile (`RESTRICT`), servizio assegnato non eliminabile (`RESTRICT`), `CHECK` su `step_free`; il database rifiuta foto o servizi inesistenti | `ApartmentContentTest` (3 test sul database) |
| Conseguenze di una modifica | disattivare, spegnere le richieste online o abbassare la capienza con richieste o prenotazioni future → rifiuto finché non c'è conferma; nulla di esistente viene modificato (`CHECKSUM TABLE` prima e dopo) | `ApartmentContentTest`, `ApartmentContentHttpTest` |
| Blocco ottimistico | `row_version` su appartamenti e servizi; modulo senza versione rifiutato (409) | `ApartmentContentHttpTest` |
| Accesso | solo admin autenticato (303/401), CSRF su ogni POST (403), conferma di eliminazione con GET che non scrive | `ApartmentContentHttpTest::testNewAdminActionsNeedLoginAndAToken` |
| Output | descrizione breve, piano, nomi dei servizi e `alt` con `e()` in tutte le pagine IT/EN, schede, tabella e JSON-LD | `ApartmentContentHttpTest::testTextsOfTheAdminAreEscaped…` |
| Prestazioni (abuso) | due query per foto e servizi qualunque sia il numero di appartamenti; galleria al massimo 20 foto, servizi al massimo 30 | `ApartmentContentTest::testPhotosAndAmenities…` |

## Pagine e sezioni amministrabili (prompt 21, 2026-10-11)

| Controllo | Come funziona | Prova |
|---|---|---|
| IDOR sulle sezioni | modifica, Su/Giù, mostra/nascondi ed elimina richiedono la pagina **e** la sezione; una sezione di un'altra pagina → «non trovata», nulla cambia; chiavi e id non validi → 404 | `PageContentTest::testASectionOfAnotherPageIsNeverTouched`, `PageContentHttpTest::testChangingTheIdsInAnAddress…` |
| Pagine fisse | le sette pagine le inserisce la migrazione; il database rifiuta una pagina diversa, una bozza fuori da privacy e cookie, una foto principale fuori dalla home, sezioni su contatti e appartamenti | `PageContentTest::testTheDatabaseRefusesRowsThatBreakTheRules` |
| Link | solo `https://` con host, senza credenziali né spazi; si apre con `rel="noopener noreferrer"`; indirizzo e testo insieme | `PageContentTest::testInvalidSectionsAreRefused…`, `PageContentHttpTest::testEverySectionLinkIsHttpsAndOpensSafely` |
| Sezioni nascoste | non vengono mai lette dalla resa pubblica: assenti da HTML, sitemap, descrizione, Open Graph e JSON-LD in IT ed EN | `PageContentTest::testHiddenSectionsAreNeverRead`, `PageContentHttpTest` (2 test) |
| Output | HTML e `<script>` in ogni campo mostrati come testo in `<title>`, meta, Open Graph, JSON-LD, pagina e admin; JSON-LD sempre valido | `PageContentHttpTest::testMarkupInEveryFieldIsShownAsTextEverywhere` |
| Accesso | admin autenticato (303/401) e CSRF su ogni POST (403); la conferma di eliminazione con GET non scrive | `PageContentHttpTest::testEveryPagesActionNeedsLoginAndAToken` |
| Integrità | foto in uso non eliminabile (chiavi esterne `RESTRICT` e controllo con l'elenco), massimo 30 sezioni per pagina, blocco ottimistico su pagina e sezione | `PageContentTest`, `PageContentHttpTest` |
| Prestazioni (abuso) | tre query per pagina qualunque sia il numero di sezioni; testo di 5000 caratteri senza spazi non rompe il layout | `PageContentTest::testReadingAPageCostsThreeQueries…` |

## Importazione dei contenuti e vecchio indirizzo (prompt 22, 2026-10-11)

| Controllo | Come funziona | Prova |
|---|---|---|
| Nessuna sovrascrittura | la migrazione `0013` inserisce solo dove la riga non esiste e solo nelle pagine senza sezioni; rilanciata (anche tre volte) non cambia id, testi né ordine; non porta indietro una sezione eliminata | `ContentImportTest::testRunningTheImportAgainChangesNothing`, `…OwnersTextsAreNeverOverwritten`, `…APageThatAlreadyHasSectionsGetsNone`, `…ASectionTheOwnerDeleted…` |
| Fedeltà dei testi | ogni testo riletto dal database è identico byte per byte a quello di partenza (apici, accenti, `;`, virgolette, `--`, a capo, anche con il file convertito in CRLF) | `ContentImportTest::testEveryImportedTextIsByteForByte…`, `…LegalSectionsBecomeVisible…`, `…LineEndingsOfTheCheckout…` |
| Proposte mai pubbliche | sezioni «[DA VERIFICARE]» e «[DA SCRIVERE]» nascoste, solo italiano, nessuna foto; non possono essere mostrate finché il titolo le contiene (anche in minuscolo); assenti da pagine, sitemap e meta in IT/EN | `ContentImportTest::testAProposalCannotBeShown`, `…SavedAsVisible…`, `ContentImportHttpTest::testNoProposalAppearsAnywhereOnThePublicSite` |
| Pagine invariate | le 14 pagine IT/EN prima e dopo l'import: 10 identiche, 4 legali identiche tranne l'elemento `<section>` e gli `id` dei titoli | `ContentImportHttpTest::testAfterTheImportEveryPageInBothLanguagesIsTheSameAsBefore` |
| Redirect | `/dovesiamo`, `/dovesiamo/`, `/DoveSiamo`, con query: 301 → `/dintorni` in un passaggio, l'arrivo risponde 200; `/en/dovesiamo`, `/dove-siamo`, `/dovesiamo/altro` → 404; solo GET; tabella fissa, nessun redirect aperto | `ContentImportHttpTest::testTheOldAddressGoesToTheNewPageInOneStep`, `…OnlyTheOldAddressIsRedirected` |
| Contenuto come dato | nei testi del vecchio sito e di `content/*.php` non è stata trovata nessuna frase rivolta a un agente | lettura dei testi importati |
## Regole di prenotazione e strumenti del listino (prompt 23, 2026-10-11)

| Controllo | Come funziona | Prova |
|---|---|---|
| Minimo di persone | stesse regole a ogni passo e all'invio; l'indirizzo del passo 3 e un invio forgiato con 1 persona non salvano nulla | `MinimumGuestsHttpTest::testTheAddressOfStep3…`, `…AForgedSubmit…` |
| Preavviso | calcolato sul server da «oggi» in Italia (non UTC); provato attorno alla mezzanotte, al 29 febbraio, ai cambi d'ora, a fine anno | `DateEdgeCasesTest` (52 casi), `MinimumGuestsTest` |
| Prezzi | calcolo puro: totale = somma delle righe, mai negativo, notti coerenti, due soggiorni consecutivi con la stessa tariffa base, non scende aggiungendo adulti (400 scenari generati) | `PriceCalculatorPropertiesTest` |
| Concorrenza | modifica, ripristino e chiusura contro conferme, prenotazioni manuali, blocchi e tra loro; dopo ogni giro nessuna sovrapposizione e coerenza | `BookingToolsConcurrencyTest` (10 scenari × 6 giri) |
| Connessione interrotta | processo figlio ucciso da MySQL a metà transazione: niente a metà, richiesta in attesa, riprova possibile | `ConnectionDropTest` |
| Autorizzazione | 4 rotte nuove nella matrice `AdminAccessTest` (login e token su ogni POST) | `AdminAccessTest` |
| Doppio clic | seconda conferma/cancellazione/ripristino: messaggio chiaro, mai errore 500 | `RulesAndPricesHttpTest`, `BookingToolsHttpTest` |
| Storico senza dati personali | modifica prenotazione: solo date, numeri, totale e nomi dei campi | `BookingToolsTest::testDatesGuestsTotal…` |
| Blocco ottimistico | tariffe, regole e prenotazioni: la seconda scheda è rifiutata, quello che aveva scritto resta nel modulo | `PricingWarningsTest`, `RulesAndPricesHttpTest`, `BookingToolsHttpTest` |
| Prove di sensibilità | 11 guasti inseriti di proposito (minimo di persone, preavviso, minimo di notti, ripristino senza controllo, modifica che si conta due volte, copia sopra un periodo attivo, ecc.), tutti rilevati | vedi `TEST_REPORT` |
## Checklist minima

- [x] **Query parametrizzate / SQL injection:** tutte le query con dati dell'utente usano `prepare`; le sole `exec`/`query` con testo variabile contengono costanti interne (verificato leggendo ogni occorrenza). 20 stringhe ostili (UNION, DROP, null byte, a capo, unicode, 5000 caratteri…) su ogni parametro pubblico: nessun errore 500, database invariato, tabelle intatte (`SecurityTest`); filtri admin già provati in Fase 3
- [x] **Escaping output / XSS:** `e()` ovunque; payload XSS in nome, note, descrizioni e nomi degli appartamenti provati su pagine pubbliche e admin (Fasi 3, 5 e 7); CSP senza `unsafe-inline` né `unsafe-eval`, nessun JavaScript
- [x] **Validazione server-side:** `BookingService` valida tutto (date, ospiti, capienza, email, telefono, lunghezze, consenso); il browser non decide prezzo, stato, appartamento né lingua; tetti anti-abuso (60 notti, 20 persone…)
- [x] **CSRF:** admin con token di sessione + `Origin` su ogni metodo non sicuro (guardia di prefisso, nessuna eccezione); moduli pubblici con token firmato + `Origin`
- [x] **Sessioni/cookie:** `HttpOnly`, `SameSite=Lax`, `Secure` in HTTPS, `use_strict_mode`, rigenerazione dell'id al login, scadenza inattiva 2 h e assoluta 12 h, sessione legata all'impronta della password, nessun cookie ai visitatori (`AdminSessionTest`, `PublicPagesTest`)
- [x] **Password admin:** `password_hash` (bcrypt/default) con riesame automatico, minimo 12 caratteri, non comune né contenente nome utente o nome dell'agriturismo (`PasswordPolicy`), cambiabile dalla pagina Account (password attuale richiesta, limite di tentativi) e dalla riga di comando (anche con `--print-sql` per hosting senza SSH); un cambio chiude le altre sessioni
- [x] **Autorizzazione admin lato server:** default-deny su tutto `/admin` (anche URL inesistenti), matrice su ogni rotta registrata (`AdminAccessTest`)
- [x] **Rate limiting / limiti richiesta:** login admin (5/15 min per IP), invio richieste (6/ora per IP), corpo massimo 1 MB (applicazione e Apache)
- [x] **Upload:** non presenti
- [x] **Segreti / `.env` / repository:** `.env` mai tracciato (verificato con `git ls-files`), nessuna credenziale nei file versionati né nel diff; la cronologia contiene la credenziale Gmail del legacy **già revocata** dal titolare (P7) e le chiavi pubbliche Firebase del legacy; `storage/`, `vendor/`, `.git`, `docs/`, `tests/`, `bin/` non raggiungibili dal web (404)
- [x] **Dati personali nei log:** i log contengono solo percorso, tipo di evento e identificativi. Un test percorre un'intera richiesta, conferma, token falso, honeypot, rate limit, login fallito e CSRF rifiutato con valori-marcatore e controlla che nessun nome, email, telefono, nota, nome utente, password o IP compaia (`SecurityTest::testNoPersonalDataOrSecretReachesTheLogs`, prova M4 rilevata)
- [x] **SMTP secrets:** solo da variabili d'ambiente; `ErrorSanitizer` toglie password, indirizzi e testi del server (Fase 4); intestazioni email: ogni a capo in destinatario, oggetto e nome viene sostituito, indirizzi con a capo, virgole o `<>` rifiutati dalla validazione (`SecurityIntegrationTest`)
- [x] **Antispam pubblico:** honeypot, controllo temporale, token firmato, `Origin`, rate limit; nessun CAPTCHA né servizio esterno (`PublicAntispamTest`)
- [x] **Assenza pagamenti / dati carta:** nessun codice, campo o dipendenza di pagamento (Fase 1b, rimozione dei file legacy senza leggerne i dati)
- [x] **Error handling / leakage:** in produzione `APP_DEBUG` è ignorato; con il database inesistente le pagine rispondono 500 generico in italiano e in inglese, senza SQLSTATE, percorsi, nomi di database, password né stack trace, e con le intestazioni di sicurezza (`SecurityTest`)
- [x] **Dipendenze rilevanti:** `composer audit` pulito (PHPMailer, PHPUnit); nessuna dipendenza JavaScript né risorsa esterna nel sito
- [x] **Privacy tecnica:** consenso obbligatorio nel modulo (6 varianti provate), dati raccolti ridotti ai necessari (nome, cognome, email, telefono, note facoltative, date e ospiti), nessun tracking né cookie per i visitatori, esportazione e anonimizzazione disponibili (F2)

## Rischi accettati / residui

1. **Blocco del login solo per IP** (F5): un attacco distribuito non è fermato dal rate limit; mitigato da password lunga, account unico e assenza di indicazioni sull'esistenza dell'utente. Valutare un blocco per nome utente o l'autenticazione a due fattori se il titolare lo ritiene necessario.
2. **Token del modulo non monouso, rate limit per IP** (F6): impatto limitato (spam di richieste `pending` comunque visibili e gestite dal titolare). Da rivedere con l'hosting (NAT, proxy inverso: se `REMOTE_ADDR` è l'IP del proxy tutti i visitatori condividerebbero il limite).
3. **Segreto derivato dalle credenziali DB** quando `APP_SECRET` manca: funziona ma conviene impostare `APP_SECRET` in produzione (`docs/MISSING_DATA.md`).
4. **HSTS**: attivo solo con `APP_URL` in https. Una volta attivo, i browser rifiutano HTTP per 180 giorni: abilitare HTTPS prima.
5. **Cronologia Git:** contiene i file di configurazione del legacy (credenziale Gmail già revocata, chiavi Firebase pubbliche). Nessuna riscrittura della storia senza autorizzazione (P7).
6. **Dati già salvati nei backup** del database non sono toccati dall'anonimizzazione: i backup vanno ruotati o ripuliti secondo la politica del titolare.
7. **Non verificato:** HTTPS reale e cookie `Secure` in produzione, PHP-FPM, configurazione dell'hosting (permessi di `storage/`, versione di PHP), consegna reale delle email, test di penetrazione indipendente, informativa legale.
