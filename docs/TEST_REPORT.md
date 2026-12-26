# Test report

> Regola: non segnare PASS un test che non è stato realmente eseguito.

## Ambiente

- Data: 2026-10-05 (baseline audit)
- Commit/branch: `07baca4` / `main`
- PHP: non installato
- Database: non installato (legacy usa Firebase, non contattato)
- Browser/device: nessuno (solo richieste HTTP al dev server)
- Note ambiente: Windows 11, Node v24.18.0, npm 11.16.0

## Baseline stack legacy (React/Vite)

| Controllo | Comando | Risultato | Note |
|---|---|---|---|
| Install | `npm ci --no-audit --no-fund` | PASS | warning allow-scripts esbuild/protobufjs |
| Lint | `npm run lint` | FAIL | 90 errori (42 prop-types, 25 no-unused-vars, 14 no-undef, 9 no-unescaped-entities) |
| Build | `npm run build` | PASS | warning: `fotoSalso3.jpeg` non risolto, CSS syntax, chunk JS 676 kB |
| Dev server | `npx vite --port 5179` | PASS | `/` e `/dovesiamo` → HTTP 200 |
| Audit dipendenze | `npm audit --omit=dev` | 14 vulnerabilità | 8 moderate, 6 high |

I test della tabella seguente riguardano il nuovo sistema PHP e non sono applicabili allo stack legacy.

## Fase 1 — fondamenta PHP/MariaDB (2026-10-05)

Ambiente: Docker, PHP 8.2.34 + Apache (document root = root repository, fallback `.htaccess`), MariaDB 10.11. Verifiche manuali eseguite con `curl` e client `mariadb`; nessuna suite automatica ancora.

| Verifica | Procedura | Risultato | Evidenza |
|---|---|---|---|
| Sintassi PHP | `php -l` su `app/ bin/ public/ templates/` | PASS | nessun errore |
| DB da zero + migrazioni | `php bin/migrate.php` su DB vuoto | PASS | 2 migrazioni applicate, 10 tabelle, InnoDB `utf8mb4_unicode_ci` |
| Idempotenza migrazioni | seconda esecuzione | PASS | "Nothing to migrate." |
| Import alternativo (phpMyAdmin) | file SQL importati col client in DB di prova, poi eliminato | PASS | `schema_migrations` con 0001 e 0002, 6 appartamenti |
| Seed appartamenti | `SELECT` | PASS | 6 righe, solo nome/slug, altri campi NULL |
| CHECK date (`check_out = check_in`) | INSERT in `bookings` | PASS (rifiutato) | errore 4025 `chk_bookings_dates` |
| CHECK origine non valida | INSERT `origin='airbnb'` | PASS (rifiutato) | `chk_bookings_origin` |
| CHECK stato richiesta non valido | INSERT `status='approved'` | PASS (rifiutato) | `chk_booking_requests_status` |
| FK appartamento inesistente | INSERT `availability_blocks` | PASS (rifiutato) | errore 1452 |
| Default stato richiesta | INSERT senza stato (in transazione, rollback) | PASS | `pending` |
| Connessione app → DB | dashboard admin | PASS | conteggi 0 richieste / 6 appartamenti |
| Routing | `/` 200, `/non-esiste` 404, `POST /` 405, `/admin/` → 301 `/admin`, `HEAD /` 200 | PASS | |
| File privati non raggiungibili | `/.env`, `/app/...`, `/migrations/...`, `/bin/...`, `/templates/...`, `/legacy/.../.env`, `/.git/config`, `/docker-compose.yml`, `/AGENTS.md` | PASS | tutti 404 dall'app, nessun contenuto |
| Directory | `/assets`, `/storage` | PASS dopo correzione | inizialmente loop di redirect + esposizione del percorso `/public/assets/` (FAIL); risolto con `DirectorySlash Off`; ora 404. `/public` → 403 senza contenuto |
| Asset statici | `/assets/css/site.css` | PASS | 200 |
| Header di sicurezza | risposta di `/` | PASS | CSP, X-Frame-Options, nosniff, Referrer-Policy; nessun cookie sulle pagine pubbliche |
| Limite dimensione richiesta | POST 1,1 MB | PASS | 413 |
| `create-admin.php` | password corta / non coincidente / username non valido / valida | PASS dopo correzione | inizialmente fatal error su `stream_isatty` dopo lettura STDIN (FAIL), corretto; ora exit 1/1/1/0 |
| Login senza CSRF | POST | PASS | 400 |
| Login utente inesistente / password errata | POST | PASS | 422, messaggio generico |
| Escaping input nel form | username `<script>` | PASS | reso come `&lt;script&gt;` |
| Login corretto | POST | PASS | 303 → `/admin`, nuovo ID di sessione, cookie `HttpOnly; SameSite=Lax` |
| Header admin | `/admin` | PASS | `X-Robots-Tag: noindex, nofollow`, `Cache-Control: no-store` |
| Accesso admin non autenticato | `/admin` | PASS | 303 → `/admin/login` |
| Logout con CSRF errato | POST | PASS | sessione mantenuta |
| Logout | POST con token | PASS | dopo logout `/admin` → login |
| Rate limiting login | 6 tentativi errati | PASS | 5×422 poi 429; anche la password corretta riceve 429 durante il blocco |
| Audit log | creazione admin | PASS | riga `admin / created` |
| Log senza segreti | ricerca della password di test nei log | PASS | 0 occorrenze |
| Errore DB in development | DB fermo, POST login | PASS | dettaglio eccezione mostrato (solo debug) |
| Errore DB in production | DB fermo, `APP_ENV=production` | PASS | pagina generica 500, dettaglio solo nel log |
| Cookie `Secure` in HTTPS | — | NOT RUN | ambiente locale solo HTTP |
| Legacy dopo spostamento | `cd legacy && npm run build` | PASS | stessi warning della baseline |

## Fase 2A — booking e disponibilità (2026-10-05)

Ambiente: Docker, PHP 8.2.34, MariaDB 10.11, PHPUnit 10.5.66, database dedicato `agriturismo_test` (guardia: il nome deve finire con `_test`). Comando: `docker compose exec web composer test`.

| Suite | Test | Asserzioni | Risultato |
|---|---|---|---|
| `unit` (`StayDatesTest`, `GuestCountsTest`) | 85 | 105 | PASS |
| `integration` (disponibilità, regole, richieste, blocchi/cancellazione/atomicità) | 84 | 250 | PASS |
| `concurrency` (processi PHP reali con connessioni DB separate, 8 round per scenario) | 8 | circa 1400 | PASS |
| **Totale** | **177** | **1748 e 1751 nelle due esecuzioni** | **PASS in 2 esecuzioni consecutive, circa 75 s ciascuna** |

Scenari di concorrenza (ogni round: DB azzerato, N processi rilasciati nello stesso istante, poi controllo SQL indipendente delle sovrapposizioni):

1. 8 richieste per le stesse date confermate insieme: esattamente 1 conferma, 7 conflitti puliti, 7 richieste restano `pending`.
2. Stessa richiesta confermata da 8 processi: 1 sola prenotazione.
3. Conferma e rifiuto della stessa richiesta insieme: una sola decisione vince; stato e prenotazioni coerenti.
4. 3 conferme + 3 prenotazioni manuali + 2 blocchi sulle stesse date: o 1 prenotazione e 0 blocchi, o 0 prenotazioni e 2 blocchi.
5. 4 soggiorni adiacenti (check-out = check-in) in parallelo: tutti riescono.
6. 6 appartamenti diversi in parallelo: tutti riescono.
7. Cancellazione contro conferma sulle stesse date: la cancellazione riesce sempre; stato finale coerente.
8. 16 soggiorni casuali (seme fisso) in parallelo: nessuna sovrapposizione; successi dichiarati = prenotazioni salvate.

In tutti i round: nessun errore tecnico (nessuna eccezione, lock timeout o deadlock).

**Prova di sensibilità (mutation check, eseguita una volta a mano):** ho disattivato temporaneamente il lock sulla riga appartamento in `BookingService::withApartmentLock` (sostituendo `lockForUpdate` con una lettura semplice). Risultato: **3 test su 8 falliti** al primo round: 7 conferme su 8 per le stesse date, 6 prenotazioni confermate nello scenario misto, 19 coppie sovrapposte nello scenario casuale. Il codice originale è stato ripristinato (file identico alla copia salvata) e la suite è tornata verde. Questo dimostra che i test rilevano davvero le gare.

Difetti trovati durante la fase: nessuno nel codice di prodotto. Due errori miei nei test, corretti: un metodo helper in conflitto con `TestCase::status()` di PHPUnit, e uno scenario di concorrenza che creava una richiesta su date già occupate (la richiesta veniva correttamente rifiutata).

Limiti noti:

- Autorizzazione server-side delle azioni admin: **NON APPLICABILE ora**. Le azioni esistono solo come servizi e non sono esposte via HTTP; saranno testate in Fase 3 con l'interfaccia admin. Resta verificata la protezione di `/admin` (Fase 1).
- Provato solo su MariaDB 10.11; MySQL 8 non provato (comportamento atteso uguale per `SELECT ... FOR UPDATE` e `READ COMMITTED`).
- Nessun vincolo di esclusione a livello DB (MariaDB/MySQL non li supportano): l'invariante regge perché ogni scrittura passa da `BookingService`. Scritture dirette via SQL possono violarla.
- Il pricing è solo l'interfaccia `PriceQuoter` (implementazione nulla): `quoted_total_cents` resta NULL fino alla Fase 2B.

## Prompt 21 — pagine amministrabili (2026-10-11)

Ramo `fase-21-page-content` (partito da `main`, che contiene i prompt 18–20), PHP 8.2.34 con GD/exif/zip, MariaDB 10.11. Comandi nel container come `www-data`.

**Baseline prima delle modifiche:** vale l'ultima suite completa del prompt 20 (**1342 test, PASS**) su codice identico (`main` = `4b1c781`).

**Dopo le modifiche:**

| Comando | Esito |
|---|---|
| `composer test` (unit, integration, http, concurrency) | **1436 test, 14882 asserzioni, PASS** (12 min 48 s). Per suite: unit 501, integration 579, http 342, concurrency 14 |

Nuovi: 94 test (integration 65, http 29). Non eseguiti (**NOT RUN**): MySQL 8; hosting reale; prove manuali del «Prova tu» e confronto visivo con `docs/mockup-admin/pagine.html` e `pagina.html`; lettori di schermo.

**Un giro intermedio con 2 fallimenti, corretti:** il primo giro completo ha avuto 2 fallimenti in `Http\SiteSettingsTest` (due test del prompt 18 sul database spento). Era una vera conseguenza della fase: privacy e cookie ora leggono i testi dal database, quindi con il database spento rispondevano 503 invece di 200. Decisione (registrata in `DECISIONS`): la pagina **Contatti** continua a rispondere 200 (testi di prima + recapiti dalla cache); agriturismo, dintorni, privacy e cookie rispondono con la breve pagina 503 (un segnaposto con codice 200 verrebbe indicizzato). Il test del prompt 18 è stato aggiornato di conseguenza.

**Confronto «tabelle vuote = pagine di prima» (registrato):** prima di modificare le pagine ho salvato l'HTML delle 14 pagine pubbliche (IT ed EN: home, agriturismo, appartamenti, dintorni, contatti, privacy, cookie) dal sito locale; dopo le modifiche, con le tabelle vuote, **le 14 pagine sono identiche byte per byte** (esclusi i ritorni a capo CRLF dei vecchi modelli e il numero di versione del CSS). Per otto pagine (agriturismo, dintorni, privacy, cookie, IT ed EN) il confronto resta nei test: `tests/fixtures/pages_before_prompt21/` (titolo, descrizione e contenuto) e `PageContentHttpTest::testWithTheTablesEmptyThePagesAreTheOnesTheSiteAlwaysHad`.

**Nuovi test per area:**

| Area | File | Cosa prova |
|---|---|---|
| Schema, servizio, resa (database) | `Integration/PageContentTest` (65) | le sette pagine fisse e nessun testo inserito; il database rifiuta pagina sconosciuta, bozza fuori da privacy/cookie, foto principale fuori dalla home, sezioni su contatti e appartamenti, lingua sbagliata, foto in uso eliminata; salvataggio della pagina con Storico (vecchi e nuovi valori), «nessuna modifica» non cambia versione né Storico, 8 limiti (titolo 120, introduzione 1000, titolo per Google 120, descrizione per Google 300, IT ed EN) al limite esatto e oltre, solo spazi = vuoto, HTML conservato come testo, testo non UTF-8 rifiutato e caratteri di controllo tolti, due schede sulla stessa pagina, chiave sconosciuta, bozza ignorata fuori da privacy/cookie, foto principale (id non validi, inesistente, tolta); sezioni: aggiunta in ordine con Storico, solo cinque pagine ammesse, **la 31ª rifiutata** (e il tetto è per pagina), modifica con traduzioni e Storico, 22 casi non validi (visibile senza titolo, senza testo né foto, titolo/testo/testo del link troppo lunghi in IT ed EN, link a metà in tre modi, indirizzi `http:`, `javascript:`, `data:`, senza host, con credenziali, con spazio, troppo lungo; foto inesistente o non numerica; lista al posto del testo), sezione nascosta incompleta ammessa, **sezione di un'altra pagina intoccabile** (modifica, su, giù, nascondi, mostra, elimina), spostamenti e bordi, mostra/nascondi con versione e Storico, due schede sulla stessa sezione (anche senza versione), eliminazione con le traduzioni, **foto in uso** da home e sezioni (elenco e rifiuto, poi eliminabile); lettura pubblica: tutto vuoto a tabelle vuote, **sezioni nascoste mai lette**, completezza in inglese (cinque sezioni), «in preparazione» solo quando c'è qualcosa da tradurre, link a metà ignorato, sezione senza titolo italiano mai mostrata, foto con file mancanti = nessuna immagine, **tre query** con 0 e con 12 sezioni con foto (contatore `Questions`); formato dei testi (paragrafi, a capo, elenchi, voce vuota, HTML non interpretato) |
| Admin e sito pubblico (HTTP reale) | `Http/PageContentHttpTest` (29) | login (303/401) e token (403) su 8 azioni; **le 8 pagine di prima identiche al confronto registrato**; home, appartamenti e contatti invariati a tabelle vuote; elenco e moduli delle sette pagine (foto principale solo in home, bozza solo in privacy/cookie, avviso sulla cookie policy); chiavi e id sconosciuti → 404 (GET e POST, anche contatti/appartamenti per le sezioni); salvataggio e resa IT/EN (titolo, descrizione, introduzione, briciole, `noindex` assente); inglese senza testo = niente italiano; contatti e appartamenti; errori accanto ai campi con tutto conservato (422); **due schede sulla pagina (409, anche senza versione)**; **HTML e `<script>` in ogni campo** in `<title>`, meta, Open Graph, titoli, link, JSON-LD (resta JSON valido) e admin; ciclo completo di una sezione (aggiungi, due, sposta, modifica con elenco, nascondi/mostra, conferma di eliminazione senza scritture, elimina) e Storico; errori della sezione; 30 sezioni e la 31ª rifiutata con il messaggio; due schede sulla sezione (anche dopo un «nascondi»); **cambiare gli indirizzi non raggiunge sezioni di altre pagine** (6 POST e 2 GET); mostrare una sezione vuota; sezioni in ordine con paragrafi, a capo ed elenchi; **sezione nascosta assente da HTML, sitemap, descrizione, Open Graph e JSON-LD in IT ed EN**; sezioni incomplete omesse in inglese con «in preparazione»; segnaposto di prima senza sezioni visibili; **testo di 5000 caratteri senza spazi** e titolo di 120 (layout intatto, `overflow-wrap` nel CSS, anche nell'admin); link `https://` con `rel="noopener noreferrer"`; foto principale, `og:image`, `fetchpriority="high"` sulla sola prima immagine, `lazy` sulle altre, `width`/`height` ovunque; foto con file mancanti = segnaposto e nessuna `og:image`; foto in uso non eliminabili dalla pagina Foto; **avviso «Bozza» che segue la spunta**; pagina legale con sezioni; sitemap, robots, canonical, hreflang e titoli unici invariati |
| Guardiani esistenti | `ScopeTest`, `AdminAccessTest`, `ArchitectureGuardTest`, `SiteSettingsTest` | 4 tabelle nell'elenco; 13 rotte nuove nella matrice; due `e()` nei modelli; privacy/cookie con database spento (prompt 18) |

**Prove di sensibilità** (violazione introdotta di proposito, il test deve fallire; file ripristinati e verificati identici con `cmp` e `grep`): sezioni nascoste lette · sezione di un'altra pagina raggiungibile · 31ª sezione accettata · completezza in inglese ignorata · titolo della sezione non escapato · blocco ottimistico tolto (prima il solo controllo in alto: **non rilevato perché `RowVersion::update` lo ripete**, difesa in profondità; poi tolti entrambi i livelli: rilevato) · avviso «Bozza» sempre acceso · indirizzo del link non controllato · utilizzi delle foto da parte delle pagine non elencati → **9 su 9 rilevate** (la prova del blocco ottimistico richiede di togliere entrambi i livelli).

**Altre verifiche:** migrazione `0012` applicata al database di sviluppo e a quello di test e aggiunta a `CHECKSUMS`; scansione segreti del diff: solo nomi di campo e testi.

## Prompt 20 — foto, servizi e dettagli degli appartamenti (2026-10-10)

Ramo `fase-20-apartment-content` (partito da `main`, che contiene le fasi 18 e 19), PHP 8.2.34 con GD/exif/zip, MariaDB 10.11. Comandi nel container come `www-data`.

**Baseline prima delle modifiche:** vale l'ultima suite completa del prompt 19 (**1255 test, PASS**) su codice identico (`main` = `72bacc0`).

**Dopo le modifiche:**

| Comando | Esito |
|---|---|
| `composer test` (unit, integration, http, concurrency) | **1342 test, 13936 asserzioni, PASS** (12 min 34 s). Per suite: unit 501, integration 514, http 313, concurrency 14 |
| `composer test -- --order-by=random`, seme `1791632796` | **1342 test, 1 FAIL**: `Http\AdminMailTest::testRejectingInEnglishSendsAnEnglishMessage` → «Il server SMTP non ha risposto entro 2 secondi» (il server SMTP finto del test, a fine di una corsa di 13 minuti). **Intermittente e non legato alla fase**: l'intera classe `AdminMailTest` passa 3 volte su 3 da sola (21 test) e passa nel giro normale; non l'ho modificato |

Nuovi: 87 test (integration 55, http 32). Non eseguiti (**NOT RUN**): MySQL 8; hosting reale; prove manuali del «Prova tu» e il confronto con `docs/mockup-admin/appartamento.html` e `servizi.html`; lettori di schermo sulla tabella di confronto e sulla galleria.

**Un giro intermedio con 4 fallimenti, corretti (test esistenti che presumevano il vecchio modulo):** il primo giro completo ha avuto 4 fallimenti in `AdminActionsTest` e `PublicAdditionsTest`: inviavano il modulo dell'appartamento **senza `_version`**, che ora (blocco ottimistico, B14) viene rifiutato con 409. I test ora inviano la versione che il modulo ha al momento dell'apertura (`act()` la legge dal database); il comportamento nuovo è provato anche da test dedicati (versione vecchia o mancante → 409).

**Un difetto trovato dai test e corretto:** quando un modulo aveva un errore nei dettagli **e** nell'elenco dei servizi, veniva mostrato solo il primo; ora si riportano insieme (`ApartmentAdminService::update`). Un'altra correzione: l'elenco delle conseguenze veniva in ordine di tipo e non di data; ora è in ordine di data.

**Nuovi test per area:**

| Area | File | Cosa prova |
|---|---|---|
| Galleria, servizi, dettagli, conseguenze (servizio e database) | `Integration/ApartmentContentTest` (55) | foto aggiunte in ordine, la prima è la copertina; Su/Giù con i bordi che non fanno nulla; «Togli» lascia la foto nella libreria; duplicati, id inesistenti e 21ª foto rifiutati; **nessuna azione sulla galleria di un altro appartamento** (Su, Giù, Togli); foto in galleria non eliminabile (applicazione **e** chiave esterna) e di nuovo eliminabile dopo averla tolta; catalogo iniziale = 7 servizi non attivi e nessuna assegnazione (né foto) inventata; creazione, modifica, ordine, 8 nomi non validi (vuoto, spazi, 1 lettera, 61, doppione anche in altra maiuscola, inglese corto o lungo), due schede su un servizio, servizio in uso non eliminabile con i nomi degli appartamenti (e chiave esterna), servizio libero eliminabile; assegnazione ai servizi con Storico dei nomi, elenco mancante = invariato, vuoto = tolti, **6 elenchi di id ostili** rifiutati senza salvare nulla, massimo 30; un servizio non attivo si assegna ma non si mostra, nome inglese con ripiego italiano; piano, «accessibile senza scale» a tre stati, descrizione breve (una riga, 160), 6 dettagli non validi, bambini = capienza ammessi, HTML come testo, Storico; due schede sull'appartamento; **conseguenze (A6, B10)**: disattivare con una prenotazione e una richiesta future → rifiuto, elenco (riferimento, date, persone, motivo, in ordine di data), nulla salvato e **`CHECKSUM TABLE` invariato**; con conferma salva, Storico `consequences_confirmed = 2`; richieste online spente → solo le richieste; capienza → solo i gruppi che non ci stanno più (4 rifiuta, 5 passa); modifiche che non toccano nessuno senza conferma; richieste rifiutate, prenotazioni cancellate e soggiorni finiti ieri non elencati; **query**: due query per foto e servizi con 1 o con 6 appartamenti (contatore `Questions`); file mancanti saltati; copertina; migrazione senza dati inventati; `CHECK` e chiavi esterne del database |
| Admin e sito pubblico (HTTP reale) | `Http/ApartmentContentHttpTest` (32) | 9 POST nuovi e 3 GET richiedono login (401/303) e token (403); gestione completa delle foto dalla pagina dell'appartamento; **IDOR via indirizzo** (voce di Rosa da Mimosa: nulla cambia, messaggio, Rosa intatta); id non validi → 404; foto in uso non eliminabile dalla pagina Foto; il modulo con i campi nuovi, i limiti e l'avvertimento sull'accessibilità; salvataggio; errori accanto ai campi con tutto conservato (5 errori insieme); due schede (409 anche senza versione); **disattivazione con richiesta e prenotazione future: 409 con l'elenco, casella «Ho capito, salva comunque», valori conservati, poi salvataggio e Storico**; colonna Foto nell'elenco; catalogo con i 7 servizi non attivi, aggiunta, modifica, spostamento, eliminazione con conferma; doppione e nomi non validi; servizio in uso con i nomi; due schede su un servizio e 404; HTML mostrato come testo; **sito**: senza foto pagine come prima (segnaposto, nessun `og:image`); galleria con copertina `fetchpriority="high"` e le altre `lazy`, `width`/`height` su ogni immagine, descrizioni, WebP; inglese con ripiego italiano; varianti servite; **file mancanti → segnaposto e 200**; copertina nelle schede e nell'anteprima social (`og:image` assoluto ≤ 1200 px, `summary_large_image`, `image` nel JSON-LD) solo con foto; appartamento inattivo resta 404; descrizione breve per lingua; servizi del catalogo (attivi, inglese, ripiego), vecchio testo come ripiego e poi non più usato; piano e accessibilità solo se indicati (sì/no); **tabella di confronto** (scorrimento, `caption`, `th scope`, trattino con «non indicato», IT/EN, solo da due appartamenti); escape ovunque; descrizione per Google (dedicata → breve → 155 caratteri) |
| Guardiani esistenti | `ScopeTest`, `AdminAccessTest`, `ArchitectureGuardTest` | 3 tabelle nell'elenco; 12 rotte nuove nella matrice; `$cell(...)` rivisto nelle uscite sicure |

**Prove di sensibilità** (violazione introdotta di proposito, il test deve fallire; file ripristinati e verificati identici con `cmp`): azione di galleria che ignora l'appartamento (IDOR) · conseguenze mai chieste · soggiorni passati elencati · servizi non attivi mostrati · limite di 20 foto sbagliato di uno · blocco ottimistico tolto · file mancanti non rilevati · tutte le immagini `eager` → **8 su 8 rilevate**.

**Altre verifiche:** migrazione `0011` applicata al database di sviluppo e a quello di test e aggiunta a `CHECKSUMS`; la pagina pubblica `/appartamenti` del sito locale risponde 200 con la tabella; scansione segreti del diff: solo nomi di campo e testi.

## Prompt 19 — libreria foto (2026-10-10)

Ramo `fase-19-media-library` (partito dal ramo 18), PHP 8.2.34 **con GD (JPEG, PNG, WebP), exif, zip e fileinfo** (immagine Docker ricostruita con il consenso dell'utente), MariaDB 10.11. Comandi nel container come `www-data`.

**Baseline prima delle modifiche:** vale l'ultima suite completa del prompt 18 (**1126 test, PASS**) su codice identico, a meno di documenti.

**Dopo le modifiche:**

| Comando | Esito |
|---|---|
| `composer test` (unit, integration, http, concurrency) | **1255 test, 13206 asserzioni, PASS** (12 min 24 s), con le 6 foto di prova D4 presenti nel database e nelle cartelle locali. Per suite: unit 501, integration 459, http 281, concurrency 14 |
| `composer test -- --order-by=random --random-order-seed=1791627352` | **1255 test, 13198 asserzioni, PASS** (12 min 16 s) |

Nuovi: 129 test (unit 33, integration 75, http 21). Non eseguiti (**NOT RUN**): MySQL 8; hosting reale (`memory_limit` reali, GD/WebP del fornitore, permessi di `storage/media/` e `public/media/`); PHP-FPM; `public/media/.htaccess` con `AllowOverride` ridotto; HEIC reale di un iPhone (il test usa un'intestazione `ftypheic`); disco pieno reale (simulato con cartelle non scrivibili e con un errore dopo 1, 3 o 5 file); i passi manuali del «Prova tu».

**Un giro intermedio con 27 fallimenti in ordine casuale, corretti (difetti dei miei test, non del codice):** il primo giro casuale (seme `1791627352`) ha avuto 27 fallimenti: un test mio (`testConsistencyCheckFindsOrphanFilesAndLeftoverFolders`) lasciava nella cartella temporanea due file «orfani» che, in quell'ordine, finivano sotto i test successivi, e `ConsistencyCheckerTest::testTheCommandReportsAndSetsTheExitCode` lanciava il comando contro le **cartelle vere** (dove ora ci sono le foto di prova D4, che per il database di test sono «orfane»). Correzioni: `DatabaseTestCase::resetDatabase()` svuota del tutto le cartelle temporanee (mai la vera `public/media/`) e il comando riceve `MEDIA_STORAGE_PATH`/`MEDIA_PUBLIC_PATH` di prova. Lo stesso seme ora passa.

**Altri difetti trovati dai test e corretti durante la fase:** il controllo «descrizione generica» veniva dopo quello della lunghezza (la parola «foto» diceva «troppo corta» invece di «generica»); l'`.htaccess` non fermava `evil.PHP` (maiuscolo): ora `FilesMatch (?i)`; le cartelle `<aa>` vuote restavano dopo un errore (ora `rmdir` se vuota); tronco JPEG: oltre al segnale di GD si controlla che il marcatore di fine immagine sia vicino alla fine del file.

**Nuovi test per area:**

| Area | File | Cosa prova |
|---|---|---|
| Parti pure | `Unit/MediaUnitTest` (33) | orientamento EXIF letto dai byte per i valori 1–8, EXIF assente / troncato / con offset fuori dai dati = nessuna rotazione; limiti letti da `upload_max_filesize`/`memory_limit` (`8M`, `2G`, `-1`…); il massimo in pixel segue la memoria rimasta (con `memory_limit` basso e con `-1`); percorsi costruiti solo da una chiave valida (7 chiavi ostili: `../`, byte nulli, maiuscole, lunghezze); 16 descrizioni generiche e non; il tipo dal contenuto e non dal nome; ogni rifiuto ha il suo messaggio e nessuno contiene percorsi |
| Servizio e database | `Integration/MediaServiceTest` (66) | upload JPEG/PNG/WebP: master ≤ 2400 px, varianti 480–1600 mai ingrandite, nomi solo dalla chiave (nome `../../IMG_0001 vacanza.JPG` ignorato), peso totale per la quota, Storico; **EXIF e GPS assenti** in master e varianti; foto ruotata raddrizzata; PNG trasparente su bianco; **13 file ostili o particolari** (PHP rinominato, polyglot GIF/PHP, SVG con script, GIF, HEIC, CMYK, PNG 16 bit, PNG e WebP animati, JPEG e PNG troncati, file vuoto, bomba da 20000×20000 px) rifiutati con il motivo giusto, un messaggio per la persona, **picco di memoria misurato** (rifiutati prima della decodifica) e nulla lasciato su disco né nel database; messaggi con le istruzioni (iPhone, RGB, 8 bit, megapixel); file oltre 10 MB; 6 errori di upload di PHP; codice `<?php` nascosto in un commento JPEG o in un chunk PNG assente dopo la ricodifica; 8 nomi file ostili; doppioni segnalati e nomi diversi; `memory_limit` basso: foto grande rifiutata con messaggio, piccola accettata; **tutto o niente**: cartella pubblica non scrivibile, cartella dei master non scrivibile, errore dopo 1/3/5 file spostati, errore del database dopo la creazione dei file; 15 descrizioni non valide; HTML conservato come testo; campi facoltativi vuoti = NULL; modifica con controllo di versione e Storico (il credito non entra); rigenerazione delle versioni e controllo di coerenza; master mancante; eliminazione di riga + versioni + master; foto in uso non eliminabile; quota (50%, 85%, piena, oltre il limite) e spazio predefinito 1,5 GB; `CHECK` del database; file orfani e cartelle di lavoro trovati dal controllo |
| Riga di comando | `Integration/OptimizeImagesCommandTest` (4) | larghezze richieste senza ingrandire, larghezze predefinite, originale intatto (hash), nessun EXIF/GPS nelle varianti, input inutilizzabili (PHP, HEIC, file mancante, nome base non valido) rifiutati con messaggio e senza scrivere nulla |
| Impostazioni | `Integration/SiteSettingsServiceTest` (+5) | spazio per le foto: 199, 20001, lettere, decimali rifiutati; 200, 1500 e 20000 accettati; vuoto = predefinito |
| Admin (HTTP reale) | `Http/MediaAdminTest` (21) | anonimo 303/401 e nessun file; POST senza token 403; ogni azione serve login e token; menu; pagina con limiti reali del server (`upload_max_filesize`, `post_max_size`, `memory_limit`, megapixel), spazio, avviso sull'originale non conservato, nessun JavaScript; **upload vero (multipart)**: 303, elenco con anteprima, `<picture>` con WebP e JPEG, dimensioni dichiarate, nome del file mai mostrato, varianti servite (200, tipo, **senza GPS**), master non raggiungibile dal web (404); doppione segnalato; HEIC / PHP rinominato / bomba: 422 con messaggio, descrizione conservata, nessuna fuga tecnica, nulla su disco; errori accanto ai campi con `aria-describedby`; HTML nelle descrizioni mostrato come testo; file tra 10 e 12 MB: messaggio; oltre 12 MB: 413; **ogni altra rotta (anche `POST /admin/foto/{id}`) resta a 1 MB**; 31° caricamento in un'ora: 429; modifica e due schede (409 con valori conservati); 404 per id inesistenti o non validi; rigenera; eliminazione con pagina di conferma; Storico (senza credito); **Apache nel container: `evil.php`, `.phtml`, `.php5`, `.phar`, `.PHP` → 403, immagini servite, nessun elenco di cartella**; `.htaccess` senza direttive `php_*` |
| Guardiani esistenti | `ScopeTest`, `AdminAccessTest`, `ArchitectureGuardTest` | tabella `media` nell'elenco; sette rotte nuove nella matrice; `ImageSet::pictureFromMedia` e `(int) $row['id']` rivisti nella lista delle uscite sicure |

**Prove di sensibilità** (violazione introdotta di proposito, il test deve fallire; file ripristinati e verificati identici con `cmp`): controllo dei pixel saltato (un PNG da 400 megapixel manda in crash il test: rilevata) · controllo CMYK tolto · sfondo trasparente nero · orientamento EXIF ignorato · file già spostati non rimossi dopo un errore · descrizioni generiche accettate · quota ignorata · credito scritto nello Storico · `.htaccess` che non blocca gli script · `.htaccess` senza `(?i)` · limite del caricamento riportato a 1 MB · limite alto per ogni rotta → **12 su 12 rilevate**.

**Prova D4 (collaudo con foto vere, solo nel database locale):** 6 foto del legacy (ricavate dalla cronologia Git) caricate con credito «LEGACY – NON PUBBLICARE»: un JPEG da iPhone 4032×3024 con EXIF (master 1800×2400, **dritto**, senza `Exif` né `GPS`), un JPEG da 4,9 MB 4176×2784, due 1024×651, una miniatura 259×194, un PNG 520×388. Tutte accettate; `php bin/check-consistency.php` → «Nessuna incoerenza trovata»; nessuna foto compare in `git status`.

**Altre verifiche:** migrazione `0010` applicata al database di sviluppo e a quello di test e aggiunta a `CHECKSUMS`; scansione segreti del diff: solo nomi di campo e testi. Non ho aperto né stampato `.env`, `storage/sessions`, `storage/mail`, né `legacy/src/EmailStatus/.env`.

## Prompt 18 — impostazioni del sito (2026-10-10)

Ramo `fase-18-site-settings`, PHP 8.2.34, MariaDB 10.11. Comandi nel container come `www-data`. Docker Desktop era spento all'inizio della sessione ed è stato avviato.

**Baseline prima delle modifiche** (`composer test` su `main`, 10 min circa): **1005 test, 1 FAIL**: `Concurrency\ConcurrencyTest::testManyParallelAttemptsNeverLetMoreThanTheLimitThrough` → `SQLSTATE[40001] Deadlock found` (1213) in un worker. Non legato alla fase (non tocca le impostazioni). Rilanciato da solo 3 volte: **3 PASS** (248 asserzioni). Intermittente; registrato in `TODO` per il prompt 28. Non corretto qui (fuori scope).

**Dopo le modifiche:**

| Comando | Esito |
|---|---|
| `docker compose exec -u www-data web composer test` (unit, integration, http, concurrency) | **1126 test, 12241 asserzioni, PASS** (10 min 34 s). Per suite: unit 468, integration 384, http 260, concurrency 14 |
| `composer test -- --order-by=random`, seme `1791624165` | **1126 test, 12235 asserzioni, PASS** (10 min 42 s) |

Nuovi: 121 test (unit 39, integration 58, http 24). Non eseguiti (**NOT RUN**): MySQL 8, hosting reale (permessi di `storage/cache/`, `Retry-After` e pagina 503 dietro un vero server web con `.htaccess` ridotto), PHP-FPM con opcache attivo (la cache è letta come testo, quindi non dovrebbe contare, ma non è provato), prove manuali dei passi «Prova tu» e il confronto con la bozza `docs/mockup-admin/impostazioni.html`.

**Un giro intermedio con 1 fallimento, corretto (decisione di progetto, non un difetto):** il primo giro completo dopo le modifiche ha avuto 1 fallimento in `Http\SecurityTest::testServerErrorsShowNothingEvenWithDebugSwitchedOnInProduction`: il test usa un database inesistente come esempio di errore del server e si aspetta 500, mentre la mia prima versione trasformava in 503 anche «database sconosciuto» e «accesso negato». Ho ristretto il 503 ai soli guasti di connessione temporanei (1040, 1129, 2002, 2003, 2006, 2013): una configurazione sbagliata non è un «torna tra poco» e deve restare un 500 nel registro. Il test esistente non è stato cambiato.

**Un secondo difetto trovato dai miei test, corretto:** il primo formato della cache (array PHP letto con `include`) veniva servito in modo obsoleto da opcache dal server di prova (`testTheNoticeDisappearsByItself…` mostrava l'avviso di un test precedente). La cache è ora una riga `<?php exit; ?>` + JSON letta come testo (nessun `include`), e un test verifica che un valore con `<?php …` resti un dato e che il file lanciato come PHP non stampi nulla.

**Nuovi test per area:**

| Area | File | Cosa prova |
|---|---|---|
| Parti pure | `Unit/SiteSettingsUnitTest` (39) | P.IVA (valida, cifra di controllo, lunghezza, lettere); 18 casi di link (https ammessi; `javascript:`, `data:`, `http:`, `//`, `mailto:`, credenziali, spazi, tab, virgolette, `<>`, host senza punto, troppo lungo rifiutati); campi vuoti alla nascita; normalizzazione delle righe del database; avviso (acceso/spento, lingua, ultimo giorno incluso, scaduto, senza testo inglese); orari e regole mai nella lingua sbagliata; cache: scrittura atomica senza file temporanei, solo campi pubblici e nessun segreto, file rovinato / altra versione / senza intestazione / vuoto ignorato, valori con virgolette e codice PHP restano dati, file lanciato come PHP non stampa nulla; `Connection::isUnavailable` (solo connessione); `Contacts` (impostazioni poi `.env`, un campo vuoto non cancella `.env`, telefono di `.env` solo senza altri telefoni, link Maps, firma) |
| Servizio e database | `Integration/SiteSettingsServiceTest` (50) | riga unica vuota alla nascita e non duplicabile; salvataggio, normalizzazione, versione +1, Storico con vecchio/nuovo solo dei campi cambiati; nessuna modifica = nessuna versione né Storico; HTML salvato come testo; **31 valori non validi** (telefoni, email, WhatsApp, lunghezze, P.IVA, link, orari, finestra di arrivo, avviso senza testo / data non valida / data passata) rifiutati senza salvare nulla; più errori insieme; valori al limite accettati; i `CHECK` del database rifiutano avviso senza testo, finestra invertita e P.IVA non numerica; due schede: la seconda è rifiutata senza sovrascrivere; modulo senza versione rifiutato; nomi di tabella strani rifiutati; cache riscritta ad ogni salvataggio, non toccata se nulla cambia, ricreata se manca, modifica diretta nel database non vista finché non si riscrive |
| Email | `Integration/SiteSettingsMailTest` (8) | conferma italiana e inglese e rifiuto con firma dalle impostazioni; senza impostazioni la firma è il solo nome (testo identico a prima); a capo e intestazioni (`\r\nBcc:`) rifiutati dal modulo e comunque appiattiti; orari comuni nella conferma; orari dell'appartamento vincono, campo per campo; nessun orario se non configurati; bozza di cancellazione firmata e ancora da completare |
| Admin e sito pubblico (HTTP reale) | `Http/SiteSettingsTest` (24) | anonimo: 303/401; POST senza token 403; voce di menu; modulo con ogni campo, etichetta vera, limite, frase «se lo lasci vuoto», `aria-describedby`, nessun JavaScript; valori mostrati con escape; salvataggio → Contatti IT/EN e piè di pagina con telefoni, tel:, mailto:, WhatsApp, Maps del titolare, link, orari, P.IVA/REA; JSON-LD dalle impostazioni; campi svuotati spariscono senza segnaposto; installazione vuota senza recapiti; testi ostili escapati ovunque, anche nel JSON-LD (`</script>`); modulo non valido: 422, riepilogo, `aria-invalid`, valori conservati, nulla salvato; avviso acceso senza testo; **due schede: 409, valori scritti conservati, link per ricaricare, prima modifica intatta**; versioni mancanti/false rifiutate; Storico; avviso in ogni pagina e lingua (`role="region"`, mai `alert`, sopra l'intestazione), assente in inglese senza testo inglese, **sparisce dopo l'ultimo giorno anche con la cache**, testo HTML mostrato come testo; orari e regole comuni sulla pagina appartamento e l'appartamento che vince; `.env` come riserva; **database spento**: Contatti, Privacy e Cookie rispondono dalla cache con l'avviso, home / appartamenti / appartamento rispondono 503 con `Retry-After: 120`, `noindex`, contatti dalla cache, in IT e EN e senza alcun dettaglio tecnico, l'admin risponde 503; senza cache le pagine rispondono con i contatti di `.env` |
| Guardiani esistenti | `ScopeTest`, `AdminAccessTest`, `ArchitectureGuardTest` | `site_settings` nell'elenco delle tabelle; due rotte nuove nella matrice; `$field(…)` e `row_version_field($version)` rivisti nella lista delle uscite sicure dei template |

**Prove di sensibilità** (violazione introdotta di proposito, il test deve fallire; file ripristinati e verificati identici con `cmp`): controllo di versione tolto (sia dal servizio sia dall'`UPDATE`: da solo uno dei due livelli **non** fa fallire nulla, è difesa in profondità) · l'ultimo giorno dell'avviso ignorato · link `http://` accettati · nome dell'azienda nel piè di pagina senza `e()` · il 503 mai usato · firma delle email senza il telefono · telefono di `.env` mostrato anche con un cellulare nelle impostazioni → **7 su 7 rilevate** (più la prova combinata sul blocco ottimistico).

**Altre verifiche:** migrazione `0009` applicata al database di sviluppo e a quello di test (`bin/migrate.php`, `--status`) e aggiunta a `CHECKSUMS`; scansione segreti del diff: solo nomi di campo e testi (nessun `.env*`, nessun valore). Non ho aperto né stampato `.env`, `storage/sessions`, `storage/mail`, `legacy/`.

## Prompt 17 — account admin gestibile senza SSH (2026-10-08)

Ramo `fase-17-admin-account`, PHP 8.2.34, MariaDB 10.11. Tutti i comandi nel container sono eseguiti come `www-data` (`docker compose exec -u www-data web ...`), come Apache.

**Baseline prima delle modifiche:** nessuna suite rieseguita all'inizio; vale l'ultima completa del prompt 16 (**906 test, 10919 asserzioni, PASS**), perché `git diff c424b28 HEAD` su `app`, `bin`, `public`, `templates`, `migrations`, `tests` era vuoto (il prompt 16 ha cambiato solo documenti). Dichiarato in `DECISIONS`.

**Dopo le modifiche:**

| Comando | Esito |
|---|---|
| `docker compose exec -u www-data web composer test` (unit, integration, http, concurrency) | **1005 test, 11494 asserzioni, PASS** (7 min 42 s). Per suite: unit 429, integration 326, http 236, concurrency 14 |
| `composer test -- --order-by=random`, seme `1791415114` | **1005 test, 11498 asserzioni, PASS** (7 min 41 s) |

Nuovi: 99 test. Non eseguiti (**NOT RUN**): MySQL 8, hosting reale, import dell'SQL in un vero phpMyAdmin (l'SQL è importato statement per statement con lo stesso parser delle migrazioni su un database di prova), prove manuali dei passi «Prova tu».

**Un giro intermedio con 2 fallimenti, corretti (non difetti del codice):** il primo giro completo ha avuto 2 fallimenti in test esistenti che presumevano lo stato precedente. `ScopeTest::testTheOnlyLoginIsTheAdminLoginAndThereIsNoSignUp` (guardiano delle rotte di accesso) ha segnalato le 5 rotte nuove di Account e di conferma: riviste e aggiunte all'elenco con il motivo. `DataConstraintsMigrationTest` presumeva che la `0007` fosse l'ultima migrazione: ora usa solo le precedenti e controlla la `0007` per nome.

**Nuovi test per area:**

| Area | File | Cosa prova |
|---|---|---|
| Regole della password | `Unit/PasswordPolicyTest` (31) | minimo 12 e massimo 1024; comune anche con maiuscole, cifre, simboli o caratteri «somiglianti» (`P@ssw0rd`), nome utente (anche senza trattino o con spazi), nome dell'agriturismo (anche `Agr1tur1sm0`), ripetitiva, solo cifre, uguale all'attuale; una frase lunga con la parola «famiglia» è accettata; l'elenco è un file di sole lettere minuscole senza doppioni |
| Riautenticazione | `Integration/ReauthGuardTest` (26) | valida 5 minuti esatti e non oltre; un orologio all'indietro non la rende valida; password sbagliata = nessuna conferma, tentativo contato e tra gli accessi falliti; 5 errori e anche la password giusta è rifiutata (429), altri indirizzi non toccati; un successo azzera gli errori; indirizzo di ritorno ammesso solo se percorso semplice sotto `/admin` (16 casi ostili: altro sito, `//`, `..`, query, a capo, backslash, `javascript:`) |
| Pagina Account (HTTP reale) | `Http/AccountTest` (33) | accesso negato senza login (303/401); POST senza token, con token sbagliato o da un altro sito = 403 e nulla cambia; accessi (precedente, questo, falliti 24 h); password attuale errata, nuova troppo corta/vuota/diversa/comune/con nome utente/uguale: nessun cambio e messaggio chiaro; un modulo con errore evidente non consuma tentativi; successo: vecchia password rifiutata, nuova accettata, **altro dispositivo disconnesso, sessione corrente valida con nuovo id**; password mai in Storico né nei log (cercata nell'intero file); limite di tentativi (429 anche con la password giusta); «Esci da tutti» (3 dispositivi: gli altri decadono, questo no, password invariata, richiede la password); pagina di conferma: durata 5 minuti, non valida in un'altra sessione, azzerata da cambio password e da «Esci da tutti», limite proprio, 5 indirizzi ostili sostituiti da `/admin` |
| Riga di comando | `Integration/CreateAdminCommandTest` (9) | `--print-sql` non tocca il database (provato con host irraggiungibile), la password non passa dagli argomenti (un secondo argomento è rifiutato), solo SQL in uscita e domande sull'errore standard, l'hash verifica la password, SQL su tabella vuota crea l'account, su account esistente lo aggiorna **senza crearne un secondo** anche importandolo due volte, stesse regole della pagina (5 password deboli: nessun SQL stampato), conferma diversa, opzione sconosciuta e nome utente non valido rifiutati |

**Prove di sensibilità** (violazione introdotta di proposito, il test deve fallire; file ripristinati e verificati): password comuni non più rifiutate · nome utente non più rifiutato · conferma che non scade mai · qualsiasi indirizzo di ritorno accettato · password sbagliata che conferma lo stesso · nessun limite ai tentativi di conferma · controllo di «Esci da tutti» tolto · sessione corrente non riallineata dopo il cambio · conferma che sopravvive al cambio password · password scritta nello Storico · password debole accettata dal comando · `--print-sql` che apre il database · password attuale errata accettata → **13 su 13 rilevate**. (Due mutazioni non si erano applicate per un errore di quoting dello script e le ho rifatte a mano: rilevate anch'esse.)

**Altre verifiche:** migrazione `0008` applicata al database di sviluppo e di test e aggiunta a `CHECKSUMS`; scansione segreti del diff: solo nomi di campo e testi (nessun `.env*`, nessun valore).

## Prompt 16 — progetto della gestione contenuti (2026-10-07)

Fase di **soli documenti** (nessun codice, migrazione o test modificati; `git diff` contiene solo file `.md`). Ramo `fase-16-content-model`, PHP 8.2.34, MariaDB 10.11.

**Baseline prima delle modifiche:** `docker compose exec -u www-data web composer test` → **906 test, 10919 asserzioni, PASS** (7 min 57 s). Eseguita come `www-data`, come Apache, per non creare file di `root` in `storage/`.

**Un primo giro è stato inutilizzabile e non conta:** lo stesso comando, la prima volta, ha eseguito tutti i 906 test senza alcun errore, ma PHPUnit è uscito con codice 255 senza riepilogo perché non poteva scrivere `.phpunit.cache/test-results` (cartella rimasta di `root`). Non è un fallimento dei test; ho sistemato i permessi della cache (solo sviluppo, ignorata da Git) e rieseguito l'intera suite: è il risultato qui sopra.

**Dopo le modifiche:** nessun test rieseguito, perché non è cambiato nulla di ciò che i test leggono (solo documenti).

**Verifiche fatte sul design (non automatiche):**
- container di sviluppo: `gd=NO`, `exif=NO`, `zip=NO`, `fileinfo=sì`, `sodium=sì`; `upload_max_filesize=2M`, `post_max_size=8M`, `memory_limit=128M` → la libreria foto (prompt 19) e il backup con foto (prompt 27) non si possono sviluppare né provare finché non si aggiorna l'immagine Docker (consenso richiesto all'inizio del prompt 19);
- `.gitignore` oggi non copre `storage/cache`, `storage/media`, `public/media` (da aggiungere nei prompt 18 e 19);
- `ScopeTest` elenca le tabelle esatte e dovrà essere aggiornato a ogni fase;
- scansione segreti sul diff: solo parole ("password", `APP_SECRET`) nei testi, nessun valore.

## Prompt 15 — correzioni dell'esistente (2026-10-07)

Ramo `fase-15-existing-fixes`; PHP 8.2.34, MariaDB 10.11 (container `mariadb:10.11`), database di test `agriturismo_test`. MySQL 8 non provato (prompt 28).

**Baseline prima delle modifiche** (ramo `fase-14-state-sync`): `docker compose exec web composer test` → 791 test, 10055 asserzioni, PASS (6 min 34 s); `composer test -- --order-by=random`, seme `1791397690` → 791 test, 10054 asserzioni, PASS.

**Dopo le modifiche:**

| Comando | Esito |
|---|---|
| `docker compose exec web composer test` (unit, integration, http, concurrency) | **905 test, 10917 asserzioni, PASS** (7 min 10 s). Per suite: unit 397, integration 291, http 203, concurrency 14 |
| `docker compose exec web composer test -- --order-by=random`, seme `1791401578` | **905 test, 10917 asserzioni, PASS** (6 min 59 s). Eseguita prima dell'ultima modifica, di una riga, a un test (`sleep(1)` in `testAFreshFormWithTheSameDataIsAGenuinelyNewRequest`) |

Nuovi: 114 test. Non eseguiti (**NOT RUN**): MySQL 8.0/8.4, PHP-FPM e LiteSpeed reali (si prova solo la funzione di chiusura della risposta, con un finto `finish_request`), Apache con `AllowOverride` ridotto (i `.htaccess` di negazione sono verificati nel contenuto, non nel comportamento di un server che li ignora), hosting reale.

**Dopo il giro completo (segnalazione dell'utente, stesso giorno):** con il file di log del giorno di proprietà di `root` (creato da comandi eseguiti nel container come root) il login e il modulo di disponibilità davano "Fatal error ... Permission denied" in `Logger.php`. Causa: un errore di scrittura del log diventava un'eccezione. Corretto (il `Logger` ripiega su `error_log`), aggiunto `HardeningUnitTest::testALogFileThatCannotBeWrittenNeverBreaksThePage` (riprodotto prima della correzione), file riportati a `www-data`, login e pagina della richiesta provati su Apache. Eseguiti dopo la correzione: `tests/Unit/HardeningUnitTest.php` (25 test, PASS). **La suite completa (ora 906 test) non è stata rieseguita dopo questa modifica.**

**Un test fragile trovato e corretto:** il primo giro completo in ordine normale ha avuto 1 fallimento (`testAFreshFormWithTheSameDataIsAGenuinelyNewRequest`). Il token del modulo contiene l'ora in secondi: due caricamenti della pagina nello stesso secondo hanno lo stesso token e sono (correttamente) lo stesso modulo. Nessuna persona può farlo; il test ora aspetta un secondo. Limite documentato in `DECISIONS`.

**Test esistenti adattati** (non c'erano altre modifiche a test già presenti):
- rifiuto con POST diretto: `AdminActionsTest`, `AdminCsrfTest`, `AdminMailTest`, `EndToEndTest` ora inviano `conferma=1`, come fa la pagina di conferma; in `AdminCsrfTest::testActionUrlsCannotBeTriggeredWithGet` l'indirizzo `/rifiuta` non è più "solo POST" (risponde alla GET con la pagina di conferma, che non scrive);
- `BlocksCancellationTest` (2 test): lo Storico ora contiene `reason_present`, non il testo;
- `SecurityIntegrationTest::testTheKeyedHashStillCountsPerClient`: usa `attempt()` (registra poi conta);
- `AdminSessionTest::testSessionCookieIsSecureWhenTheSiteRunsOverHttps`: la richiesta porta l'`Host` del sito (un indirizzo diverso da `APP_URL` viene reindirizzato);
- `PublicRequestFlowTest::testReceivedPageShowsOnlyAWellFormedReference`: la pagina mostra solo il riferimento di una richiesta reale.

**Nuovi test per area:**

| Area | File | Cosa prova |
|---|---|---|
| Migrazioni | `Unit/MigratorTest`, `Integration/MigratorDatabaseTest` | `;`, `--` e apici dentro i testi riletti identici dal database; commenti; solo `NNNN_nome.sql`; lock (una sola applicazione con 3 processi insieme, lock rilasciato dopo un errore); `CHECKSUMS` e sua violazione deliberata |
| Vincoli | `Integration/DataConstraintsTest`, `DataConstraintsMigrationTest` | ogni `CHECK` rifiuta lo stato impossibile e accetta i validi; la `0007` si ferma **senza cambiare nulla** con dati incoerenti e passa dopo la correzione; flussi normali e strumenti privacy intatti |
| Coerenza | `Integration/ConsistencyCheckerTest` | una voce per tipo di problema; database sano e attività normale = nessun risultato; sola lettura; codici di uscita del comando |
| Storico / privacy | `Integration/AuditPrivacyTest` | dopo `erase` nessuna colonna di testo di nessuna tabella contiene il nome (scansione di `information_schema`); stesso test per i blocchi; pulizia delle voci vecchie, ripetibile; chiave di invio azzerata |
| Rifiuto | `Http/AdminActionsTest` (4 test) | POST diretto = nessuna modifica; anteprima uguale all'email realmente accodata; pagina non disponibile per richieste già decise o inesistenti; pulsanti separati |
| Doppio invio e limiti | `Http/ExistingFixesTest`, `Concurrency/ConcurrencyTest` (3 test) | stesso modulo inviato due volte = una richiesta e una email; 8 invii simultanei = una richiesta, stessa risposta; 20 tentativi in parallelo: mai oltre il limite; `X-Forwarded-For` falsi non aggirano né i moduli né il login |
| Host, ricevuta, caratteri | `Unit/CanonicalHostTest`, `Http/ExistingFixesTest` | 301 con percorso e query, target mai dall'header `Host`, nessun redirect per POST/senza `APP_URL`/con `X-Forwarded-Host`; riferimento mostrato solo se reale e recente; caratteri invisibili tolti |
| Piccole correzioni | `Unit/HardeningUnitTest` | `APP_ENV` (`prod`, `PRODUCTION`, ` production`, vuoto = produzione); log del database senza email né credenziali; cartella log non scrivibile → `error_log`; funzione di chiusura (FPM/LiteSpeed) e `ignore_user_abort`; IP del client sempre `REMOTE_ADDR` |
| Guardiani | `Unit/ArchitectureGuardTest`, `Unit/MigratorTest`, `Http/AdminAccessTest` | ogni `<?=` dei template è escapato o su un elenco rivisto (riconosce in modo strutturale "condizione ? testo fisso : testo fisso"); nessuna funzione che esegue comandi o codice in `app/` e `public/`; nessun indirizzo esterno in `templates/` e `public/`; `.htaccess` di negazione presenti; nessun Node; rotte admin in una matrice rivista |

**Prove di sensibilità** (violazione introdotta di proposito, il test deve fallire; file ripristinati e verificati): migrazione già rilasciata modificata, valore non escapato in un template, `shell_exec` in `app/`, script da un indirizzo esterno in un template, rotta admin nuova non rivista, rate limit che conta prima di registrare, chiave di invio disattivata, Storico che copia di nuovo il motivo, migrazioni senza lock, rifiuto senza passaggio di conferma, redirect all'host spento, `APP_ENV` non più riportato a produzione → **12 su 12 rilevate**.

**Altre verifiche:** le migrazioni `0001`–`0007` importate a mano, file per file, in un database vuoto (come farebbe phpMyAdmin): 12 tabelle, 7 versioni registrate, 3 vincoli presenti. Scansione segreti del diff: solo nomi di variabile, commenti e testi (nessun `.env*` nel diff).

## Preparazione al rilascio, senza deploy (vecchio prompt 14, oggi 31, 2026-10-07)

Obiettivo: preparare istruzioni e controlli per una futura pubblicazione autorizzata, senza modificare né contattare servizi esterni. Documento: `docs/RELEASE_GUIDE.md`. Nuovo strumento: `bin/check-production.php` (classe `App\Support\ProductionCheck`), di **sola lettura**.

### PASS

| Esecuzione | Esito |
|---|---|
| Suite completa (`composer test`) | **791 test, 10049 asserzioni, PASS** (7 min 27 s): 342 unit, 255 integrazione, 183 http, 11 concorrenza |
| `ProductionCheckTest` (13 test nuovi, integrazione) | installazione pronta = 0 errori e 0 avvisi; 14 situazioni bloccanti (ambiente, `APP_URL` http/locale/di prova/con barra/mancante/con parametri, trasporto `log`, SMTP mancante o con porta non valida, mittente o destinatario non validi, database `_test`); versione PHP ed estensioni; `vendor/`, `storage/logs` e file riservati in `public/`; database non raggiungibile (senza riportare il messaggio del server), migrazioni da applicare, admin assente o con hash non valido, nessun appartamento attivo; 8 avvisi non bloccanti; avvisi di contenuto (listino, descrizioni), file di sviluppo e PHPUnit in `vendor/`, permessi di `.env`; **nessuna password o segreto stampati**; il comando restituisce exit 1 e rifiuta il database dei test |
| Prove di sensibilità sul controllo | tutte e 7 **rilevate** (http accettato, password SMTP stampata, migrazioni da applicare ignorate, trasporto `log` ammesso, admin mancante solo avviso, database `_test` accettato, PHP vecchio accettato); file ripristinato e verificato |

### Simulazione di produzione in locale ✔ (eseguita in Docker, nulla di esterno contattato)

Copia pulita del progetto con **solo** i file indicati dalla guida (`public app templates content migrations bin storage vendor .htaccess`, `vendor/` generata con `--no-dev`), database usa-e-getta creato dai file SQL (5 migrazioni), admin creato con il comando, contenuti **fittizi**, `.env` con `APP_ENV=production`, `APP_URL=https://www.agriturismolavolta.com` e SMTP verso `127.0.0.1:1` (porta locale chiusa), servita con `php -S`:

| Verifica | Esito |
|---|---|
| `php bin/check-production.php --strict` | **27 controlli superati, 0 errori, 0 avvisi**, exit 0; con `APP_ENV=development` → 1 errore, exit 1 |
| Pagine (`/`, `/en`, `/appartamenti`, pagina appartamento, `/contatti`, `/robots.txt`, `/sitemap.xml`, `/richiedi-disponibilita`, `/admin/login`) | tutte 200 |
| `/.env`, `/app/…`, `/vendor/autoload.php`, `/migrations/*.sql`, `/bin/migrate.php`, `/composer.json` | 404 (`/storage/logs/` → 301 verso l'URL senza barra, poi non servito) |
| Intestazioni | HSTS (`max-age=15552000`), CSP, `X-Frame-Options`, `nosniff`, `Permissions-Policy` presenti; nessun `X-Powered-By`; nessun cookie sulle pagine pubbliche |
| Canonical, sitemap, robots | sul dominio canonico `https://www.agriturismolavolta.com/…` |
| Servizi dell'appartamento | mostrati (anche nei dati strutturati) |
| Login admin | cookie `lavolta_session; secure; HttpOnly; SameSite=Lax`; pannello 200 con la sessione, 303 senza |
| Richiesta pubblica con il server di posta irraggiungibile | accettata (303 verso "ricevuta"); consegna fallita registrata come `connection` con un nuovo tentativo programmato, **senza** nome, email, password né IP nei log |

Ambiente, database e file temporanei sono stati eliminati al termine.

### NOT RUN (con motivo)

Tutto ciò che la guida descrive ma richiede servizi reali: acquisto/attivazione di hosting e certificati, caricamento su un hosting, DNS (record web, `MX`, `SPF`, `DKIM`, `DMARC`), connessione al server SMTP reale e invio di email reali, importazione di dati reali, reindirizzamenti `.htaccess` non-www → www e http → https e pagina di manutenzione (dipendono dall'hosting: **non provati**), prove manuali di accessibilità, PHP 8.1, MySQL. Elenco completo in `docs/RELEASE_GUIDE.md` §14.

## Review finale (prompt 13, 2026-10-06)

Rilettura integrale della SPEC e confronto con il codice (`docs/FINAL_REVIEW.md`). Rilevate 6 lacune non coperte dai 27 criteri; 5 corrette (servizi degli appartamenti con migrazione `0005`, WhatsApp con le date nel flusso, link a Google Maps, dati strutturati `Apartment`, rimozione di `legacy/`), 1 scelta documentata (recapiti nel piè di pagina).

### PASS

| Esecuzione | Esito |
|---|---|
| Suite completa dopo le correzioni (`composer test`) | **778 test, 9914 asserzioni, PASS** (6 min 46 s): 342 unit, 242 integrazione, 183 http, 11 concorrenza |
| Migrazione `0005` | applicata al database di sviluppo e a quello di test da `bin/migrate.php` / `tests/prepare-db.php` |
| Lint PHP su `app`, `templates`, `content`, `tests`, `migrations` | nessun errore |

Un primo giro della suite completa ha dato **1 fallimento su 778**: `PublicSeoTest::testBreadcrumbStructuredData…` si aspettava un solo blocco di dati strutturati nella pagina dell'appartamento, che ora ne ha due (breadcrumb e `Apartment`). Conseguenza attesa della correzione G4: il test è stato aggiornato (ora verifica anche che i blocchi siano esattamente quei due) e la suite rieseguita per intero (risultato sopra).

### Test nuovi (15)

| Suite | Test | Cosa verificano |
|---|---|---|
| `unit` — `AmenitiesAndMapsTest` | 5 | righe di servizi ripulite, normalizzazione, limiti (30 voci, 100 caratteri, conteggio per caratteri); nessun link Maps senza indirizzo; link Maps su una riga con codifica corretta |
| `integration` — `AmenitiesTest` | 5 | servizi salvati per lingua e normalizzati; audit del cambiamento e nessuna scrittura se uguale; svuotamento; valori non validi rifiutati senza modificare nulla (nemmeno il nome); nessun servizio inserito dalle migrazioni |
| `http` — `PublicAdditionsTest` | 5 | l'admin modifica i servizi e la pagina pubblica li elenca in ciascuna lingua con escaping; nessuna sezione senza servizi; errore nel form admin con i dati conservati; `Apartment` in JSON-LD con soli campi inseriti (nessun prezzo, nessuna valutazione, `</script>` innocuo); link Maps e WhatsApp con appartamento, date e ospiti presenti solo se configurati (server dedicato), anche in inglese |

### Prove di sensibilità (file ripristinati e verificati identici)

Tutte e 7 **rilevate**: A1 servizi senza escaping; A2 prezzo nei dati strutturati; A3 link Maps senza indirizzo; A4 servizi mai validati; A5 servizi non salvati; A6 la query pubblica scarta i servizi; A7 WhatsApp del flusso senza ospiti.

### Bug risolti

Nessun bug critico. Le sei lacune rispetto alla SPEC sono in `docs/FINAL_REVIEW.md`.

### NOT RUN

Invariato rispetto alle sezioni precedenti: prove manuali (tastiera, screen reader, mobile, desktop, zoom), hosting e HTTPS reali, consegna email reale, Lighthouse/axe/penetration test, `bin/optimize-images.php` e foto reali, MySQL e PHP 8.1.

## Documentazione e verifica dei comandi (prompt 12, 2026-10-06)

Obiettivo: rendere il sito installabile e manutenibile da un'altra persona. Nessuna modifica al codice dell'applicazione. Documenti: `README.md`, `docs/ARCHITECTURE.md`, `docs/INSTALL_SHARED_HOSTING.md`, `docs/OPERATIONS.md`, `docs/CHANGES.md`, `docs/DELIVERY_CHECKLIST.md`; il testo del vecchio README è in `docs/PROMPT_PACK.md`.

### PASS (comandi eseguiti realmente prima di documentarli, in Docker: PHP 8.2, Apache 2.4, MariaDB 10.11)

| Verifica | Esito / evidenza |
|---|---|
| Import dei 4 file `migrations/*.sql` in ordine in un database vuoto (come farebbe phpMyAdmin) | 12 tabelle create, 6 appartamenti, nessun prezzo; `bin/migrate.php --status` → tutte `[x]`, poi "Nothing to migrate" |
| Creazione admin da CLI (`bin/create-admin.php`) | "Amministratore creato"; una password di 5 caratteri è rifiutata (exit 1) |
| Admin creato **con SQL** da un hash generato in locale | login HTTP reale: password sbagliata → 422, giusta → 303 verso `/admin`, pannello → 200 |
| Backup (`mysqldump --single-transaction --routines --default-character-set=utf8mb4`) e ripristino in un database nuovo | dati con accenti ed euro (`Zoë Müller`, `àèìòù €`) intatti; checksum **identici** per `admin`, `apartments`, `booking_requests`, `bookings`, `audit_log`, `email_outbox`, `schema_migrations`; il dump contiene l'hash della password (avvertenza nella guida) |
| Installazione di produzione: `composer install --no-dev --optimize-autoloader` in una cartella pulita | solo `phpmailer/phpmailer` (684 KB), PHPMailer si carica, PHPUnit assente |
| Variabili d'ambiente | le chiavi lette dal codice, quelle di `.env.example` e quelle del README coincidono |
| Link e file citati nei documenti nuovi | 88 riferimenti controllati con uno script: 0 problemi |
| Limite del corpo e intestazioni su Apache (Fase 7), URL non raggiungibili (`.env`, `storage`, `vendor`, `app`, `migrations`, `bin`) | già verificati: 413 / 404 |

I database di verifica sono stati cancellati e nessun file temporaneo è rimasto nel repository.

### NOT RUN (con motivo)

| Cosa | Motivo |
|---|---|
| Installazione su un hosting condiviso reale seguendo la guida | nessun hosting scelto |
| PHP 8.1 e MySQL (invece di PHP 8.2 e MariaDB) | non disponibili nell'ambiente |
| Redirect http → https, cron, PHP-FPM, permessi e limiti del provider | dipendono dall'hosting |
| Consegna email reale, SPF/DKIM | mancano credenziali e accesso al DNS (non toccato) |
| Import phpMyAdmin tramite l'interfaccia grafica | provato con lo stesso client SQL da riga di comando, non con phpMyAdmin |

## Fase 8 — test completo e regressioni (2026-10-06)

Obiettivo: portare il progetto a uno stato verificato, senza nuove funzioni. Matrice dei criteri: `docs/ACCEPTANCE_MATRIX.md`. Prove manuali: `docs/MANUAL_CHECKLIST.md`.

### PASS (eseguito realmente)

| Esecuzione | Comando | Esito |
|---|---|---|
| Suite completa, ordine predefinito | `composer test` | **763 test, 9809 asserzioni, PASS** (6 min 51 s) |
| Suite completa, **ordine casuale** (seed 20261006) | `composer test -- --order-by=random --random-order-seed=20261006` | **763 test, 9810 asserzioni, PASS** (7 min 05 s): nessuna dipendenza tra test |
| Concorrenza, ripetuta 3 volte in più | `phpunit --testsuite concurrency` | 11 test PASS ogni volta (1691, 1682, 1690 asserzioni: il numero varia perché alcuni scenari contano i round riusciti) |
| Lint PHP | `php -l` su `app`, `bin`, `public`, `templates`, `content`, `tests` | nessun errore |

Ripartizione: 337 unit, 237 integrazione, 178 http, 11 concorrenza. Nessun test instabile emerso in due esecuzioni complete con ordini diversi e quattro esecuzioni della sola suite di concorrenza. (Le righe "E-mail could not be queued" e "Deferred job failed" nell'output sono messaggi attesi di test che provocano apposta un guasto: non sono fallimenti.)

Copertura minima del prompt 11, tutta con evidenza: date non valide (`StayDatesTest`, `PublicRequestFlowTest`); checkout ≤ check-in; notti; soggiorni consecutivi; overlap parziale e completo (`AvailabilityTest`, `EndToEndTest`); blocchi (`BlocksCancellationTest`); concorrenza (`ConcurrencyTest`); pricing, adulti, bambini, animali (`PriceCalculatorTest`, `PricingIntegrationTest`); autorizzazione admin (`AdminAccessTest`, `AdminCsrfTest`, `AdminSessionTest`); richieste pubbliche e form (`PublicRequestFlowTest`, `PublicAntispamTest`); fallimento email (`MailResilienceTest`, `SmtpTransportTest`); cancellazione; CSV (`AdminExportTest`); pagine principali in IT ed EN (`PublicPagesTest`).

### Test nuovi (12)

| Suite | Test | Cosa verificano |
|---|---|---|
| `http` — `EndToEndTest` | 3 | **percorso completo**: il visitatore vede l'appartamento e il prezzo, invia la richiesta (pending, notifica al gestore in coda); una richiesta in attesa non toglie le date a nessuno; l'admin la conferma (prenotazione, prezzo, email al cliente in coda); le date spariscono dall'offerta pubblica, anche per sovrapposizioni parziali, mentre il giorno di partenza resta libero; la prenotazione compare in elenco, calendario, due CSV e storico; la cancellazione libera le date, non invia email da sola e offre una bozza modificabile; le stesse date si possono richiedere di nuovo. **Due visitatori** chiedono le stesse date: entrambe le richieste sono accettate come in attesa, solo una si conferma, la seconda resta aperta con il motivo e si può rifiutare. **Un visitatore** con token pubblico valido non può confermare, rifiutare, cancellare né modificare blocchi o listino (401, database invariato) |
| `unit` — `ScopeTest` | 9 | nessun fornitore di pagamento né campo carta/IBAN/CVV in tutto il sito; dipendenze solo PHPMailer e PHPUnit; i moduli pubblici chiedono solo i dati ammessi e nessuna password; l'elenco esatto delle tabelle (nessuna tabella clienti/utenti); le sole rotte di accesso sono quelle dell'admin; solo i controller admin chiamano conferma/rifiuto/cancellazione/blocchi; il flusso pubblico crea solo richieste `pending`; nessun testo del flusso parla di "prenotazione confermata" |

### Prove di sensibilità (file ripristinati e verificati identici)

Tutte e 7 **rilevate**: C1 parola "PayPal" in un template; C2 campo `card_number` in un modulo pubblico; C3 tabella `customers`; C4 rotta `/registrati`; C5 un controller pubblico che chiama `confirmRequest`; C6 titolo "Prenotazione confermata" nella pagina di ricezione; C7 stato `confirmed` nel flusso pubblico.

### Bug risolti

- **Nessun bug nuovo nel codice di produzione**: né le due esecuzioni complete né i percorsi completi hanno rivelato doppie prenotazioni, prezzi errati, richieste perse, accessi non autorizzati o esposizione di dati.
- Errori dei test appena scritti, corretti prima del commit: un'asserzione sul testo dello storico ("Cancellazione" invece di "Prenotazione confirmed → cancelled"); due asserzioni troppo deboli individuate in revisione e rese vincolanti (una condizione sempre vera sul secondo invio, un controllo di testo che non poteva fallire).
- Dalle fasi precedenti restano corretti: riferimento `LV-…` nella pagina "ricevuta" (Fase 5), timeout di Composer (Fase 5), server di test che non serviva i file statici (Fase 6).

### FAIL

Nessuno.

### NOT RUN (con motivo)

| Cosa | Motivo |
|---|---|
| Prove manuali di **tastiera, screen reader, mobile, desktop, zoom, IT/EN nel browser** (SPEC §36) | richiedono browser, dispositivi e persone: l'agente non li ha. Lista di controllo pronta in `docs/MANUAL_CHECKLIST.md`, da eseguire a cura del titolare |
| Consegna email reale (TLS, autenticazione, SPF/DKIM, spam) | mancano le credenziali SMTP |
| HTTPS reale, cookie `Secure` e HSTS in produzione; PHP-FPM; permessi dell'hosting; installazione su hosting condiviso | nessun hosting scelto |
| Lighthouse, axe, validatori HTML/Schema.org, ZAP/Burp (penetration test) | strumenti non disponibili nell'ambiente |
| `bin/optimize-images.php` e foto reali | manca GD/WebP nel container; nessuna foto con provenienza verificata |
| MySQL (invece di MariaDB), versioni diverse di PHP | solo MariaDB 10.11 e PHP 8.2 disponibili |

### Rischi residui

1. **Accessibilità e uso reale non verificati da una persona**: i controlli automatici coprono struttura, nomi, contrasto e bersagli ma non l'ordine di lettura né l'usabilità; il criterio 18 e il 19 restano PARTIAL.
2. **Contenuti e dati mancanti** (listino, testi, foto, recapiti, WhatsApp, descrizioni degli appartamenti, testi legali): il sito li omette o mostra segnaposto; senza di essi non è pubblicabile.
3. **Consegna email non provata** con un provider reale; la richiesta resta comunque salvata e in coda.
4. **README**: riscritto con il prompt 12 (criterio 26 PASS con la riserva che nessuno ha ancora installato il sito seguendo la guida).
5. Rischi accettati di sicurezza (`docs/SECURITY_REVIEW.md`): blocco del login per IP, token del modulo non monouso, rate limit per IP.
6. Test eseguiti su un solo database (MariaDB) e un solo ambiente PHP; la concorrenza è provata con processi reali ma su una sola macchina.

## Fase 7 — sicurezza e privacy tecnica (2026-10-06)

**Esito: 751 test, 9535 asserzioni, tutti PASS** (`composer test`, circa 7 minuti 20 s; 730 test precedenti + 21 nuovi: 328 unit, 237 integrazione, 175 http, 11 concorrenza). Lint PHP senza errori. Revisione completa e finding in `docs/SECURITY_REVIEW.md`.

| Suite | Test nuovi | Cosa verificano |
|---|---|---|
| `integration` — `PersonalDataTest` | 10 | esportazione per email (senza distinzione di maiuscole, senza dati di altre persone, comprese prenotazioni manuali e testi di email); simulazione che non cambia nulla; anonimizzazione che conserva appartamento, date e occupazione (una nuova richiesta sulle stesse date è ancora in conflitto), non tocca altre persone, svuota anche motivi di cancellazione e testi di email, lascia un audit senza nome né email, seconda esecuzione a zero; richieste in attesa e soggiorni in corso saltati (e inclusi con l'opzione); conservazione con il giorno limite escluso, richieste in attesa mai toccate, periodi non validi rifiutati; strumento da riga di comando sicuro di default (simulazione, `purge` senza periodo non fa nulla, email non valida e comando ignoto = errore) |
| `integration` — `SecurityIntegrationTest` | 4 | hash del rate limit = HMAC e diverso da SHA-256 semplice, conteggio per client intatto; a capo in nome, cognome e note mai in intestazioni email; indirizzi con a capo, virgole o `<>` rifiutati |
| `http` — `SecurityTest` | 7 | intestazioni di sicurezza su 11 tipi di risposta (anche 403/404/405/redirect/robots/sitemap), nessun `X-Powered-By`, CSP senza `unsafe-*`; HSTS assente su HTTP e con `APP_URL` http o `HSTS_MAX_AGE=0`, presente solo con https, senza `includeSubDomains`/`preload`; errori 500 con `APP_ENV=production` e `APP_DEBUG=true` e database inesistente: pagina generica IT/EN, nessun SQLSTATE, percorso, nome del database o password; 20 stringhe ostili su ogni parametro pubblico (SQL, XSS, a capo, null byte, percorsi, lunghissime, unicode): nessun 500, nessun cookie, nessuna intestazione iniettata, database invariato; stesse stringhe nei campi del modulo: salvate come testo, mai eseguite, anche nell'admin; corpi sopra 1 MB rifiutati con 413 su pubblico e admin; **nessun dato personale, segreto o IP nei log** dopo un'intera sequenza (richiesta, conferma, token falso, honeypot, rate limit, login fallito, CSRF rifiutato) con valori-marcatore, e il test verifica che i log non siano vuoti |

### Verifiche manuali su Apache (container)

`X-Powered-By` assente; `Permissions-Policy`, `Cross-Origin-Opener-Policy`, `X-Permitted-Cross-Domain-Policies` presenti; invio a blocchi di 2 MB → 413, con `Content-Length` di 2 MB → 413, richiesta piccola → risposta normale (il limite di Apache non è provabile con PHPUnit); `composer audit`: nessun avviso; `storage/`, `vendor/`, `composer.json`, `docs/`, `.git/`, `tests/`, `bin/`, `docker-compose.yml` → 404.

### Prove di sensibilità (file ripristinati e verificati identici)

Tutte e 8 **rilevate**: M1 HSTS inviato anche su HTTP; M2 hash IP di nuovo senza chiave; M3 `Permissions-Policy` tolta; M4 IP scritto nel log; M5 telefono non cancellato dall'anonimizzazione; M6 richieste in attesa non protette; M7 `X-Powered-By` non rimosso; M8 limite di conservazione spostato di un giorno.

### Difetti trovati e corretti durante la fase

F1-F4 di `docs/SECURITY_REVIEW.md` (hash IP invertibile, nessuna esportazione/cancellazione dei dati, intestazioni mancanti, limite del corpo aggirabile con invio a blocchi). Errori nei test scritti e corretti (non nel codice): chiavi numeriche dell'elenco usate come messaggio, uno scenario del test dei log che dopo la conferma non trovava più l'appartamento libero, aspettativa errata sulla lingua dei 500, asserzione troppo severa sul testo di un nome mostrato su una riga.

### Limiti noti (NOT RUN)

- Nessun penetration test indipendente né scanner automatico (ZAP, Burp, nikto): non disponibili qui.
- HTTPS reale, cookie `Secure` e HSTS in produzione, PHP-FPM, configurazione e permessi dell'hosting, consegna reale delle email: non verificabili senza hosting e credenziali.
- L'anonimizzazione non tocca i backup del database; la durata di conservazione non è decisa (`DATA_RETENTION_MONTHS` vuoto).
- Rischi accettati: blocco del login solo per IP, token del modulo non monouso, rate limit per IP (vedi `docs/SECURITY_REVIEW.md`).

## Fase 6 — SEO, accessibilità, prestazioni e immagini (2026-10-06)

**Esito: 730 test, 8038 asserzioni, tutti PASS** (`composer test`, circa 5 minuti 40 s; 684 test precedenti + 46 nuovi: 328 unit, 223 integrazione, 168 http, 11 concorrenza). Lint PHP senza errori.

| Suite | Test nuovi | Cosa verificano |
|---|---|---|
| `unit` — `ContrastTest` | 25 | rapporto di contrasto WCAG di ogni coppia di colori usata (testo 4,5:1; contorni dei campi e focus 3:1), calcolato dalle variabili `:root` del CSS reale; la funzione è provata su valori noti (nero/bianco 21:1, #777 su bianco 4,48:1); il CSS pubblico non può usare colori di testo letterali |
| `unit` — `ImageSetTest` | 4 | `<picture>` con sorgente WebP e JPEG di riserva, `srcset` ordinato, `width`/`height`, `alt` con escaping, `loading="lazy"`, hero con `fetchpriority="high"` senza lazy, nessun URL esterno |
| `http` — `PublicSeoTest` | 17 | `robots.txt` (blocca admin e passi del flusso, indica la sitemap); sitemap XML ben formata, 26 URL senza doppioni con `it`/`en`/`x-default`, senza flusso/admin/appartamenti inattivi; Open Graph e Twitter card nella lingua giusta (senza `og:image`); favicon e CSS serviti con URL versionato; breadcrumb visibile e dati strutturati coincidenti, assenti su home e flusso; `LodgingBusiness` solo con recapiti configurati e solo i campi presenti, a prova di `</script>`; un solo `h1` e nessun salto di livello di intestazione su 24 pagine; landmark unici, `nav` etichettati, skip link; ogni controllo ha la sua `label` e ogni `aria-describedby` punta a un elemento esistente; nessun `id` duplicato; ogni link ha un nome e i link esterni hanno `noopener`; bersagli da 44 px, `:focus-visible`, `prefers-reduced-motion`, nessun `@import`; HTML < 20 KB e CSS < 30 KB |

Verifiche aggiuntive: `PublicPagesTest` ora consente solo blocchi `application/ld+json` come `<script>`. Con Apache (container) verificati a mano: CSS con `Cache-Control: public, max-age=31536000, immutable` e `Content-Encoding: gzip`; HTML e sitemap compressi.

### Contrasti misurati (palette invariata, nessuna correzione necessaria)

Testo su sfondo 13,53:1 · testo attenuato su sfondo 6,38:1 · testo attenuato sui segnaposto 5,48:1 · link su riquadri avviso 7,64:1 · testo bianco sul verde dei pulsanti 6,01:1 · errore su sfondo errore 7,86:1 · contorno del focus 4,08:1.

### Prove di sensibilità (file ripristinati e verificati identici)

Tutte e 7 **rilevate**: S1 testo attenuato reso troppo chiaro (6 test falliti); S2 la sitemap elenca un passo del flusso; S3 JSON-LD senza codifica anti-iniezione; S4 titolo delle schede appartamento che salta un livello di intestazione; S5 `label` di un campo rimossa; S6 `robots.txt` che blocca tutto; S7 bersagli del menu ridotti.

### Difetti trovati e corretti durante la fase

- Il server PHP dei test non serviva i file statici (404 su CSS e favicon): aggiunto `tests/Support/router.php`, che si comporta come `public/.htaccess`.
- Le schede degli appartamenti usavano sempre `h3`: sulla pagina Appartamenti saltavano un livello dopo l'`h1` (ora `h2` lì). Trovato dal nuovo test.
- Un test senza asserzioni (segnalato "risky" da PHPUnit) è stato reso vincolante.

### Limiti noti (NOT RUN)

- **Nessuna prova manuale**: tastiera, screen reader (NVDA/VoiceOver), zoom al 200%, dispositivi mobili reali, browser diversi. I controlli automatici non sostituiscono la verifica WCAG: coprono struttura, nomi accessibili, contrasto e bersagli, non l'ordine di lettura né l'usabilità.
- Nessuno strumento esterno (Lighthouse, axe, validatori HTML/Schema.org) è stato eseguito: non disponibili qui.
- `bin/optimize-images.php` non eseguito (nel container manca GD con WebP): è solo controllato con `php -l`. Nessuna fotografia reale: hero e immagini sono segnaposto, quindi LCP, peso delle immagini e `srcset` reali non misurati. AVIF non generato.
- Nessun test di prestazioni di rete (TTFB, HTTP/2): dipende dall'hosting.

## Fase 5 — frontend pubblico e flusso di richiesta (2026-10-06)

**Esito: 684 test, 6912 asserzioni, tutti PASS** (`docker compose exec web composer test`, circa 5 minuti; 613 test precedenti + 71 nuovi). Lint PHP su `app`, `bin`, `public`, `templates`, `content`, `tests`: nessun errore.

| Suite | Test nuovi | Cosa verificano |
|---|---|---|
| `unit` — `PublicSiteUnitTest` | 21 | tabella URL (IT senza prefisso, EN sotto `/en`, nessun percorso doppio o sotto `/admin`), lingua dal percorso, chiavi IT = EN e segnaposto uguali, ogni chiave usata nei template esiste, ogni rotta richiamata esiste, token firmato (valido, manomesso, altro scopo, scaduto, troppo veloce, segreto sbagliato), formati, recapiti vuoti/non validi |
| `http` — `PublicPagesTest` | 19 | tutte le pagine IT/EN rispondono 200 con `lang` giusto, nessuna chiave di testo "grezza" visibile, pagina di ogni appartamento, titoli unici per lingua, canonical e hreflang, cambio lingua verso la pagina equivalente, **nessun cookie e nessun link ad `/admin`**, nessuno script e nessuna risorsa esterna, segnaposto foto, 404 nella lingua giusta (anche slug malevoli), appartamento inattivo non pubblico, redirect senza slash finale, 405 sui POST, campi vuoti omessi, escaping di testo admin con payload XSS, recapiti e WhatsApp assenti se non configurati / presenti con link sicuri se configurati (server dedicato), pagine del flusso `noindex` e `no-store`, **nessuna scrittura sul DB con i GET** |
| `http` — `PublicRequestFlowTest` | 22 | flusso completo IT ed EN fino a "Richiesta ricevuta" (richiesta `pending`, prezzo del server, nessuna prenotazione, email al gestore in coda, nessun cookie); importi/stato/appartamento/lingua inviati dal browser ignorati; listino mancante = "prezzo da confermare"; l'admin vede la richiesta; date occupate, blocchi e sovrapposizioni parziali non offerti, soggiorni consecutivi sì; capienza, animali, bambini e soggiorno minimo spiegati e non scegliebili (anche via URL); date occupate tra riepilogo e invio rifiutate senza salvare; validazione dei passi 1 e 3 (messaggi, dati conservati, errori collegati ai campi, EN in inglese); consenso privacy obbligatorio (6 varianti); testo del cliente salvato così com'è e mostrato con escaping; "Modifica i miei dati"; slug malevoli; pagina "ricevuta" mostra solo riferimenti validi |
| `http` — `PublicAntispamTest` | 9 | token assente/vuoto/manomesso/con segreto sbagliato/array/solo nella query: 403 e nessuna scrittura né cookie; token valido accettato; token scaduto → richiesta di reinvio; invio troppo veloce rifiutato (e dopo l'attesa accettato); `Origin`/`Referer` estranei o `null` rifiutati su tutti i passi; honeypot (finto successo, nulla salvato, nessuna email); rate limit (7º invio = 429, salvati solo hash a 64 caratteri, nessun IP); il limite non tocca navigazione e login admin |

### Prove di sensibilità (eseguite a mano, file ripristinato e verificato identico)

Ognuna è stata applicata a `RequestFlowController` e **rilevata** da almeno un test: M1 controllo del token disattivato; M2 honeypot ignorato; M3 rate limit mai contato; M4 controllo `Origin` ignorato; M5 controllo "troppo veloce" ignorato; M6 consenso privacy forzato a vero (2 test falliti); M7 controllo di disponibilità disattivato.

### Difetti trovati e corretti durante la fase

- La pagina "ricevuta" non mostrava mai il riferimento: il formato reale è `LV-XXXXXXXX` (con trattino) e il controllo accettava solo lettere e cifre. Corretto (e il test usa il formato reale).
- La suite completa superava il timeout predefinito di Composer (300 s) a circa il 92%: `composer.json` ora imposta `process-timeout` a 1200.
- Errori nei test scritti e corretti (non nel codice): ipotesi che gli altri appartamenti fossero esauriti (hanno capienza non configurata = nessun limite), un soggiorno di 94 notti usato per provare la data passata (oltre il tetto tecnico di 60), titoli identici tra le due lingue per la sola home (l'unicità vale per lingua), asserzioni non vincolanti individuate in revisione e sostituite.

### Limiti noti (NOT RUN)

- **Nessun test manuale nel browser**, né da tastiera/screen reader, né su dispositivi mobili: previsti nella Fase 6/8. Contrasto dei colori non misurato.
- Nessuna foto reale: i segnaposto sono provvisori. Nessuna verifica di prestazioni (Lighthouse).
- Il token del modulo non è monouso: un replay dello stesso modulo può creare più richieste, limitate da rate limit (6/ora per IP). Scelta documentata in `docs/DECISIONS.md`.
- Il rate limit è per IP: utenti dietro lo stesso NAT condividono il limite; dietro un proxy inverso va verificato che `REMOTE_ADDR` sia l'IP del cliente (da controllare con l'hosting scelto).
- Con PHP-FPM l'invio delle email dopo la risposta non è provato (come in Fase 4); la consegna reale richiede credenziali SMTP.

## Fase 4 — email, robustezza SMTP e WhatsApp (2026-10-06)

Comando: `docker compose exec web composer test`. Il vero `SmtpTransport` (PHPMailer) è provato contro un **server SMTP finto** (`tests/Support/fake-smtp-server.php`) che parla il protocollo e può guastarsi in 10 modi (più uno scenario lento). **Nessuna credenziale SMTP reale è stata usata né esiste ancora: la consegna reale NON è stata verificata** (vedi limiti).

| Suite | Test | Asserzioni | Risultato |
|---|---|---|---|
| `unit` (+ `WhatsAppTest`, `MailUnitTest`) | 278 | 520 | PASS |
| `integration` (+ `SmtpTransportTest`, `OutboxFlowTest`, `MailResilienceTest`) | 223 | circa 1900 | PASS |
| `http` (+ `AdminMailTest`) | 101 | circa 1500 | PASS |
| `concurrency` (+ `MailConcurrencyTest`) | 11 | circa 1700 | PASS |
| **Totale** | **613** | **5285 e 5291 nelle due esecuzioni** | **PASS in 2 esecuzioni consecutive, circa 4,5 minuti ciascuna** |

### La garanzia centrale: lo stato non si perde mai
- **Commit prima dell'invio.** Il trasporto di prova apre, nel momento esatto dell'invio, una **seconda connessione** al database: vede già la richiesta salvata, la conferma con prenotazione e voce di audit, il rifiuto, e nessuna transazione aperta. Valido per nuova richiesta, conferma e rifiuto.
- **13 tipi di guasto** (connessione rifiutata, timeout, 4xx, destinatario 5xx, autenticazione, non configurato, `RuntimeException`, `LogicException`, `TypeError`, `DivisionByZeroError`, `ErrorException` da warning di rete, `Error` da memoria esaurita, `PDOException`): per ognuno richiesta salvata, conferma intatta (richiesta, prenotazione, audit, nessuna sovrapposizione, nessuna transazione aperta), rifiuto intatto, nessuna eccezione al chiamante, riga della coda `failed` con codice, tentativi e testo **ripulito** (nessuna password, nessun indirizzo, nessun nome nei log).
- **Server SMTP vero in 9 scenari** (destinatario 550, 450, autenticazione 535, rifiuto dopo DATA 554, rinvio dopo DATA 451, caduta a metà messaggio, caduta prima dell'esito, server che non risponde, 421 al saluto), in più porta chiusa e SMTP non configurato: l'intero flusso (richiesta → conferma) lascia lo stato intatto, classifica l'errore, pianifica o no il retry; poi, "riparato" il server, **un tentativo manuale consegna ogni messaggio una sola volta** ai destinatari giusti.
- **Timeout:** un server che non risponde costa circa il timeout configurato (verificato: tra 0,8 e 4 s con timeout di 1 s; richiesta HTTP di rifiuto con timeout 2 s < 8 s).
- **Anche registrare l'esito può fallire:** con un trigger che impedisce di aggiornare la riga a `sent`/`failed`, nessuna eccezione, stato intatto, riga "in invio" che torna disponibile alla scadenza della presa e viene poi consegnata.
- **Hook dopo il commit rotto** (`Error` dentro l'hook): contenuto e registrato; i messaggi restano in coda.
- **Outbox rotta o assente** (trigger che fa fallire l'INSERT; tabella rinominata come se la migrazione 0004 mancasse): richiesta, conferma e rifiuto vengono comunque salvati, l'errore è registrato (anche senza logger). *Trovato da una prova di sensibilità e corretto: prima l'INSERT nella transazione avrebbe annullato anche la prenotazione.*
- **Atomicità:** se la transazione fallisce a metà (audit), non restano né richiesta/prenotazione né riga in coda; se un'operazione è rifiutata non si accoda nulla; cancellando una richiesta spariscono le sue righe in coda.

### Coda, retry e concorrenza
- Backoff 5, 30, 120 minuti, quarto tentativo ultimo; nessun ritentativo anticipato; errore permanente mai ritentato da solo ma ritentabile a mano; riga inviata mai rinviata; presa fresca rispettata, presa scaduta (10 min) ripresa; ordine per id; budget di tempo; id sconosciuto innocuo.
- **Concorrenza reale** (8 processi PHP, 5 round): lo stesso messaggio tentato da 8 processi parte **una sola volta** (1 `sent`, 7 `busy`, 1 file); 8 processi che svuotano insieme la coda di 6 messaggi ne inviano esattamente 6, un tentativo ciascuno; un messaggio già consegnato non riparte.

### Contenuto dei messaggi
Notifica al gestore (riferimento, appartamento, date, notti, ospiti, cliente, email, telefono, lingua, prezzo calcolato o "da confermare", note, link alla richiesta, `Reply-To` sul cliente, oggetto con il solo riferimento); conferma e rifiuto in italiano e inglese (orari solo se configurati, totale solo se noto, nessun motivo inventato, nessun riferimento a pagamenti); nessun "richiesta ricevuta" al cliente; indirizzo del gestore mancante → errore di configurazione, non crash; cliente senza email → `skipped`; righe inviate senza dati personali né testo; header injection (a capo in nome, oggetto, destinatario) neutralizzata sia a livello di messaggio sia sul canale SMTP.

### Protocollo SMTP reale
Invio riuscito con busta, intestazioni (oggetto UTF-8, From, To, Reply-To, Content-Type), corpo con accenti e riga composta da un solo punto, sequenza `EHLO, AUTH, MAIL, RCPT, DATA, QUIT`, nessuna AUTH senza credenziali, la password mai nel registro del server, nessun banner `X-Mailer`; **TLS non declassato in chiaro** (con `tls` e server senza STARTTLS nessun messaggio parte); classificazione corretta di ogni guasto con messaggio privo di indirizzi e credenziali.

### Admin (HTTP reale, con SMTP finto)
Conferma con invio riuscito ("Email al cliente inviata") e con server giù (decisione salvata, messaggio onesto, riga `failed`, contatore in dashboard, pagina Email con prossimo tentativo, nulla di sensibile in pagina/DB/log); riprova a mano fino alla consegna e nessun doppio invio; rifiuto in inglese e con timeout; email in coda recapitate insieme alla decisione successiva; pagina Email con filtri validati (400 su valori non validi); **cancellazione che non invia né accoda nulla**; bozza modificabile (IT/EN), `mailto:`, rifiuto del segnaposto non modificato, validazione, invio del **testo modificato** e cancellazione del testo dopo l'invio, testo conservato se l'invio fallisce, solo per prenotazioni cancellate, senza indirizzo non si può inviare, testo del cliente escapato; script `bin/send-queued-mail.php`; pagine protette come le altre (anonimo 303/401, senza token 403, GET su azione 405).

### WhatsApp
31 casi di normalizzazione (più prefissi predefiniti diversi) (formati internazionali, `00`, nazionali, prefisso digitato senza `+`, fissi italiani, UK/US, prefissi predefiniti diversi; rifiutati testo, estensioni, doppio `+`, troppo corti/lunghi, iniezione HTML/query/`javascript:`, cifre non ASCII), URL `wa.me` valido riletto dopo la decodifica, **nulla nel testo può uscire dall'URL**, messaggio dell'agriturismo identico all'esempio SPEC (IT ed EN, combinazioni parziali), messaggi verso i clienti con plurali e animali, link nelle pagine di richiesta e prenotazione (anche manuale), nessun link per numeri inutilizzabili.

### Prove di sensibilità (eseguite a mano su una copia pulita dei file, ripristino automatico)

| Indebolimento introdotto | Test falliti |
|---|---|
| email inviata **dentro** la transazione (prima del commit) | 18 su 38 |
| errori inattesi del trasporto non contenuti | 8 su 38 |
| errori dell'hook dopo il commit propagati al chiamante | 1 su 38 |
| presa atomica rimossa (chiunque può inviare) | 5 su 30 |
| testi di errore non ripuliti | 4 su 62 |
| a capo ammessi negli header | 7 su 73 |
| WhatsApp accetta qualunque carattere | 3 su 46 |
| la cancellazione accoda un'email da sola | 2 su 48 |
| risposte SMTP ignorate (ogni errore sembra "connessione") | 12 su 60 |
| TLS declassato in chiaro | 1 su 22 |
| bozza inviabile con il segnaposto non modificato | 1 su 21 |
| un messaggio consegnato può essere preso e inviato di nuovo | 3 su 30 |
| i tentativi automatici non si fermano mai | 1 su 27 |
| un'outbox rotta o assente blocca la prenotazione | 3 su 38 |

### Difetti trovati e corretti durante la fase
1. **Un'outbox rotta o mancante avrebbe annullato anche la prenotazione** (INSERT nella transazione): ora contenuto (`queueMail`) e coperto da test. Trovato perché una prova di sensibilità non rilevava lo spostamento dell'accodamento.
2. La classificazione degli errori SMTP leggeva lo stato di PHPMailer dopo il suo `RSET` di pulizia (vuoto): destinatario 550, 450 e autenticazione 535 risultavano "connessione", e una porta chiusa "rifiutato" (`errno` scambiato per codice SMTP). Ora si classifica dalle risposte del server catturate durante la conversazione.
3. `WhatsApp::link()` accettava un numero con a-capo finale (`$` prima del newline); corretto con `\z` (e nei filtri della lista).
4. PHPMailer 6.12 emette il banner `X-Mailer` anche con valore vuoto: ora si sopprime con un valore blank.
5. Una prova di sensibilità interrotta ha lasciato per un momento `BookingService.php` con una modifica di prova; individuata, ripristinata e resa impossibile per il futuro (le prove ripristinano sempre da una copia pulita).
6. Errori nei miei test, corretti: confronto di chiavi di array, asserzioni prive di senso, numeri "inutilizzabili" che la validazione pubblica già rifiuta.

### Limiti noti (NOT RUN)
- **Consegna reale NON verificata**: TLS/STARTTLS con certificato vero (il server finto non ha TLS), autenticazione con un provider vero, SPF/DKIM/reputazione e rischio spam. Checklist a credenziali disponibili: (1) impostare `SMTP_*` e `MAIL_*` in produzione; (2) inviare una richiesta di prova e verificare notifica al gestore; (3) confermarla e verificare ricezione e intestazioni dal lato cliente; (4) controllare SPF/DKIM/DMARC del dominio con il fornitore (senza modificarli senza autorizzazione); (5) provare un errore di password per vedere il messaggio in Admin > Email.
- **Invio dopo la chiusura della risposta con PHP-FPM** (`fastcgi_finish_request`) non provato (il test usa la CLI): verificata solo la logica di `DeferredWork` con un finto "chiudi connessione" e l'invio in linea.
- Testi delle email provvisori (da approvare dal titolare), nessun test manuale nel browser, provato solo con MariaDB 10.11.

## Fase 3 — area amministrativa e sicurezza (2026-10-05)

Ambiente come le fasi precedenti. Comando: `docker compose exec web composer test`. La nuova suite `http` avvia l'applicazione vera dietro il **server PHP built-in** (database di test) e usa un client HTTP con cookie: status, header, redirect e cookie sono quelli reali. Prezzi usati nei test: FITTIZI.

| Suite | Test | Asserzioni | Risultato |
|---|---|---|---|
| `unit` (+ `CsvTest`, `RouterGuardTest`, `ListFiltersTest`) | 208 | 368 | PASS |
| `integration` (+ `ApartmentAdminServiceTest`) | 136 | 466 | PASS |
| `http` (`AdminAccessTest`, `AdminCsrfTest`, `AdminSessionTest`, `AdminActionsTest`, `AdminExportTest`) | 80 | circa 1250 | PASS |
| `concurrency` (invariata) | 8 | circa 1400 | PASS |
| **Totale** | **432** | **3474 e 3480 nelle due esecuzioni** | **PASS in 2 esecuzioni consecutive, circa 3 minuti ciascuna** |

### Sicurezza verificata

- **Non autenticato:** le rotte `/admin/*` sono ricavate dal router (non scritte a mano; un test fallisce se l'elenco è vuoto). Ogni GET → 303 verso il login senza contenuti; ogni POST con più payload plausibili → 401; il database (checksum di 9 tabelle) non cambia. Anche URL inesistenti o strani (`/admin/.env`, `/admin/../...`, metodi DELETE/PUT/OPTIONS) si comportano come qualunque URL protetto: nessuna informazione sulla loro esistenza. `/administrator` e simili restano URL pubblici (404).
- **Nessuna sessione né cookie per il traffico anonimo**; il sito pubblico non contiene link a `/admin`; non esiste alcuna registrazione.
- **Header:** ogni risposta admin (redirect, 401, 403, 404, pagine) ha `Cache-Control: no-store`, `X-Robots-Tag: noindex, nofollow`, CSP rigida, `X-Frame-Options: DENY`, `nosniff`.
- **CSRF:** per ogni rotta POST (login e logout inclusi) senza token / token vuoto / sbagliato / di un'altra sessione / passato come array → 403 e database invariato; il token nella query string è ignorato; `Origin` o `Referer` estranei (host, schema o porta diversi, `null`) → 403 anche con token valido; con token valido e Origin/Referer del sito o senza intestazioni → la richiesta arriva al gestore. Il token e l'id di sessione cambiano al login (il token di prima non vale più). I rifiuti sono registrati nel log senza token né dati.
- **Nessuna modifica via GET:** con sessione valida tutte le rotte GET lasciano il database invariato; gli URL di azione (conferma, rifiuto, rimozione blocco, eliminazioni, logout) rispondono 405 a un GET; `_method` e PUT non fungono da scorciatoia.
- **Sessioni:** logout con cookie rigiocato inutile; fissazione di sessione sconfitta (nuovo id al login, id sconosciuti non adottati); scadenza per inattività (2 h) e assoluta (12 h) verificate invecchiando il file di sessione; l'attività rinnova il timer; il **cambio password con `bin/create-admin.php` chiude tutte le sessioni aperte**; l'eliminazione o la sostituzione dell'account espelle la sessione; cookie `HttpOnly`, `SameSite=Lax`, senza `Secure` su HTTP e **con `Secure` su un sito https** (chiude il NOT RUN della Fase 1).
- **Login:** password errata e utente inesistente producono pagine identiche; blocco dopo 5 tentativi falliti (429, anche per la password giusta); login senza token rifiutato.
- **Input:** filtri con SQL injection, date impossibili, periodi invertiti, pagine negative, parametri in forma di array → 400 senza dati né errori SQL; ID di route non numerici → 404; corpo oltre 1 MB → 413. Testo con `<script>`, `<img onerror>`, `<b>`, `<i onmouseover>`, `<u>` inserito da cliente o admin risulta escapato in 11 pagine e anche negli attributi (`title`, `value`).

### Azioni admin verificate end to end (token valido, effetto su database, audit e pagine)

Elenco richieste con filtri (stato, appartamento, periodo semiaperto, combinati) e paginazione (50 per pagina); elenco prenotazioni con filtri (origine, stato, periodo); dettaglio richiesta con prezzo calcolato; **conferma** (prenotazione creata, flash mostrato una volta, voci nello storico, visibile in calendario); conferma su periodo occupato (spiega cosa blocca, nulla cambia); conferma ripetuta (nessun duplicato); **rifiuto**; **prenotazione manuale** (tutte le origini tranne `website`, dati conservati e messaggi accanto ai campi in caso di errore o conflitto, capienza); **blocchi** (creazione, rifiuto su prenotazione, rimozione, effetto sulle prenotazioni); **cancellazione** (pagina di conferma che non modifica nulla, date riaperte e riprenotabili, richiesta collegata aggiornata, doppia cancellazione); **modifica appartamenti** (valori, traduzioni IT/EN, slug immutabile, checkbox disattivati, audit solo dei campi cambiati, errori); **listino** (tariffe e regole: creazione, sovrapposizione rifiutata, modifica, eliminazione, date senza tariffa, effetto immediato sui prezzi delle nuove richieste e nessun effetto su quelle già date); **storico modifiche** con filtro; **dashboard**; **calendario** mensile (notti giuste, soggiorni a cavallo di mesi, mese non valido); **export CSV** richieste e prenotazioni.

### CSV
Delimitatore `;`, BOM UTF-8, righe CRLF, quoting RFC 4180 (punto e virgola, virgolette, a capo nelle note sopravvivono al round trip); **nessuna cella può iniziare con `=`, `+`, `-`, `@`, tab o CR** (preceduta da apostrofo, anche i telefoni che iniziano con `+`); filtri per stato, appartamento, origine e periodo; filtri non validi → 400; senza login nessun contenuto.

### Prove di sensibilità (eseguite a mano, file ripristinati e verificati identici)

| Indebolimento introdotto | Test falliti |
|---|---|
| guardia di autenticazione rimossa | 9 su 16 |
| guardia CSRF rimossa | 5 su 11 |
| token CSRF non controllato (solo Origin) | 4 su 11 |
| controllo Origin disattivato | 1 su 11 |
| sessione non più legata all'hash della password | 1 su 12 |
| neutralizzazione formule CSV rimossa | 9 su 28 |
| escaping rimosso dalla pagina dettaglio richiesta | 1 su 33 |
| prefisso `/admin` confrontato troppo largo (`/administrator`) | 2 su 24 |
| id di sessione non rigenerato al login | 2 su 23 |

### Difetti trovati e corretti durante la fase

1. I campi numerici lasciati vuoti nei form (bambini, animali, quantità gratuite, ordine) producevano un errore invece del valore 0: ora valgono 0.
2. I parametri di filtro in forma di array (`?stato[]=x`) venivano ignorati in silenzio: ora sono rifiutati (400).
3. Il redirect dopo una cancellazione non riuscita passava per un secondo redirect: ora va direttamente al dettaglio.
4. (Test) `resetDatabase()` non ripristinava tutti i campi modificabili degli appartamenti e un test lasciava il nome «Hacked» ai test successivi: ora lo stato seminato è ripristinato per intero.
5. (Test) un helper `follow()` sbagliato, e asserzioni sui flag del cookie sensibili alle maiuscole: corretti.

### Limiti noti

- **Nessuna email viene inviata** alla conferma, al rifiuto o alla cancellazione, e non esiste ancora la bozza di cancellazione: è la Fase 4. Le pagine lo dicono esplicitamente.
- Nessun test manuale nel browser (mobile/desktop/tastiera): NOT RUN. L'accessibilità dell'admin è stata curata (etichette, errori collegati con `aria-describedby`, skip link, tabelle con `th scope`) ma non verificata con strumenti.
- Il limite di tentativi di login usa l'indirizzo IP del client: dietro un proxy che nasconde l'IP reale tutti gli utenti potrebbero condividere lo stesso contatore. Da verificare con l'hosting scelto.
- Il cambio password è solo da riga di comando (`bin/create-admin.php`).
- Appartamenti: foto e dotazioni (servizi) non gestite.
- Provato solo con MariaDB 10.11 e con il server built-in/Apache del container Docker.

## Fase 2B — pricing (2026-10-05)

Ambiente come Fase 2A. Comando: `docker compose exec web composer test`. **Tutti i prezzi dei test sono FITTIZI** (`tests/Support/PricingFixtures.php`, etichette `[TEST]`, importi artificiali): non sono il listino del titolare.

| Suite | Test | Asserzioni | Risultato |
|---|---|---|---|
| `unit` (+ `PriceCalculatorTest`, `MoneyAndRangesTest`) | 142 | 243 | PASS |
| `integration` (+ `PricingIntegrationTest`, `PricingConfigTest`) | 125 | 415 | PASS |
| `concurrency` (invariata, rieseguita) | 8 | circa 1400 | PASS |
| **Totale** | **275** | **2054 e 2048 nelle due esecuzioni** | **PASS in 2 esecuzioni consecutive, circa 74 s ciascuna** |

Copertura richiesta dal piano:

- **Soggiorni a cavallo di più stagioni:** 13-17 giugno = 2 notti bassa + 2 alta; check-out sul confine non addebita la stagione successiva; check-in sul confine = tutto stagione successiva; 1 notte per lato; 3 stagioni; cambio d'anno; notte senza tariffa (lacuna all'inizio, in mezzo, alla fine, nessuna tariffa, periodo non attivo, altro appartamento, periodi sovrapposti).
- **Limiti bambini/animali:** `max_children`/`max_pets` vuoti = nessun limite; al limite passa, oltre rifiutato senza salvare nulla; `max_pets = 0` = animali non ammessi; limiti per appartamento; non si applicano alle prenotazioni manuali dell'admin.
- **Supplementi:** fisso una volta per soggiorno, per notte, con finestra di validità che copre solo parte del soggiorno, finestra prima/dopo il soggiorno, finestra per-soggiorno decisa dalla data di arrivo (4 casi di confine), regole globali + di appartamento additive, regole di altri appartamenti e disattivate ignorate, ordine stabile (`sort_order`, `id`).
- **Soggiorno minimo:** sotto/uguale/sopra, nessun minimo configurato, minimo deciso dal periodo della data di arrivo (3 casi), nessun minimo se la notte di arrivo non ha tariffa; rifiutato in `createRequest` senza salvare nulla; non applicato alle prenotazioni manuali.
- **Integrazione server-side:** totale e istantanea salvati con la richiesta; prezzi inviati dal browser ignorati; quote già date non cambiano se il listino viene modificato dopo; la conferma copia il totale in `bookings.total_cents`; listino assente o parziale = richiesta salvata con totale NULL e istantanea `unquoted` con le date scoperte.
- **Consistenza e audit del listino (`PricingConfigService`):** sovrapposizioni parziali/totali/contenute/contenenti rifiutate; periodi adiacenti, appartamenti diversi e bozze inattive ammessi; riattivare una bozza sovrapposta rifiutato; un aggiornamento fallito non cambia nulla; appartamento immutabile; validazione di date, importi, minimo, etichette, tipi di regola, finestre; vincoli CHECK del DB; audit con valori vecchi/nuovi per creazione, modifica ed eliminazione; elenco dei periodi senza tariffa.
- **Nessun dato di produzione:** un test controlla che nessuna migrazione inserisca tariffe o regole, e un altro migra un database vuoto temporaneo verificando 0 tariffe, 0 regole, 6 appartamenti e nessun limite/capienza/prezzo indicativo.
- **Regressioni:** i 177 test della Fase 2A passano invariati; la suite di concorrenza passa dopo l'estrazione di `TransactionRunner` e l'integrazione del pricing in `createRequest`.

Prove di sensibilità sul calcolatore (eseguite a mano, codice ripristinato e verificato identico):

| Errore introdotto | Test falliti |
|---|---|
| confine di stagione inclusivo (`night < end` → `night <= end`) | 14 (1 errore + 13 failure) |
| minimo soggiorno preso dall'ultima notte invece che dalla notte di arrivo | 2 |
| `free_units` ignorato | 10 |

Difetti trovati: nessuno nel codice di prodotto. Tre errori miei nei test, corretti: un `+` tra array che non sovrascriveva un valore, un periodo di "10 anni" che era in realtà sotto il tetto di 3660 notti, un test senza asserzioni.

Limiti noti:

- Nessun listino reale: il motore non è mai stato provato con i prezzi del titolare.
- Interfaccia admin per il listino e anteprima prezzo nel form: Fase 3 e Fase 5 (qui solo servizi).
- Tassa di soggiorno, sconti percentuali/per età, supplementi opzionali non implementati (vedi `docs/MISSING_DATA.md`).
- Autorizzazione admin delle azioni di configurazione prezzi: non applicabile finché non esistono le route (Fase 3).
- Provato solo su MariaDB 10.11.

## Fase 1b — migrazione controllata (2026-10-05)

| Controllo | Prima | Dopo | Note |
|---|---|---|---|
| `npm run build` (legacy) | PASS, JS 676 kB (174 kB gzip) | PASS, JS 184 kB (60 kB gzip) | restano i warning su `fotoSalso3.jpeg` e sintassi CSS |
| `npm run lint` (legacy) | FAIL, 90 errori | FAIL, 43 errori (25 prop-types, 11 no-unused-vars, 7 no-unescaped-entities) | gli errori `no-undef` sono spariti con il codice morto; non corretti i restanti |
| `npm audit --omit=dev` (legacy) | 14 vulnerabilità (8 moderate, 6 high) | 2 moderate | dipendenze di produzione ora: react, react-dom, react-router-dom |
| Riferimenti a Firebase/nodemailer/pagamenti | presenti | assenti nel codice versionato | ricerca testuale fuori da `docs/`, `prompts/`, guide: nessun risultato tranne il file locale non tracciato `legacy/src/EmailStatus/.env` |
| `php bin/migrate.php --status` | — | PASS | 0001 e 0002 applicate |
| Pagine PHP | — | PASS | `/` 200, `/admin` 303, `/admin/login` 200, `/nope` 404, `/legacy/package.json` 404, `/.env` 404 |
| Dati nel DB | — | PASS | 6 appartamenti, 1 admin |
| `php -l` su tutti i file PHP | — | PASS | |
| Regressioni visibili del legacy | — | — | rimossi dal sito legacy: login/registrazione, flusso di prenotazione e pagamento, modulo contatti. Intenzionale; il legacy non è pubblicato. Nessun test manuale nel browser del legacy (NOT RUN) |


## Test automatici

| Test | Comando / procedura | Risultato | Evidenza / note |
|---|---|---|---|
| Date non valide | `composer test` | PASS | `StayDatesTest` (17 formati x 2 campi), `RequestFlowTest`, `BookingRulesTest` |
| Checkout precedente/uguale al check-in | `composer test` | PASS | `StayDatesTest`, `BookingRulesTest`, `RequestFlowTest` |
| Numero notti | `composer test` | PASS | 9 casi: fine mese, febbraio bisestile/non, cambio ora legale (ott/mar), capodanno, 60 notti |
| Soggiorni consecutivi | `composer test` | PASS | check-out e check-in nello stesso giorno, notti singole adiacenti, 4 soggiorni adiacenti prenotati in parallelo |
| Overlap parziale | `composer test` | PASS | unit (16 casi, simmetria) + integrazione con DB |
| Overlap completo | `composer test` | PASS | identico, contenuto, contenente, una notte |
| Blocchi manuali | `composer test` | PASS | blocco occupa le notti, giorno finale libero, rimozione libera, blocco su prenotazione rifiutato |
| Conferma concorrente | `composer test` (suite `concurrency`) | PASS | 8 processi x 8 round: 1 sola conferma; con lock disattivato i test FALLISCONO come atteso (vedi sotto) |
| Prezzi stagionali | `composer test` | PASS | `PriceCalculatorTest`: confini di stagione, 3 stagioni, cambio d'anno, lacune. Dati FITTIZI |
| Variazione adulti | `composer test` | PASS | adulti inclusi gratis, extra a pagamento, 1 adulto, limite esatto |
| Variazione bambini | `composer test` | PASS | primo gratis, successivi a pagamento, limite `max_children` |
| Animali | `composer test` | PASS | per notte/per soggiorno, primo gratis, limite `max_pets`, 0 = non ammessi |
| Autorizzazione admin | `composer test` (suite `http`) | PASS | ogni rotta `/admin` enumerata dal router: anonimo GET → 303, scritture → 401, database invariato |
| Richiesta pubblica | `composer test` | PASS (solo livello servizio) | sempre `pending`, mai confermata; form/endpoint HTTP non ancora esistenti |
| Fallimento email | | NOT RUN | |
| Validazione form | `composer test` | PASS (solo livello servizio) | validazione server-side di date, ospiti, contatti, privacy; form HTML in Fase 5 |
| Cancellazione | `composer test` | PASS | date riaperte e riprenotabili, doppia cancellazione rifiutata, richiesta collegata `cancelled`, audit |
| Export CSV | `composer test` (suite `http`, `AdminExportTest`) | PASS | formato, filtri, BOM, quoting, neutralizzazione formule |

## Verifica manuale

| Area | Risultato | Browser/device | Note |
|---|---|---|---|
| Mobile | NOT RUN | | |
| Desktop | NOT RUN | | |
| Tastiera | NOT RUN | | |
| Pagine principali | NOT RUN | | |
| Italiano | NOT RUN | | |
| Inglese | NOT RUN | | |

## Problemi aperti

- Lint legacy in FAIL (90 errori): non corretto, stack destinato alla sostituzione.
- Nessuna suite di test automatica PHP: PHPUnit previsto in Fase 2A.
- Cookie `Secure` sotto HTTPS non verificato (NOT RUN).


## Convenzioni evidenza

Quando possibile registra:

- comando esatto;
- exit code/esito;
- test name o scenario;
- ambiente/DB;
- eventuale commit;
- per test manuali: browser/device e passaggi minimi.

Non incollare segreti, credenziali o dati personali reali nel report.

## Prompt 22 — migrazione dei contenuti (2026-10-11)

Ramo `fase-22-content-migration` (da `main` = prompt 21, `bae4242`), PHP 8.2.34, MariaDB 10.11. Comandi nel container come `www-data`.

**Baseline prima delle modifiche:** vale la suite completa del prompt 21 (**1436 test, 14882 asserzioni, PASS**) su codice identico (`bae4242`).

**Dopo le modifiche:**

| Comando | Esito |
|---|---|
| `composer test` (unit, integration, http, concurrency) | **1465 test, 15506 asserzioni, PASS** (13 min 54 s). Per suite: unit 501, integration 600, http 350, concurrency 14 |
| `phpunit --filter ContentImport` (nuovi: `Integration/ContentImportTest`, `Http/ContentImportHttpTest`) | **29 test, 628 asserzioni, PASS** |

**Confronto delle pagine (sviluppo, 14 pagine IT/EN, HTML con gli spazi normalizzati):** prima = tabelle delle pagine vuote; dopo = migrazione `0013` applicata. **10 pagine identiche; privacy e cookie (IT/EN) identiche dopo aver tolto l'elemento `<section class="page-section" aria-labelledby="sec-N">` e l'attributo `id="sec-N"` dei titoli**, che il modello delle sezioni aggiunge (differenza dichiarata in `DECISIONS`). Lo stesso confronto è ripetuto dal test HTTP.

**Prove di sensibilità** (guasti inseriti di proposito, file ripristinati e confrontati con `cmp`; 6 su 6 rilevate):

| Guasto | Rilevato da |
|---|---|
| tolto il blocco «proposta» alla visibilità (`isProposal`) | `ContentImportTest` (2 test) |
| sezioni dei cookie senza la protezione `@has_cookies = 0` (importazione ripetuta duplica) | `ContentImportTest` (2 test) |
| una sezione di Dintorni importata come visibile | `ContentImportHttpTest` e `ContentImportTest` (7 test) |
| redirect con 302 invece di 301 | `ContentImportHttpTest` |
| redirect sensibile a maiuscole e barra finale | `ContentImportHttpTest` |
| un testo importato diverso di uno spazio | `ContentImportTest` |

**Non eseguito (NOT RUN):** MySQL 8; importazione da phpMyAdmin su un hosting reale; prove manuali del «Prova tu»; confronto visivo con le bozze; esecuzione in ordine casuale.

## Prompt 22b — identità visiva dell'admin (2026-10-11)

Ramo `fase-22b-admin-visual-identity` (da `main` = prompt 22, `d9bbd7e`; commit `d82393f`, in `main`), PHP 8.2.34, MariaDB 10.11. Comandi nel container come `www-data`. *(Sezione aggiunta con il prompt 23: era rimasta fuori dal commit del 22b.)*

**Baseline prima delle modifiche:** la suite completa del prompt 22 (**1465 test, 15506 asserzioni, PASS**) su codice identico (`d9bbd7e`).

| Comando | Esito |
|---|---|
| `composer test` (ordine normale) | **1554 test, 16161 asserzioni, PASS** (14 min 52 s) |
| `phpunit --order-by=random` (seme 1791729419) | **1554 test, 16157 asserzioni, PASS** (13 min 17 s) |
| prime prove mirate (`AdminStyle`, `PageContentHttpTest`, `ArchitectureGuard`, `ContrastTest`, `PublicSeoTest`) | 170 test, 2201 asserzioni, PASS |

Nuovi: `Unit/AdminStyleTest` (30 coppie di contrasto, nessun colore fuori da `:root`, nessuna risorsa esterna, budget di peso e regole, bersagli da 44 px, componenti presenti, nessun `<script>` né `style=""` nei template admin, regole tolte da `site.css`) e `Http/AdminStyleHttpTest` (17 pagine admin con solo `admin.css`, una sola voce di menu corrente, accesso senza menu, sito pubblico senza `admin.css`). Nel primo giro completo due test erano falliti: il guardiano dei pagamenti trovava la parola «stripe» nei nomi delle variabili dei colori (rinominate `--a-hatch-*`) e un test del prompt 22 supponeva il file senza CR (ora controlla che nessun testo contenga un a capo vero).

**Prove visive eseguite (Microsoft Edge senza finestra, dati inventati):** cruscotto, elenco prenotazioni e accesso a 1280 px e dentro una finestra di 360 px: menu a capo, riquadri in colonna, nessuno scorrimento orizzontale.

**Non eseguito (NOT RUN):** telefono reale; zoom al 200%; prova con la sola tastiera nel browser; lettori di schermo; axe e Lighthouse; confronto affiancato di tutte le schermate con le bozze; MySQL 8; hosting reale.

## Prompt 23 — regole di prenotazione e strumenti del listino (2026-10-11)

Ramo `fase-23-booking-pricing-rules` (da `main` = prompt 22b, `d82393f`), PHP 8.2.34, MariaDB 10.11. Comandi nel container come `www-data`.

**Baseline prima delle modifiche:** vale la suite completa del prompt 22b (**1554 test, 16161 asserzioni, PASS**) su codice identico (`d82393f`).

**Dopo le modifiche:**

| Comando | Esito |
|---|---|
| `composer test` (ordine normale) | **1832 test, 25590 asserzioni, PASS** (17 min 53 s) |
| `phpunit --order-by=random` (seme 1791739022) | **1832 test, 25588 asserzioni, PASS** (18 min 23 s) |

**Test nuovi:** `Integration/MinimumGuestsTest` (37: minimo di persone, preavviso, avvisi manuali, conseguenze, seme della migrazione), `Integration/BookingSettingsTest` (campi nuovi, IBAN, email di conferma), `Integration/PricingWarningsTest` (importi anomali, regole che si sommano, blocco ottimistico, prezzo indicativo), `Integration/AlternativeDatesTest`, `Integration/BookingToolsTest` (43: modifica, ripristino, chiusura, copia, simulatore, totale suggerito), `Http/MinimumGuestsHttpTest`, `Http/AlternativeDatesHttpTest`, `Http/RulesAndPricesHttpTest`, `Http/BookingToolsHttpTest`, `Unit/PriceCalculatorPropertiesTest` (400 scenari generati, seme fisso), `Unit/DateEdgeCasesTest` (52 casi: mezzanotte a Roma con UTC al giorno prima, 29 febbraio, cambi d'ora, fine anno, 60 notti, due anni), `Concurrency/BookingToolsConcurrencyTest` (10 scenari × 6 giri, con controllo di coerenza dopo ogni giro), `Concurrency/ConnectionDropTest` (connessione uccisa a metà conferma, modifica, ripristino e chiusura).

**Test esistenti cambiati perché descrivevano regole che l'utente ha cambiato (D6, D7) o i moduli che ora portano la versione:** `PriceCalculatorTest` (minimo = il più alto tra i periodi), `PricingIntegrationTest` (idem), `RequestFlowTest` (la richiesta non parte più oggi), `PricingConfigTest` (tariffa a 0 € va confermata), `AdminActionsTest` (i moduli di tariffa e regola inviano `_version`), `AdminAccessTest` (4 rotte nuove nella matrice).

**Prove di sensibilità** (guasti inseriti di proposito, file ripristinati e confrontati con `cmp`; 11 su 11 rilevate): minimo di persone tolto dal controllo pubblico (3 fallimenti), preavviso disattivato (12), minimo di notti preso dal periodo più basso (2), ripristino senza controllo delle date (3), modifica che si conta due volte (6), date alternative senza preavviso (1), copia sopra un periodo attivo (2), regole che si sommano anche con base diversa (1), soglia dei 1.000 € spostata di un centesimo (2), richiesta scaduta confermabile (1), minimo di persone tolto da `GuestRules` (5).

**Verifica del confronto dei prezzi:** il simulatore, il totale suggerito e il modulo pubblico danno lo stesso totale e le stesse righe (`BookingToolsTest::testTheSimulatorGivesTheSamePrice…`, `…TheSuggestedTotalIsWhatTheGuestWouldBeQuoted`).

**Non eseguito (NOT RUN):** MySQL 8; il «Prova tu» manuale; prove da telefono reale; invio vero delle email di conferma con le condizioni (si prova il testo, non la consegna); hosting reale.
