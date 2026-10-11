# Stato corrente del progetto

> Questo file è la memoria operativa breve da aggiornare alla fine di ogni sessione sostanziale o prima di cambiare agente.

## Snapshot

- **Data aggiornamento:** 2026-10-11
- **Agente/strumento ultimo utilizzato:** Claude Code
- **Branch:** `fase-22-content-migration`, partito da `main` (che contiene le fasi 14–21, unite a `main` con fast-forward su richiesta dell'utente: 14–19 il 2026-10-10, 20 e 21 il 2026-10-11; i rami di fase restano come riferimento). Strategia Git D1 = A: un ramo per fase, unito dall'utente a `main`. **Nessun push**: `origin/main` è indietro rispetto a `main` locale. Il prossimo ramo di fase parte da `main` (o dal ramo 22 se l'utente non l'ha ancora unito).
- **Commit di riferimento:** `main` = prompt 21 `bae4242`; prompt 20 `4b1c781`; prompt 19 `72bacc0`, prompt 18 `d766fb9`, prompt 22b `12c65ac`, prompt 17 `d6048ed`, prompt 16 `48477d1`, prompt 15 `c424b28`, prompt 14 `c8aec3d`. **Il lavoro del prompt 22 è nel working tree del ramo `fase-22-content-migration`, NON committato** (l'utente non l'ha ancora chiesto)
- **Fase corrente:** roadmap pre-release, **prompt 22** (migrazione dei contenuti, legacy e contenuti nuovi): **COMPLETATO nel working tree**; l'utente deve ancora eseguire il suo «Prova tu» (riepilogo della sessione e `prompts/22_CONTENT_MIGRATION_LEGACY.md`)
- **Prompt corrente:** `prompts/22_CONTENT_MIGRATION_LEGACY.md` (completato); prossimo: `prompts/22b_ADMIN_VISUAL_IDENTITY.md` (identità visiva dell'admin, **dopo il 22 e prima del 23**; controllare se ha domande [titolare] da porre prima di iniziare), poi `prompts/23_*`
- **Stato complessivo:** 1465 test PASS (ordine normale); 23 criteri di accettazione PASS, 4 PARTIAL (18, 19, 20, 24), 0 FAIL (matrice non rivista dopo i prompt 15–22: se ne occupa il prompt 30). **Non pubblicato; nessun servizio esterno contattato; tutte le prove manuali e l'installazione su hosting reale sono NOT RUN**

## Obiettivo corrente

Concluso il prompt 22. Risposte dell'utente (2026-10-11, opzioni consigliate scelte una per una nella domanda dell'agente): D1 A, D2 B, D3 A, D4 A, D5 A. Prove in `docs/TEST_REPORT.md`, scelte in `docs/DECISIONS.md` («Decisioni prompt 22»), controlli in `docs/SECURITY_REVIEW.md`:

- **Migrazione `0013_content_import`** (**ultima che scrive contenuti**): titoli e descrizioni delle sette pagine in IT/EN e introduzione della home, esattamente come in `content/*.php`; privacy (4 sezioni) e cookie (3) come sezioni **visibili** con «Bozza» ancora accesa; 7 sezioni **nascoste** «[DA VERIFICARE]» dal vecchio sito (6 in Dintorni, 1 in Home) e 8 «[DA SCRIVERE]» (Home, Agriturismo, Dintorni). Solo `INSERT`, idempotente, nessuna sovrascrittura, nessuna foto del legacy. A capo con `CHAR(10)`.
- **Pagine pubbliche:** 10 pagine identiche a prima, privacy e cookie identiche salvo l'elemento `<section>` e gli `id` dei titoli (dichiarato). Le proposte non sono mai visibili: una sezione con «[DA VERIFICARE]» o «[DA SCRIVERE]» nel titolo **non può essere mostrata** (`PageAdminService::isProposal`); Admin → Pagine mostra quante sono (`proposals()`), rosso dopo 30 giorni.
- **Redirect:** `/dovesiamo` → `/dintorni` 301 (`app/Site/LegacyRedirects.php`, tabella nel codice; anche con barra finale e maiuscole; una sola mossa).
- **Chiavi di `content/*.php`:** nessuna rimossa (le 35 senza riferimento letterale sono tutte composte al momento dell'uso).
- **Non fatto:** migrazione dei servizi in testo libero nel catalogo (non nel prompt, nessun dato); sezione «offerta del momento» (la crea il titolare); foto legacy.

Per le attività del titolare: leggere e correggere le sezioni nascoste del vecchio sito, scrivere le sezioni «[DA SCRIVERE]», togliere la scritta dal titolo per pubblicarle, verificare privacy e cookie e spegnere «Bozza» (`docs/MISSING_DATA.md`); poi autorizzazioni, hosting, prove manuali.

## Ultimo lavoro completato

- Prompt 22 (working tree del ramo `fase-22-content-migration`): vedi «Obiettivo corrente».
- Prompt 21 (commit `bae4242`, in `main`): pagine e sezioni amministrabili (`pages`, `page_sections`, Admin → Pagine, `PageContent`).
- Prompt 20 (commit `4b1c781`, in `main`): foto, servizi e dettagli degli appartamenti (galleria, catalogo servizi, avviso sulle conseguenze, tabella di confronto).
- Prompt 19 (commit `72bacc0`, in `main`): libreria foto (`/admin/foto`, controlli prima di decodificare, master senza metadati, varianti, quota, `.htaccess`, Docker con GD).
- Prompt 18 (commit `d766fb9`, ramo `fase-18-site-settings`): impostazioni del sito (`site_settings`, Admin → Impostazioni, cache `storage/cache/settings.php`, pagina 503, blocco ottimistico `RowVersion`).
- Prompt 22b (commit `12c65ac`, su `main`): nuovo prompt per l'identità visiva dell'admin e bozze grafiche in `docs/mockup-admin-grafica/` (solo documenti).
- Prompt 17 (commit `d6048ed`): account admin gestibile senza SSH.
- Prompt 16 (commit `48477d1`): `docs/CMS_DESIGN.md`, `docs/THREAT_MODEL.md`, `docs/CAMPI_CONTENUTI.md` approvato (solo documenti).
- Prompt 15 (commit `c424b28`) e 14 (commit `c8aec3d`): correzioni dell'esistente; roadmap, guardrail e audit dei contenuti.

## Azioni e funzioni: verificate e incomplete

- **Verificate:** vedi `docs/ACCEPTANCE_MATRIX.md`, `docs/FINAL_REVIEW.md`, `docs/TEST_REPORT.md` (sezione Prompt 19).
- **Incomplete/non verificabili ora:** prove manuali (tastiera, screen reader, mobile, desktop, zoom), installazione su hosting reale, DNS, consegna email reale, HTTPS reale, comportamento dei `.htaccess` (redirect, pagina di manutenzione, negazione, `public/media/.htaccess`) su server che li limitano, MySQL 8, PHP-FPM/LiteSpeed reali, strumenti esterni (Lighthouse, axe, ZAP), foto reali e verificate, contenuti e dati del titolare. Nuovo per il 19: caricamento di foto su un hosting reale (`memory_limit`, GD/WebP, permessi di `storage/media/` e `public/media/`); le foto **non sono ancora collegate** a pagine o appartamenti (prompt 20–21).

## Working tree / modifiche locali da preservare

- **Il prompt 22 è tutto nel working tree, non committato**, sul ramo `fase-22-content-migration`. Nuovi: `migrations/0013_content_import.sql` (+ riga in `CHECKSUMS`), `app/Site/LegacyRedirects.php`, `tests/fixtures/content_import/proposals.php`, `tests/Support/ContentImport.php`, test (`Integration/ContentImportTest`, `Http/ContentImportHttpTest`). Modificati: `public/index.php` (redirect del vecchio indirizzo), `PageAdminService` (`isProposal`, `proposals`), `PageController::index`, `templates/admin/pages/index.php`, `ErrorMessages` (`section_proposal`) e documenti. Il prompt 21 è in `main` (`bae4242`).
- `vendor/` e `.phpunit.cache/` locali, `storage/mail/`, `storage/cache/settings.php`, `storage/media/*.jpg` e `public/media/<aa>/*` (6 foto di prova D4 del prompt 19, **non assegnate a nessun appartamento né pagina**) (ignorati da Git). Il `.env` locale usa `MAIL_TRANSPORT=log`; i recapiti `PUBLIC_*` e `WHATSAPP_NUMBER` locali sono vuoti. Le migrazioni `0006`–`0013` sono già applicate al database di sviluppo e a quello di test.
- Password admin locale impostata dall'utente: **le prove sono su un database di test separato e non l'hanno toccata**. I container Docker sono in esecuzione (ricostruiti in questa sessione). La cartella locale `legacy/` non tracciata ha solo cartelle vuote (le foto sono nella cronologia Git); `legacy/src/EmailStatus/.env` non è stato aperto.

## Test/comandi più recenti

`docker compose exec -u www-data web composer test` → **1465 test, 15506 asserzioni, PASS** (13 min 54 s; Per suite: unit 501, integration 600, http 350, concurrency 14). Baseline di inizio fase: i 1436 test del prompt 21 (PASS). Dettagli in `docs/TEST_REPORT.md` (sezione Prompt 22). Ultima migrazione: `0013_content_import` (**dopo di lei nessuna migrazione scrive contenuti**). **Eseguire i comandi nel container con `-u www-data`** (altrimenti si creano file di `root` che Apache non può scrivere e PHPUnit non riesce a salvare la sua cache). Dopo un aggiornamento che cambia `docker/`: `docker compose build web && docker compose up -d`.

## Blocchi aperti

1. Hosting di produzione non scelto (requisiti minimi in `docs/COMMANDS.md`; per le foto servono GD con JPEG, meglio WebP, e `fileinfo`; per le email la cartella `vendor/` e, se possibile, PHP-FPM e cron; con proxy inverso verificare `REMOTE_ADDR`: scelta D4 = A, `TRUSTED_PROXIES` non introdotta). `storage/cache/`, `storage/media/` e `public/media/` devono essere scrivibili dal server web.
2. **Credenziali SMTP reali non fornite**: finché mancano, le email restano in coda e la consegna reale non è verificata.
3. Dati mancanti: vedi `docs/MISSING_DATA.md` (listino, foto vere con provenienza, testi, recapiti e dati aziendali da inserire in Admin → Impostazioni, `APP_SECRET`, paesi degli ospiti, estensioni PHP dell'hosting).
4. Decisione P4 (`legacy/`): aperta, da chiudere nel prompt 28 (i file tracciati sono già stati rimossi il 2026-10-06; le foto di prova D4 sono nel database locale, non nel repository).
5. Finding della review con parte residua in altre fasi: `docs/TODO.md`, sezione "Finding della review 2026-10-07" (voci `[~]`).
6. Deadlock intermittente nel test di concorrenza del rate limit (vedi `TODO`): da indagare nel prompt 28.

## Decisioni da non reinterpretare

Vedi `docs/DECISIONS.md`: P1–P7 approvate; decisioni Fase 1, 1b, 2A, 2B, 3, 4, 5, 6, 7, review finale e prompt 14–19 registrate (locking, tetti tecnici, tariffa per appartamento/notte, soggiorno minimo dalla data di arrivo, listino mancante = "prezzo da confermare", outbox email, token firmato senza sessione, passi separati, segnaposto per le foto, dati solo dal DB, impostazioni nel DB con riserva `.env`, 503 solo per errori di connessione temporanei, foto: master senza metadati e originale non conservato, controlli prima di decodificare, scrittura tutto o niente).

## Prossimo passo esatto

1. L'utente esegue il «Prova tu» del prompt 22 (riepilogo della sessione), decide se fare il commit sul ramo `fase-22-content-migration` e se unirlo a `main`, e se e quando fare `git push` (nessun commit, push o deploy senza una sua frase esplicita).
2. Poi `prompts/22b_ADMIN_VISUAL_IDENTITY.md` (identità visiva dell'admin) e `prompts/23_*`, in un nuovo ramo di fase (da `main`, o dal ramo 22 se non è ancora unito). **Prima di modificare**: le eventuali domande [titolare] vanno all'utente. **Da ricordare:** dopo la `0013` nessuna migrazione scrive contenuti; la prossima migrazione libera è la `0014`; la checklist del prompt 25 userà `PageAdminService::proposals()`.
3. Promemoria per il prompt 26 (eccezione ad `AGENTS.md` per l'SMTP; controlli di sistema per le foto): `docs/TODO.md`.
4. Le attività del titolare (contenuti, foto, autorizzazioni, hosting) restano indicate in `docs/TODO.md` e `docs/RELEASE_GUIDE.md`.

## Note per il prossimo agente

- Non leggere né stampare `legacy/src/EmailStatus/.env` (credenziale revocata, file locale non tracciato). Non contattare Firebase.
- Il legacy è solo riferimento per contenuti/stile; **nessun testo o foto legacy è stato riusato** nel sito. Le foto di prova D4 sono solo nel database locale. Non reintrodurre Firebase, login o pagamenti. I prezzi nel codice legacy non sono dati validi.
- Migrazioni: un file nuovo per ogni modifica di schema, mai modificare `0001`–`0010` (vedi `CHECKSUMS`).
- Admin: ogni nuovo form usa `csrf_field()` + `Csrf::isValid()`; ogni nuova rotta `/admin/...` va in `app/routes_admin.php` (eredita le guardie); le modifiche sono solo POST; i GET non scrivono.
- **Sito pubblico:** niente sessioni né cookie per i visitatori (la cookie policy lo afferma): i moduli usano `FormToken`, non `Csrf`. Ogni nuova pagina si aggiunge in `Routes::PATHS` (IT + EN) e in `app/routes.php`; i testi in **entrambi** `content/it.php` e `content/en.php` (un test verifica chiavi e segnaposto); output sempre con `e()`; nessun dato inventato: se un campo è vuoto si omette.
- Ogni scrittura che cambia l'occupazione deve passare da `BookingService`: mai scrivere direttamente in `bookings` o `availability_blocks`. Il flusso pubblico usa `previewRequest` per mostrare e `createRequest` per salvare: non duplicare mai la logica di prezzo o validazione nei controller.
- Eseguire `composer test` (almeno `unit` e `integration`) prima di ogni modifica a `app/Service`, `app/Repository` o `app/Domain`; la suite `concurrency` quando si tocca il locking.
- Non inserire mai prezzi reali o inventati nel codice, nelle migrazioni o nei test: il listino lo inserisce il titolare dall'admin. I test usano `tests/Support/PricingFixtures.php` (etichette `[TEST]`) e le date dei test pubblici sono relative a oggi (`PublicSiteTestCase::stay`).
- Il prezzo è sempre calcolato lato server; mai fidarsi di importi, stato o lingua ricevuti dal browser.
- Il database di test viene ripristinato da `DatabaseTestCase::resetDatabase()`: se si aggiungono tabelle o campi modificabili dall'admin, aggiornarlo (include `site_settings`, la cache `storage/cache/settings.php` e le foto: file delle righe di `media` + righe).
- Lo stato (richiesta, conferma, prenotazione) non deve mai dipendere da SMTP né dalla coda: l'email si accoda con `queueMail` dentro la transazione (errori contenuti) e si invia solo dall'hook dopo il commit. Mai inviare dentro una transazione. Nuove email: tipo in migrazione (CHECK di `email_outbox.type`), in `MessageBuilder` e un test.
- Non salvare mai testi di errore del server o indirizzi nei log o in `error_message`: passare da `ErrorSanitizer`. Per provare l'SMTP usare `FakeSmtpServer`; i test HTTP usano `MAIL_TRANSPORT=log` su cartella temporanea e un `APP_SECRET` di prova (`TestServer::APP_SECRET`).
- **Migrazioni (prompt 15):** per ogni modifica di schema un file nuovo `NNNN_nome.sql` col numero successivo e poi `php bin/migration-checksums.php` (aggiunge la riga a `migrations/CHECKSUMS`; un test fallisce se manca o se un file rilasciato cambia). Un'istruzione termina con `;` fuori da testo e commenti. Se una migrazione deve controllare i dati prima, si aggiunge in `MigrationPreconditions`.
- **Testi inseriti dall'utente:** passano da `Request::input()` / `query()`, che tolgono i caratteri invisibili; per le password si usa `rawInput()`.
- **Rate limit:** `RateLimiter::attempt()` registra e poi conta; non tornare a "conta poi registra". Il client è sempre `REMOTE_ADDR`.
- **Storico:** mai testo libero personale (motivi, note): solo `*_present`. Una nuova rotta admin va aggiunta anche a `AdminAccessTest::REVIEWED_ADMIN_ROUTES`; un nuovo `<?=` nei template deve usare `e()` (o essere rivisto in `ArchitectureGuardTest`).
- **Rifiuto di una richiesta:** passa dalla pagina di conferma; i test che rifiutano con un POST diretto devono inviare `conferma=1`.
- **Test HTTP con `APP_URL` diverso dall'indirizzo del server di prova:** le GET verso un altro host sono reindirizzate (301); inviare l'header `Host` del sito.
- **Token del modulo pubblico:** contiene l'ora in secondi; due pagine caricate nello stesso secondo hanno lo stesso token (e quindi, con gli stessi dati, sono lo stesso invio).
- **Account e conferma della password (prompt 17):** per un'azione delicata, nel controller admin: `if ($redirect = $this->needsReauth('/admin/pagina-del-modulo')) { return $redirect; }` (vedi `docs/COMMANDS.md`, «Amministratore»). Le password si leggono con `Request::rawInput()` e non entrano mai in Storico, log, messaggi o test di scansione. Le sessioni portano `sv` (versione) e `pwfp` (impronta della password): dopo un cambio si chiama `AdminAuth::refreshCurrentSession()`.
- **Un test che cambia la password dell'admin** deve ripartire da `HttpTestCase::setUp()` (riscrive l'account); `AccountTest` è l'esempio.
- **Impostazioni del sito (prompt 18):** i dettagli pubblici si leggono con `SiteSettings::current()` (cache → database → vuoto) e `Contacts::current()` (impostazioni, poi `.env`); mai con `Config` direttamente. Un nuovo campo pubblico: colonna in una nuova migrazione, voce in `SiteSettings::FIELDS` (finisce anche nella cache: solo dati pubblici), regola in `SiteSettingsService::validate`, riga in `CAMPI_CONTENUTI.md`. La cache è un file di dati letto come testo: **mai** `include`. Un modulo admin che modifica una riga con `row_version` usa `RowVersion::update()` + `row_version_field()` e risponde 409 alla `StaleVersionException` (esempio: `SettingsController`, `MediaController::update`). Solo gli errori di connessione temporanei (`Connection::isUnavailable`) diventano la pagina 503.
- **Prove con il database spento:** `TestServer::start(['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1'])`; per l'admin occorre il cookie di sessione di un admin già collegato (`$client->cookies = $loggedIn->cookies`), perché un anonimo non tocca il database.
- **Foto (prompt 19):** ogni caricamento passa da `MediaService::upload` (mai scrivere in `storage/media` o `public/media` a mano). I percorsi si costruiscono solo con `MediaPaths` da una chiave valida; il nome del file caricato non entra mai in un percorso, log o risposta. Si decide il tipo dal contenuto (`ImageInspector`), mai dall'estensione. Per mostrare una foto: `ImageSet::pictureFromMedia`. Un file «ostile» nuovo per i test si aggiunge a `ImageFixtures` e alla tabella `rejectedFiles` di `MediaServiceTest`. I test non toccano le foto vere (`MediaPaths::override`; l'HTTP usa `MEDIA_STORAGE_PATH`). **Le foto di prova D4 sono nel database locale e vanno eliminate prima di un rilascio.** `exit` in un file incluso termina anche PHPUnit: non includere mai file di dati nei test.
- **Appartamenti, galleria e servizi (prompt 20):** salvare il modulo dell'appartamento con `ApartmentAdminService::update($id, $input, $versione, $confermato)` sostituisce **tutti** i campi (un campo assente vale vuoto): nei test, assegnare i servizi *prima* di impostare i dettagli con SQL. Le foto di un appartamento si leggono con `ApartmentContent::attach()` (due query, solo foto con i file presenti), mai una query per appartamento. Le azioni sulla galleria passano da `ApartmentGalleryService` e nominano sempre l'appartamento **e** la voce. Un nuovo effetto di una modifica sull'appartamento che tocca richieste o prenotazioni esistenti va aggiunto a `ApartmentAdminService::affected` (il prompt 23 vi aggiunge il minimo di persone). I test HTTP che inviano il modulo dell'appartamento devono mandare `_version`.
- **Contenuti importati (prompt 22):** il testo di `content/*.php` per titoli, descrizioni, home, privacy e cookie è anche nel database (`0013`); le chiavi restano come ripiego e **non vanno tolte**. Le sezioni il cui titolo contiene «[DA VERIFICARE]» o «[DA SCRIVERE]» non si possono mostrare (`PageAdminService::PROPOSAL_MARKERS`); gli indirizzi del vecchio sito stanno in `LegacyRedirects::PATHS`. Una nuova migrazione di contenuti **non è ammessa** (K5). I test che toccano le pagine partono dalle tabelle vuote (`DatabaseTestCase` non applica l'import): per provare l'import usare `Tests\Support\ContentImport::run()`.
- **Pagine e sezioni (prompt 21):** i testi delle pagine pubbliche si leggono con `PageContent::load($chiave, $lingua)` (tre query; sezioni nascoste mai lette; inglese solo se la sezione è completa), non direttamente dalle tabelle. Si scrivono solo con `PageAdminService` (validazione, Storico, `row_version`, tetto di 30 sezioni, controllo che la sezione sia della pagina). Le chiavi di pagina valide sono quelle di `PageAdminService::PAGE_KEYS` (= `Routes::PATHS` senza richiesta/appartamento); una nuova pagina fissa richiede una migrazione (`CHECK` su `pages` e `page_sections`). I modelli pubblici usano `$page` e `$pageTitle` dal controller; il testo lungo passa da `ContentText::blocks` e dal modello `_sections.php` (sempre `e()`). Mai usare le sezioni per la descrizione, Open Graph o JSON-LD. Un nuovo modulo che usa una foto deve entrare in `MediaService::usages()` (e avere la chiave esterna `RESTRICT`). `DatabaseTestCase::resetDatabase()` riporta le pagine al seme della migrazione.
