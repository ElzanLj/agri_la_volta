# Stato corrente del progetto

> Questo file è la memoria operativa breve da aggiornare alla fine di ogni sessione sostanziale o prima di cambiare agente.

## Snapshot

- **Data aggiornamento:** 2026-10-10
- **Agente/strumento ultimo utilizzato:** Claude Code
- **Branch:** `fase-19-media-library`, partito da `fase-18-site-settings` (il 19 usa le impostazioni del 18). Strategia Git D1 = A: un ramo per fase, unito dall'utente a `main`. `main` contiene le fasi 14–17 e il prompt 22b (solo documenti): il ramo 18 (un commit sopra `main`) e il ramo 19 (lavoro non ancora committato) vanno uniti a `main` **in quest'ordine**. **Nessun push**: `origin/main` è indietro rispetto a `main` locale.
- **Commit di riferimento:** prompt 18 `d766fb9` (ramo `fase-18-site-settings`); `main` = `12c65ac` (prompt 22b); prompt 17 `d6048ed`, prompt 16 `48477d1`, prompt 15 `c424b28`, prompt 14 `c8aec3d`. **Il lavoro del prompt 19 è nel working tree del ramo `fase-19-media-library`, NON committato** (l'utente non l'ha ancora chiesto)
- **Fase corrente:** roadmap pre-release, **prompt 19** (libreria foto): **COMPLETATO nel working tree**; l'utente deve ancora eseguire il suo «Prova tu» (riepilogo della sessione e `prompts/19_MEDIA_LIBRARY.md`)
- **Prompt corrente:** `prompts/19_MEDIA_LIBRARY.md` (completato); prossimo: `prompts/20_APARTMENT_CONTENT.md` (foto, servizi e dettagli degli appartamenti: **prima di iniziare, domande [titolare] all'utente**). Il prompt `22b_ADMIN_VISUAL_IDENTITY.md` va eseguito dopo il 22 e prima del 23
- **Stato complessivo:** 1255 test PASS (ordine normale; vedi `TEST_REPORT` per l'ordine casuale); 23 criteri di accettazione PASS, 4 PARTIAL (18, 19, 20, 24), 0 FAIL (matrice non rivista dopo i prompt 15–19: se ne occupa il prompt 30). **Non pubblicato; nessun servizio esterno contattato; tutte le prove manuali e l'installazione su hosting reale sono NOT RUN**

## Obiettivo corrente

Concluso il prompt 19. Risposte dell'utente (2026-10-10, tre domande dell'agente): **consenso** all'immagine Docker (GD, exif, zip, limiti di upload); **riconferma** che la copia salvata è un master ridotto senza GPS e non l'originale; «consigliate» per D1–D7 (D1 B, D2 A, D3 A, D4 B, D5 B, D6 A, D7 A). Prove in `docs/TEST_REPORT.md`, scelte in `docs/DECISIONS.md` («Decisioni prompt 19»), controlli in `docs/SECURITY_REVIEW.md` («Libreria foto»):

- **Admin → Foto** (`/admin/foto`): caricamento, elenco con anteprime, modifica di descrizione e credito (blocco ottimistico), «Rigenera le versioni», eliminazione con pagina di conferma (una foto in uso non si elimina). Mostra spazio usato, `upload_max_filesize`, `post_max_size`, `memory_limit`, peso massimo e megapixel massimi.
- **Servizio unico** (`App\Media\*`, `MediaService`): controlli **prima di decodificare** (tipo dal contenuto, formati rifiutati con messaggio: HEIC, GIF, SVG, animati, CMYK, 16 bit, troncati; pixel contro la memoria disponibile), ricodifica con GD (nessun EXIF/GPS/codice), orientamento letto dai byte, trasparenza su bianco, master JPEG (lato lungo ≤ 2400 px) in `storage/media/`, varianti 480/800/1200/1600 WebP + JPEG in `public/media/<aa>/`, scrittura **tutto o niente** in una transazione, nomi casuali di 128 bit, quota (1500 MB, avviso all'80%), doppioni segnalati.
- **Migrazione `0010_media`** (tabella `media`; colonna `site_settings.media_quota_mb`, ora nel modulo Impostazioni); `ImageSet::pictureFromMedia()`; `ConsistencyChecker` esteso (file mancanti, orfani, cartelle di lavoro); `bin/optimize-images.php` usa lo stesso codice.
- **Limite del corpo:** 12 MB solo per `POST /admin/foto` (413 oltre, con il limite reale nel messaggio), 1 MB ovunque altrove; 30 caricamenti/ora per indirizzo.
- **Docker (solo sviluppo):** `docker/php/Dockerfile` con GD (JPEG/PNG/WebP), exif, zip e `uploads.ini`; il container è stato ricostruito.
- **Prova D4:** 6 foto del legacy (ricavate dalla cronologia Git, `ae3129e^`) caricate **solo nel database locale** con credito «LEGACY – NON PUBBLICARE» (foto n. 1–6; una è un iPhone 4032×3024 con EXIF, risultata dritta e senza metadati). **Da svuotare prima di qualsiasi rilascio.**
- Guardiani aggiornati (`ScopeTest`, `AdminAccessTest::REVIEWED_ADMIN_ROUTES`, `ArchitectureGuardTest`, `DatabaseTestCase`), `THREAT_MODEL` U10–U14, `CAMPI_CONTENUTI` correzione 16, prove di sensibilità rilevate (vedi `TEST_REPORT`).

Per le attività del titolare, il passo successivo dipende da lui: contenuti e dati (`docs/MISSING_DATA.md`), foto vere con provenienza verificata, autorizzazioni (`docs/RELEASE_GUIDE.md` §2), scelta dell'hosting (con GD+JPEG/WebP e `fileinfo`), prove manuali (`docs/MANUAL_CHECKLIST.md`). Il dominio canonico è `https://www.agriturismolavolta.com`.

## Ultimo lavoro completato

- Prompt 19 (working tree del ramo `fase-19-media-library`): vedi «Obiettivo corrente».
- Prompt 18 (commit `d766fb9`, ramo `fase-18-site-settings`): impostazioni del sito (`site_settings`, Admin → Impostazioni, cache `storage/cache/settings.php`, pagina 503, blocco ottimistico `RowVersion`).
- Prompt 22b (commit `12c65ac`, su `main`): nuovo prompt per l'identità visiva dell'admin e bozze grafiche in `docs/mockup-admin-grafica/` (solo documenti).
- Prompt 17 (commit `d6048ed`): account admin gestibile senza SSH.
- Prompt 16 (commit `48477d1`): `docs/CMS_DESIGN.md`, `docs/THREAT_MODEL.md`, `docs/CAMPI_CONTENUTI.md` approvato (solo documenti).
- Prompt 15 (commit `c424b28`) e 14 (commit `c8aec3d`): correzioni dell'esistente; roadmap, guardrail e audit dei contenuti.

## Azioni e funzioni: verificate e incomplete

- **Verificate:** vedi `docs/ACCEPTANCE_MATRIX.md`, `docs/FINAL_REVIEW.md`, `docs/TEST_REPORT.md` (sezione Prompt 19).
- **Incomplete/non verificabili ora:** prove manuali (tastiera, screen reader, mobile, desktop, zoom), installazione su hosting reale, DNS, consegna email reale, HTTPS reale, comportamento dei `.htaccess` (redirect, pagina di manutenzione, negazione, `public/media/.htaccess`) su server che li limitano, MySQL 8, PHP-FPM/LiteSpeed reali, strumenti esterni (Lighthouse, axe, ZAP), foto reali e verificate, contenuti e dati del titolare. Nuovo per il 19: caricamento di foto su un hosting reale (`memory_limit`, GD/WebP, permessi di `storage/media/` e `public/media/`); le foto **non sono ancora collegate** a pagine o appartamenti (prompt 20–21).

## Working tree / modifiche locali da preservare

- **Il prompt 19 è tutto nel working tree, non committato**, sul ramo `fase-19-media-library`. Nuovi: `migrations/0010_media.sql` (+ riga in `CHECKSUMS`), `app/Media/{MediaException,MediaPaths,MediaLimits,ImageInspector,ImageProcessor,ExifOrientation}.php`, `app/Service/MediaService.php`, `app/Http/Controllers/Admin/MediaController.php`, `templates/admin/media/{index,edit,delete}.php`, `public/media/{.htaccess,.gitkeep}`, `storage/media/{.htaccess,.gitkeep}`, `docker/php/uploads.ini`, test (`Unit/MediaUnitTest`, `Integration/MediaServiceTest`, `Integration/OptimizeImagesCommandTest`, `Http/MediaAdminTest`, `Support/ImageFixtures`). Modificati: `docker/php/Dockerfile`, `ImageSet`, `ConsistencyChecker`, `Request` (`file()`), `View::error` (messaggio opzionale), `public/index.php` (limite del corpo per la sola rotta di upload), `public/.htaccess` (12 MB), `bin/optimize-images.php`, rotte e menu admin, `SiteSettings`/`SiteSettingsService`/modulo Impostazioni (spazio per le foto), `ErrorMessages`, `.gitignore`, test guardiani e di supporto (`DatabaseTestCase`, `HttpTestCase`, `TestServer`, `HttpClient::postMultipart`) e documenti.
- `vendor/` e `.phpunit.cache/` locali, `storage/mail/`, `storage/cache/settings.php`, **`storage/media/*.jpg` e `public/media/<aa>/*` (6 foto di prova D4)** (ignorati da Git). Il `.env` locale usa `MAIL_TRANSPORT=log`; i recapiti `PUBLIC_*` e `WHATSAPP_NUMBER` locali sono vuoti. Le migrazioni `0006`–`0010` sono già applicate al database di sviluppo e a quello di test.
- Password admin locale impostata dall'utente: **le prove sono su un database di test separato e non l'hanno toccata**. I container Docker sono in esecuzione (ricostruiti in questa sessione). La cartella locale `legacy/` non tracciata ha solo cartelle vuote (le foto sono nella cronologia Git); `legacy/src/EmailStatus/.env` non è stato aperto.

## Test/comandi più recenti

`docker compose exec -u www-data web composer test` → **1255 test, 13213 asserzioni, PASS** (12 min 27 s). Baseline di inizio fase: i 1126 test del prompt 18 (PASS). Dettagli in `docs/TEST_REPORT.md` (sezione Prompt 19). Ultima migrazione: `0010_media`. **Eseguire i comandi nel container con `-u www-data`** (altrimenti si creano file di `root` che Apache non può scrivere e PHPUnit non riesce a salvare la sua cache). Dopo un aggiornamento del repository che cambia `docker/`: `docker compose build web && docker compose up -d`.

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

1. L'utente esegue il «Prova tu» del prompt 19 (riepilogo della sessione), decide se fare il commit sul ramo `fase-19-media-library`, se unire i rami 18 e 19 a `main` e se e quando fare `git push` (nessun commit, push o deploy senza una sua frase esplicita).
2. Poi `prompts/20_APARTMENT_CONTENT.md` (foto, servizi e dettagli degli appartamenti), in un nuovo ramo `fase-20-…` (partendo dal ramo 19 se non è ancora in `main`). **Prima di modificare**: le domande [titolare] vanno all'utente. Leggere prima `docs/CMS_DESIGN.md` §3.3–3.5 e le tabelle Appartamenti e Servizi di `CAMPI_CONTENUTI.md`; riempire `MediaService::usages()` e usare il blocco ottimistico `RowVersion` (vedi `docs/TODO.md`). La prossima migrazione libera è la `0011`.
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
