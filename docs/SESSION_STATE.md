# Stato corrente del progetto

> Questo file è la memoria operativa breve da aggiornare alla fine di ogni sessione sostanziale o prima di cambiare agente.

## Snapshot

- **Data aggiornamento:** 2026-10-10
- **Agente/strumento ultimo utilizzato:** Claude Code
- **Branch:** `fase-18-site-settings` (partito da `main`; strategia Git D1 = A: un ramo per fase, unito dall'utente a `main`). `main` contiene le fasi 14–17 e il prompt 22b (solo documenti) ed è indietro rispetto al ramo corrente di tutto il lavoro del prompt 18. **Nessun push**: `origin/main` è indietro rispetto a `main` locale. Il prossimo ramo di fase parte da `main` (o dal ramo 18 se l'utente lo unisce prima).
- **Commit di riferimento:** `main` = `12c65ac` (prompt 22b); prompt 17 `d6048ed`, prompt 16 `48477d1`, prompt 15 `c424b28`, prompt 14 `c8aec3d`. **Il lavoro del prompt 18 è nel working tree del ramo `fase-18-site-settings`, NON committato** (l'utente non ha chiesto il commit)
- **Fase corrente:** roadmap pre-release, **prompt 18** (impostazioni del sito): **COMPLETATO nel working tree**; l'utente deve ancora eseguire il suo «Prova tu» (in fondo al riepilogo della sessione e in `prompts/18_SITE_SETTINGS.md`)
- **Prompt corrente:** `prompts/18_SITE_SETTINGS.md` (completato); prossimo: `prompts/19_MEDIA_LIBRARY.md` (**prima di iniziare: consenso dell'utente per l'immagine Docker e riconferma del «master» delle foto**, vedi `docs/TODO.md`). Il prompt `22b_ADMIN_VISUAL_IDENTITY.md` va eseguito dopo il 22 e prima del 23
- **Stato complessivo:** 1126 test PASS (ordine normale; vedi `TEST_REPORT` per l'ordine casuale); 23 criteri di accettazione PASS, 4 PARTIAL (18, 19, 20, 24), 0 FAIL (matrice non rivista dopo i prompt 15–18: se ne occupa il prompt 30). **Non pubblicato; nessun servizio esterno contattato; tutte le prove manuali e l'installazione su hosting reale sono NOT RUN**

## Obiettivo corrente

Concluso il prompt 18. Risposte dell'utente (2026-10-10, scelta «Sì, consigliate per tutte» alla domanda dell'agente): D1 B, D2 A, D3 A, D4 A, D5 A, D6 A, D7 A, D8 A, D9 A. Cosa è stato fatto, con prove in `docs/TEST_REPORT.md` e scelte in `docs/DECISIONS.md` («Decisioni prompt 18»):

- **Tabella `site_settings`** (migrazione **`0009`**, una riga, tutti i campi vuoti, `CHECK` sugli stati impossibili) e pagina **Admin → Impostazioni** (`/admin/impostazioni`): telefono fisso e cellulare, email, indirizzo, WhatsApp, orari del telefono IT/EN, ragione sociale / P.IVA (con cifra di controllo) / REA, link (Maps, TripAdvisor, Google, Instagram, Facebook), avviso globale, orari e regole comuni agli appartamenti. Ogni campo ha il limite e la frase «se lo lasci vuoto…»; errori accanto al campo con i valori conservati; Storico con valori vecchi e nuovi.
- **Sito pubblico:** piè di pagina e Contatti con tutti i dettagli compilati (nulla se vuoti); JSON-LD dalle impostazioni; avviso in cima a tutte le pagine (`role="region"`, data di fine controllata a ogni richiesta, solo nella lingua con testo); pagina appartamento con orari e regole comuni (il campo dell'appartamento vince, campo per campo); firma di conferma, rifiuto e bozza di cancellazione dalle impostazioni.
- **`Contacts`:** database prima, `.env` (`PUBLIC_*`, `WHATSAPP_NUMBER`) come riserva per i campi vuoti.
- **Cache `storage/cache/settings.php`** (JSON dopo `<?php exit; ?>`, letta come testo, scrittura atomica) e **pagina 503** (`Retry-After`, `noindex`, contatti dalla cache) quando il database non risponde; solo gli errori di connessione temporanei diventano 503.
- **Blocco ottimistico riusabile** (`RowVersion`, `row_version_field()`, `StaleVersionException` → 409): lo useranno i prompt 20, 21, 23.
- Guardiani aggiornati (`ScopeTest`, `AdminAccessTest::REVIEWED_ADMIN_ROUTES`, `ArchitectureGuardTest`, `DatabaseTestCase::resetDatabase()`), `THREAT_MODEL` con le righe C6–C9, `CAMPI_CONTENUTI` correzione 15, 8 prove di sensibilità rilevate.

Per le attività del titolare, il passo successivo dipende da lui: contenuti e dati (`docs/MISSING_DATA.md`, ora si inseriscono in Admin → Impostazioni), autorizzazioni (`docs/RELEASE_GUIDE.md` §2), scelta dell'hosting, prove manuali (`docs/MANUAL_CHECKLIST.md`). Il dominio canonico è `https://www.agriturismolavolta.com`.

## Ultimo lavoro completato

- Prompt 18 (working tree del ramo `fase-18-site-settings`): vedi «Obiettivo corrente».
- Prompt 22b (commit `12c65ac`, su `main`): nuovo prompt per l'identità visiva dell'admin e bozze grafiche in `docs/mockup-admin-grafica/` (solo documenti).
- Prompt 17 (commit `d6048ed`): account admin gestibile senza SSH (cambio password, «Esci da tutti», `ReauthGuard`, `--print-sql`).
- Prompt 16 (commit `48477d1`): `docs/CMS_DESIGN.md`, `docs/THREAT_MODEL.md`, `docs/CAMPI_CONTENUTI.md` approvato (solo documenti).
- Prompt 15 (commit `c424b28`): Storico senza testo libero, rifiuto con conferma, invio idempotente, rate limit, host canonico, migrazioni sicure, coerenza dei dati, guardiani architetturali.
- Prompt 14 (commit `c8aec3d`): roadmap sincronizzata, guardrail in `AGENTS.md`, finding della review, inventario dei contenuti.

## Azioni e funzioni: verificate e incomplete

- **Verificate:** vedi `docs/ACCEPTANCE_MATRIX.md`, `docs/FINAL_REVIEW.md`, `docs/TEST_REPORT.md` (sezione Prompt 18).
- **Incomplete/non verificabili ora:** prove manuali (tastiera, screen reader, mobile, desktop, zoom), installazione su hosting reale, DNS, consegna email reale, HTTPS reale, comportamento dei `.htaccess` (redirect, pagina di manutenzione, negazione) su server che li limitano, MySQL 8, PHP-FPM/LiteSpeed reali, strumenti esterni (Lighthouse, axe, ZAP), foto reali, contenuti e dati del titolare. Nuovo per il 18: la pagina 503 e la scrittura della cache su un hosting reale (permessi di `storage/cache/`).

## Working tree / modifiche locali da preservare

- **Il prompt 18 è tutto nel working tree, non committato**, sul ramo `fase-18-site-settings`. Nuovi: `migrations/0009_site_settings.sql` (+ riga in `CHECKSUMS`), `app/Site/{SiteSettings,SettingsCache}.php`, `app/Service/SiteSettingsService.php`, `app/Database/RowVersion.php`, `app/Domain/StaleVersionException.php`, `app/Support/{SafeUrl,VatNumber}.php`, `app/Http/Controllers/Admin/SettingsController.php`, `templates/admin/settings/index.php`, `templates/public/unavailable.php`, `storage/cache/.gitkeep`, tre file di test (`Unit/SiteSettingsUnitTest`, `Integration/SiteSettingsServiceTest`, `Integration/SiteSettingsMailTest`, `Http/SiteSettingsTest`). Modificati: `Contacts`, `layout.php`, `contact.php`, `apartment.php`, `MessageBuilder`, `CancellationDraft`, `EmailController`, `Connection`, `View`, `public/index.php`, rotte e menu admin, `ErrorMessages`, `helpers.php`, `content/{it,en}.php`, `site.css`, `.gitignore`, `.env.example`, test guardiani e documenti.
- `vendor/` e `.phpunit.cache/` locali, `storage/mail/` per `MAIL_TRANSPORT=log` e `storage/cache/settings.php` (ignorati da Git). Il `.env` locale usa `MAIL_TRANSPORT=log`; i recapiti `PUBLIC_*` e `WHATSAPP_NUMBER` locali sono vuoti.
- `.env` locale con password DB casuali di sviluppo (ignorato). Le migrazioni `0006`–`0009` sono già applicate al database di sviluppo e a quello di test.
- Password admin locale impostata dall'utente: **le prove sono su un database di test separato e non l'hanno toccata**. I container Docker sono in esecuzione (Docker Desktop è stato avviato in questa sessione). C'è una cartella locale `legacy/` non tracciata, mai aperta.

## Test/comandi più recenti

`docker compose exec -u www-data web composer test` → **1126 test, 12241 asserzioni, PASS** (10 min 34 s: unit 468, integration 384, http 260, concurrency 14). Baseline di inizio fase: 1005 test con 1 FAIL intermittente non legato (deadlock in `ConcurrencyTest::testManyParallelAttemptsNeverLetMoreThanTheLimitThrough`, che da solo passa). Dettagli in `docs/TEST_REPORT.md` (sezione Prompt 18). Ultima migrazione: `0009_site_settings`. **Eseguire i comandi nel container con `-u www-data`** (altrimenti si creano file di `root` che Apache non può scrivere e PHPUnit non riesce a salvare la sua cache).

## Blocchi aperti

1. Hosting di produzione non scelto (requisiti minimi in `docs/COMMANDS.md`; per le email servono la cartella `vendor/` caricata e, se possibile, PHP-FPM e cron; con proxy inverso verificare che `REMOTE_ADDR` sia l'IP del cliente per il rate limit: scelta D4 = A, `TRUSTED_PROXIES` non introdotta). Nuovo: `storage/cache/` deve essere scrivibile dal server web.
2. **Credenziali SMTP reali non fornite**: finché mancano, le email restano in coda e la consegna reale non è verificata.
3. Dati mancanti: vedi `docs/MISSING_DATA.md` (listino, foto, testi, recapiti e dati aziendali da inserire in Admin → Impostazioni, `APP_SECRET`, paesi degli ospiti, estensioni PHP dell'hosting).
4. Decisione P4 (`legacy/`): aperta, da chiudere nel prompt 28 (i file tracciati sono già stati rimossi il 2026-10-06). Nel repository esiste ancora una cartella locale `legacy/` non tracciata, che non è stata aperta.
5. Finding della review con parte residua in altre fasi: `docs/TODO.md`, sezione "Finding della review 2026-10-07" (voci `[~]`).
6. Deadlock intermittente nel test di concorrenza del rate limit (vedi `TODO`): da indagare nel prompt 28.

## Decisioni da non reinterpretare

Vedi `docs/DECISIONS.md`: P1–P7 approvate; decisioni Fase 1, 1b, 2A, 2B, 3, 4, 5, 6, 7, review finale e prompt 14–18 registrate (locking, tetti tecnici, tariffa per appartamento/notte, soggiorno minimo dalla data di arrivo, listino mancante = "prezzo da confermare", outbox email, token firmato senza sessione, passi separati, segnaposto per le foto, dati solo dal DB, impostazioni nel DB con riserva `.env`, 503 solo per errori di connessione temporanei).

## Prossimo passo esatto

1. L'utente esegue il «Prova tu» del prompt 18 (riepilogo della sessione), decide se fare il commit sul ramo `fase-18-site-settings`, se unirlo a `main` e se e quando fare `git push` (nessun commit, push o deploy senza una sua frase esplicita).
2. Poi `prompts/19_MEDIA_LIBRARY.md` (libreria foto), in un nuovo ramo `fase-19-media-library`. **Prima di modificare**: le domande D1–D5+ vanno all'utente; chiedere il consenso a modificare l'immagine Docker di sviluppo (GD con jpeg/webp, exif, zip, limiti di upload) e riconfermare che la copia delle foto è un master senza metadati (`docs/TODO.md`, `docs/MISSING_DATA.md`). Leggere prima `docs/CMS_DESIGN.md` §3.3, §9, §11 e la tabella Foto di `CAMPI_CONTENUTI.md`. La prossima migrazione libera è la `0010`.
3. Promemoria per il prompt 26 (eccezione ad `AGENTS.md` per l'SMTP): `docs/TODO.md`.
4. Le attività del titolare (contenuti, autorizzazioni, hosting) restano indicate in `docs/TODO.md` e `docs/RELEASE_GUIDE.md`.

## Note per il prossimo agente

- Non leggere né stampare `legacy/src/EmailStatus/.env` (credenziale revocata, file locale non tracciato). Non contattare Firebase.
- Il legacy è solo riferimento per contenuti/stile; **nessun testo o foto legacy è stato riusato** in Fase 5 senza verifica. Non reintrodurre Firebase, login o pagamenti. I prezzi nel codice legacy non sono dati validi.
- Migrazioni: un file nuovo per ogni modifica di schema, mai modificare `0001`/`0002` già applicate (né le successive: vedi `CHECKSUMS`).
- Admin: ogni nuovo form usa `csrf_field()` + `Csrf::isValid()`; ogni nuova rotta `/admin/...` va in `app/routes_admin.php` (eredita le guardie); le modifiche sono solo POST; i GET non scrivono.
- **Sito pubblico:** niente sessioni né cookie per i visitatori (la cookie policy lo afferma): i moduli usano `FormToken`, non `Csrf`. Ogni nuova pagina si aggiunge in `Routes::PATHS` (IT + EN) e in `app/routes.php`; i testi in **entrambi** `content/it.php` e `content/en.php` (un test verifica chiavi e segnaposto); output sempre con `e()`; nessun dato inventato: se un campo è vuoto si omette.
- Ogni scrittura che cambia l'occupazione deve passare da `BookingService`: mai scrivere direttamente in `bookings` o `availability_blocks`. Il flusso pubblico usa `previewRequest` per mostrare e `createRequest` per salvare: non duplicare mai la logica di prezzo o validazione nei controller.
- Eseguire `composer test` (almeno `unit` e `integration`) prima di ogni modifica a `app/Service`, `app/Repository` o `app/Domain`; la suite `concurrency` quando si tocca il locking.
- Non inserire mai prezzi reali o inventati nel codice, nelle migrazioni o nei test: il listino lo inserisce il titolare dall'admin. I test usano `tests/Support/PricingFixtures.php` (etichette `[TEST]`) e le date dei test pubblici sono relative a oggi (`PublicSiteTestCase::stay`).
- Il prezzo è sempre calcolato lato server; mai fidarsi di importi, stato o lingua ricevuti dal browser.
- Il database di test viene ripristinato da `DatabaseTestCase::resetDatabase()`: se si aggiungono tabelle o campi modificabili dall'admin, aggiornarlo (include ora `site_settings` e la cancellazione della cache `storage/cache/settings.php`).
- Lo stato (richiesta, conferma, prenotazione) non deve mai dipendere da SMTP né dalla coda: l'email si accoda con `queueMail` dentro la transazione (errori contenuti) e si invia solo dall'hook dopo il commit. Mai inviare dentro una transazione. Nuove email: tipo in migrazione (CHECK di `email_outbox.type`), in `MessageBuilder` e un test.
- Non salvare mai testi di errore del server o indirizzi nei log o in `error_message`: passare da `ErrorSanitizer`. Per provare l'SMTP usare `FakeSmtpServer`; i test HTTP usano `MAIL_TRANSPORT=log` su cartella temporanea e un `APP_SECRET` di prova (`TestServer::APP_SECRET`).
- **Migrazioni (prompt 15):** per ogni modifica di schema un file nuovo `NNNN_nome.sql` col numero successivo e poi `php bin/migration-checksums.php` (aggiunge la riga a `migrations/CHECKSUMS`; un test fallisce se manca o se un file rilasciato cambia). Mai modificare `0001`–`0009`. Un'istruzione termina con `;` fuori da testo e commenti. Se una migrazione deve controllare i dati prima, si aggiunge in `MigrationPreconditions`.
- **Testi inseriti dall'utente:** passano da `Request::input()` / `query()`, che tolgono i caratteri invisibili; per le password si usa `rawInput()`.
- **Rate limit:** `RateLimiter::attempt()` registra e poi conta; non tornare a "conta poi registra". Il client è sempre `REMOTE_ADDR`.
- **Storico:** mai testo libero personale (motivi, note): solo `*_present`. Una nuova rotta admin va aggiunta anche a `AdminAccessTest::REVIEWED_ADMIN_ROUTES`; un nuovo `<?=` nei template deve usare `e()` (o essere rivisto in `ArchitectureGuardTest`).
- **Rifiuto di una richiesta:** passa dalla pagina di conferma; i test che rifiutano con un POST diretto devono inviare `conferma=1`.
- **Test HTTP con `APP_URL` diverso dall'indirizzo del server di prova:** le GET verso un altro host sono reindirizzate (301); inviare l'header `Host` del sito.
- **Token del modulo pubblico:** contiene l'ora in secondi; due pagine caricate nello stesso secondo hanno lo stesso token (e quindi, con gli stessi dati, sono lo stesso invio).
- **Account e conferma della password (prompt 17):** per un'azione delicata, nel controller admin: `if ($redirect = $this->needsReauth('/admin/pagina-del-modulo')) { return $redirect; }` (vedi `docs/COMMANDS.md`, «Amministratore»). Le password si leggono con `Request::rawInput()` e non entrano mai in Storico, log, messaggi o test di scansione. Le sessioni portano `sv` (versione) e `pwfp` (impronta della password): dopo un cambio si chiama `AdminAuth::refreshCurrentSession()`.
- **Un test che cambia la password dell'admin** deve ripartire da `HttpTestCase::setUp()` (riscrive l'account); `AccountTest` è l'esempio.
- **Impostazioni del sito (prompt 18):** i dettagli pubblici si leggono con `SiteSettings::current()` (cache → database → vuoto) e `Contacts::current()` (impostazioni, poi `.env`); mai con `Config` direttamente. Un nuovo campo pubblico: colonna in una nuova migrazione, voce in `SiteSettings::FIELDS` (finisce anche nella cache: solo dati pubblici), regola in `SiteSettingsService::validate`, riga in `CAMPI_CONTENUTI.md`. Dopo una modifica diretta al database in un test, `SettingsCache::delete()` e `SiteSettings::forget()` (lo fa `resetDatabase()`). La cache è un file di dati letto come testo: **mai** `include`. Un modulo admin che modifica una riga con `row_version` usa `RowVersion::update()` + `row_version_field()` e risponde 409 alla `StaleVersionException` (esempio: `SettingsController`). Solo gli errori di connessione temporanei (`Connection::isUnavailable`) diventano la pagina 503.
- **Le prove sul server di prova con database spento** si fanno con `TestServer::start(['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1'])`; per l'admin occorre il cookie di sessione di un admin già collegato (`$client->cookies = $loggedIn->cookies`), perché un anonimo non tocca il database.
