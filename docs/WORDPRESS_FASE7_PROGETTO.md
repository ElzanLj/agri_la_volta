# Fase WP 7 — progetto di dettaglio («Rifinitura e consegna»)

> Progetto di `wp-architect` del 2026-12-28 sul ramo `fase-wp-07-consegna` (da `b815931`). Verificato a campione da `wp-architect`:
> - `Plugin.php:76,157-177`: migrazioni e conversione partono al primo accesso di un amministratore; l'avviso di `:174` cita solo `wp lavolta migrate`.
> - `COMMANDS.md:437`, `PagesCommand.php:23`: le pagine si creano solo da WP-CLI.
> - Nessun `wp_privacy_personal_data_exporters` né `site_status_tests` su fuso o versione del database in `src/`.
> - `Surface.php:58,79-85` chiude la REST agli anonimi; nel container `wordpress`, `curl http://localhost:8081/wp-json/` dà `000` e `http://localhost/wp-json/` dà `401`.
> - `ClientAddress.php:17` usa solo `REMOTE_ADDR`; `remoteip-off.conf` è montato solo sul sito di prova.
> - `Headers.php:44-52`: `nocache_headers` + `DONOTCACHEPAGE` sui passi.
> - `UploadsHtaccess.php:20`: `Options -ExecCGI -Indexes`.
> - `MessageBuilder.php:52`, `MailTransportFactory.php:22`, `SmtpTransport.php:53,56`: nomi vecchi senza `LAVOLTA_`.
> - `request/apartments.php:43` chiama `_photo` senza `media`; `request/search.php:22` usa `form.required_all`.
> - `Migrator.php:25`: nome di lock fisso; `0001_schema.sql`: 41 vincoli `chk_…` senza prefisso.
> - `MediaService.php:232-242`: la rigenerazione tiene la stessa `file_key`.
> - `0002_seed.sql` scrive in `pages*`, letto da `ContentConverter`.
> - In `lavolta-core` 1,8 MB su 2,0 MB sono `tests/`; `.gitattributes` senza `export-ignore`.
> - WordPress 7.2, PHP 8.2.37 con WebP, `zip`, `intl` nel container.
>
> Controllato anche da me: nessun esportatore privacy in `src/`; SPEC §1 (riga 59) dice «GD o Imagick»; `DECISIONS.md:442` account = B.

## Novità emerse dal progetto

1. **Strumenti privacy di WordPress mai collegati** (decisione 13 = A, `DECISIONS.md:452`): `PersonalDataService` c'è, ma non ci sono esportatori né cancellatori, e `bin/privacy.php` non è stato portato. SPEC §32 «esportare e cancellare» non è soddisfatta.
2. **Senza WP-CLI il sito non si installa:** le 14 pagine nascono solo da `wp lavolta pages install`; senza pagine la conversione si ferma (`ContentConverter.php:86`).
3. **Promesse dell'architettura mancanti:** controllo della versione del database (`WORDPRESS_ARCHITETTURA.md:60`), avviso sul fuso di WordPress (`:71`), controllo di produzione (`WORDPRESS_FASE1_TEST.md:611`).
4. **Contraddizioni con la SPEC:** §1 «GD o Imagick», ma il plugin richiede GD (`ImageInspector.php:44`); §35 chiede un esempio di `wp-config`, ma c'è solo `.env.example`.
5. **REST in Salute del sito:** in Docker il loopback su 8081 non risponde, quindi il controllo fallisce anche per l'indirizzo. Non si apre la REST per farlo tornare verde.
6. **Account:** già deciso B (un solo amministratore, `DECISIONS.md:442`): qui solo conferma.

## 0. Cosa c'è già e cosa manca

**Già fatto:**
- **Accesso:** limite tentativi 5/15 min con riserva `$wpdb`; sessione 2 h / 12 h; riautenticazione; XML-RPC, password applicazioni, registrazione ed enumerazione spenti.
- **Pannello:** nonce dal solo POST, capability e origine su ogni azione.
- **Pubblico:**
  - intestazioni e CSP;
  - flusso mai in cache, provato con WP Super Cache;
  - SEO, hreflang, sitemap, 404, 503 con `db-error.php`.
- **Accessibilità automatica:** h1, landmark, label, errori collegati, id unici, bersagli 44 px, movimento ridotto, contrasto.
- **Prestazioni:** peso HTML, conteggio query, `<picture>` WebP + JPEG.
- **Email e operazioni:**
  - coda, `mail:send`, `bin/send-queued-mail.php` (rifiuta `php-cgi`);
  - Salute del sito su pagine, indirizzi, tema, drop-in, `.htaccess` foto, indicizzazione;
  - `wp lavolta doctor`.

**Manca:**
- **Privacy (SPEC §32):** esportatori, cancellatori e conservazione.
- **Installazione senza SSH:** pagine create e riparate dal pannello; messaggi che oggi citano solo WP-CLI (`SiteChecks.php:51,58`, `Plugin.php:174`).
- **Controlli di produzione in Salute del sito**, da `app/Support/ProductionCheck.php`:
  - versioni di PHP e del database, estensioni;
  - errori a video, `debug.log`;
  - `LAVOLTA_SECRET`, SMTP e cifratura, cron fermo;
  - fuso orario, HTTPS e HSTS, aggiornamenti automatici, indirizzo del visitatore.
- **Messaggi email con i nomi vecchi** delle costanti.
- **Pannello con PDO giù:** compare l'errore generico (`TODO.md:27`).
- **Pagina di manutenzione** (`.maintenance`).
- **Distribuzione:** esempio `wp-config`, pacchetto senza `tests/` e `storage/`, regole Nginx.
- **Documenti di consegna per WordPress:** README, installazione, operazioni, matrice di accettazione.
- **Ritocchi:** «Fotografia in arrivo» al passo 2; ZIP di plugin e temi; nessun test senza WebP o senza GD.
- **Prove manuali:** tastiera, telefono, lettore di schermo, zoom, Lighthouse, ripristino, installazione da zero.

## 1. Sicurezza

- **Revisione statica finale (C):**
  - «Sicurezza minima» di `AGENTS.md` su ogni file di `src/Wp`: `current_user_can('lavolta_manage')`, `verifyPost`, `wp_unslash`, `e()`/`esc_url`;
  - niente `$wpdb` nelle scritture sull'occupazione;
  - restano a guardia `ArchitectureGuardTest` e `WordPressBoundaryTest`.
- **Intestazioni:**
  - pubblico invariato;
  - sui passi del flusso anche `X-Accel-Expires: 0` e `X-LiteSpeed-Cache-Control: no-cache`;
  - HSTS solo con `LAVOLTA_HSTS_MAX_AGE` > 0 e HTTPS su tutto il dominio [titolare].
- **Permessi:**
  - file 644, cartelle 755, `wp-config.php` 600/640;
  - scrivibili solo `uploads` e `lavolta-storage`;
  - `lavolta-storage` mai raggiungibile dal web.
- **Account:** B confermata; nome utente diverso da «admin», password ≥ 12, email di recupero del titolare, nome pubblico diverso dal nome utente.
- **Aggiornamenti** (decisione A, `DECISIONS.md:447`):
  - minori del nucleo automatici, maggiori a mano ogni mese dopo una prova in Docker;
  - plugin di terzi automatici uno per uno;
  - `lavolta-core` e il tema via ZIP o FTP;
  - Salute del sito avvisa se gli aggiornamenti automatici sono spenti.
- **`wordpress/wp-config-lavolta.example.php`** (solo segnaposto):
  - `LAVOLTA_*`, `DISALLOW_FILE_EDIT`, `WP_ENVIRONMENT_TYPE='production'`;
  - `WP_DEBUG`/`WP_DEBUG_DISPLAY` false, `display_errors` 0, log in `lavolta-storage/logs/`;
  - `DISABLE_WP_CRON` true con le due righe di cron, `FORCE_SSL_ADMIN`.

## 2. Accessibilità

- **Automatica:** le suite esistenti, estese alle schermate nuove (pagina di manutenzione con `lang`, h1 e contrasto).
- **A mano** (`docs/MANUAL_CHECKLIST.md` riscritta per WordPress; «NOT RUN» finché non eseguita):
  1. solo tastiera su home, appartamento, passi 1–4, errori, ricevuta, 404;
  2. telefono a 320 px, in verticale e in orizzontale;
  3. zoom 200 % e 400 %;
  4. lettore di schermo (NVDA/TalkBack/VoiceOver già presenti);
  5. editor e «Sito › Foto» da tastiera;
  6. Lighthouse dei DevTools (axe solo con consenso, è un'estensione).

## 3. Prestazioni

- **Budget dei test:** HTML ≤ 20 KB + 1 KB per foto, nessuno script pubblico, un solo CSS versionato, conteggio delle query.
- **Misure a mano:** Lighthouse mobile (LCP, CLS, peso) su home, appartamento, passo 2; TTFB con `curl` sull'hosting.
- **`.htaccess` facoltativo:**
  - `mod_deflate`;
  - cache lunga per gli asset del tema;
  - `uploads/lavolta` 30 giorni **senza** `immutable`.
- **Connessioni al database:** due per richiesta; chiedere `max_user_connections` all'hosting.

## 4. Guida per l'hosting condiviso

Nuovi `docs/WORDPRESS_INSTALLAZIONE.md` e `docs/WORDPRESS_OPERAZIONI.md`.

**Requisiti:**
- PHP 8.2+ da riga di comando e web, con `pdo_mysql`, `gd` (WebP consigliato), `fileinfo`, `zip`, `openssl`, `mbstring`;
- MariaDB 10.6+ / MySQL 8.0.16+, database dedicato;
- Apache o LiteSpeed con `.htaccess` (con `Options` ammesso), oppure Nginx con le regole della guida;
- cron ogni 5 minuti, HTTPS;
- `max_user_connections` ≥ 10; 12M/13M/128M.

**Installazione senza SSH:**
1. WordPress, con un prefisso fisso.
2. Costanti dall'esempio.
3. ZIP del plugin (da `git archive`), poi attivazione: tabelle, cartelle, `.htaccess`, pagine.
4. Tema.
5. `db-error.php` (e `maintenance.php`) in `wp-content/` via FTP.
6. Primo accesso al pannello, poi Salute del sito.
7. Nome pubblico dell'amministratore.
8. Prova di fumo con `curl`:
   - 200 su `/`, `/en`, `/appartamenti`;
   - `no-store` sui passi;
   - 403/404 su `lavolta-storage`, cartelle interne del plugin, `uploads/lavolta/x.php`;
   - 200 su una variante `.jpg`;
   - 401 su `/wp-json/wp/v2/users`;
   - XML-RPC rifiutato.

**Esercizio:**
- **Cron:** due righe, PHP da riga di comando; Salute del sito avvisa per «coda ferma oltre 30 min» e «cron oltre 1 h fa».
- **SMTP:** `LAVOLTA_SMTP_*`, `tls` 587 o `ssl` 465; `none` è critico in produzione; nessuna modifica a MX, SPF, DKIM, DMARC.
- **Cache dell'hosting:** esclusione dei passi IT/EN. Prova: due caricamenti del passo 3 danno due `_form` diversi e nessun HIT.
- **Backup:**
  - cosa: database completo, `lavolta-storage/media` (i master non si ricostruiscono), `uploads/lavolta`, `wp-config.php` separato;
  - senza SSH: backup del pannello, oppure phpMyAdmin più FTP;
  - frequenza [titolare].
- **Ripristino:** database `utf8mb4_unicode_ci` con lo **stesso prefisso**, poi i file, poi primo accesso e Salute del sito.
- **Aggiornamenti:** ogni mese backup, aggiornamenti, Salute del sito, coda email, log; plugin La Volta via ZIP o FTP.

**Senza WP-CLI:**

| Operazione | Alternativa |
|---|---|
| `migrate` | primo accesso dell'amministratore |
| `pages install` | attivazione, aggiornamento, pulsante in Sito › Pagine |
| `rewrite flush` | automatico o *Permalink › Salva* |
| `content convert` | automatico |
| `mail:send` | `bin/send-queued-mail.php` |
| `doctor` | Salute del sito |
| privacy | *Strumenti › Esporta/Cancella dati personali* |
| `cron event run` | `php wp-cron.php` |
| `user update` | *Profilo* |

## 5. Matrice di accettazione (inizio fase 7)

Va riscritta in `docs/ACCEPTANCE_MATRIX.md` nel blocco C con gli esiti finali.

Legenda:
- **PASS:** test verde nella suite della fase 6 (HTTP 578 normale e casuale, plugin 1436).
- **DA FARE:** blocco della fase 7.
- **NOT RUN:** prova manuale non eseguita.
- **RISCHIO:** accettato dall'utente.

| # | Requisito | Dove si verifica | Stato |
|---|---|---|---|
| 1–2 | Nessun pagamento né dato carta | `ScopeTest` | PASS |
| 3 | Nessun account ospite | `ScopeTest`, `AdminAccessTest`, `NoSessionTest` | PASS |
| 4 | Richiesta mai «confermata» | `ScopeTest`, `EndToEndTest` | PASS |
| 5 | Solo l'admin conferma | `EndToEndTest`, `AdminAccessTest` | PASS |
| 6 | Nessuna sovrapposizione | `ConcurrencyTest` (11), `AvailabilityTest` | PASS (MariaDB; MySQL 8 NOT RUN) |
| 7 | Disponibilità ricontrollata | `RequestFlowTest`, `EndToEndTest` | PASS |
| 8 | Prezzo sul server | `PriceCalculator*Test`, `PublicRequestFlowTest` | PASS (listino [titolare]) |
| 9 | Tariffe senza codice | `PricingPageTest` | PASS |
| 10 | Adulti, bambini, animali | `PriceCalculatorTest`, `PricingIntegrationTest` | PASS |
| 11 | Prenotazioni esterne | `BookingsPageTest` | PASS |
| 12 | Cancellazione libera le date | `BookingsPageTest`, `BlocksCancellationTest` | PASS |
| 13 | Bozza di cancellazione | `AdminMailTest` | PASS |
| 14 | SMTP giù non perde la richiesta | `RequestFlowMailTest`, `MailResilienceTest` | PASS; consegna reale NOT RUN [titolare] |
| 15 | Admin protetta | `AdminAccessTest`, `AdminCsrfTest`, `AdminSessionTest`, `HardeningTest` | PASS |
| 16 | Storico | `OperationsPagesTest` | PASS |
| 17 | IT/EN | `PublicPagesTest`, `HreflangTest`, `FlowLanguageSwitchTest` | PASS; EN home [titolare] |
| 18 | Tastiera | `PublicSeoTest` + manuale | PARZIALE |
| 19 | Responsive | `PublicSeoTest` + telefono | PARZIALE |
| 20 | Immagini ottimizzate | `ImageSetTest`, `ExifStrippingHttpTest` | PASS; senza WebP DA FARE (B) |
| 21 | Foto dubbie segnalate | `MediaAdminTest`, `UploadEntrancesTest` | PASS; foto vere [titolare] |
| 22 | Pagina per appartamento | `PublicPagesTest`, `PublicSeoTest` | PASS |
| 23 | CSV | `AdminExportTest` | PASS |
| 24 | Hosting condiviso | prova di installazione (C) + hosting reale | DA FARE / NOT RUN |
| 25 | Nessun provider obbligatorio | `ArchitectureGuardTest` + controllo «niente Composer nel plugin» (A) | DA FARE |
| 26 | README e configurazione | (C) | DA FARE |
| 27 | Nessun servizio esterno toccato | dichiarazione | PASS |
| §1 | Requisiti, cron, cache | Salute del sito «Produzione» (A) | DA FARE |
| §19 | WhatsApp | `WhatsAppTest` | PASS (numero [titolare]) |
| §21 | URL, 404, redirect | `UrlRegressionTest`, `WordPressSurfaceTest` | PASS |
| §24 | Nessun tracker | `PublicPagesTest` | PASS |
| §27 | SEO | `PublicSeoTest`, `SeoEndpointsTest` | PASS |
| §28 | CSRF, cookie | `AdminCsrfTest`, `AdminSessionTest`; `Secure` in HTTPS NOT RUN | PASS |
| §28 | Limite di dimensione delle richieste | `post_max_size` | RISCHIO |
| §28 | `DISALLOW_FILE_EDIT`, aggiornamenti | Salute del sito (A), guida (C) | DA FARE |
| §29 | Antispam | `PublicAntispamTest` | PASS |
| §30 | Migrazioni, CHECK, FK | `MigratorTest`, `DataConstraintsTest`; testo «foto = allegati» | PASS / modifica SPEC in attesa |
| §32 | Consenso | `PublicRequestFlowTest` | PASS |
| §32 | Esportare e cancellare | strumenti privacy (B) | DA FARE |
| §32 | Conservazione | periodo [titolare] | DA DEFINIRE |
| §33 | Prestazioni | `PublicSeoTest`, Lighthouse | PASS / misura NOT RUN |
| §35 | Esempio di configurazione | (A) | DA FARE |
| §36 | Prove manuali | `MANUAL_CHECKLIST.md` | NOT RUN |
| §40 | Documenti di consegna | (C) | DA FARE |

## 6. Archivio del vecchio `app/`

Solo dopo l'approvazione esplicita dell'utente (vedi le risposte), in un commit separato.

- **Da archiviare:** `app/`, `templates/`, `public/`, `bin/`, `migrations/`, `tests/`, `content/`, `phpunit.xml` della radice.
- **Da tenere:**
  - `composer.json`, `composer.lock`, `vendor/`: servono a PHPUnit dei test del plugin;
  - `docker/php` e il servizio `web`;
  - `.env`, `docs/`, `prompts/`.
- **Prima:**
  1. annotare in `DECISIONS.md` l'ultimo commit del vecchio sito;
  2. creare il tag locale `sito-php-finale`, senza push;
  3. `grep` per verificare che `wordpress/` e `docker/` non leggano i percorsi archiviati.
- **Dopo:** la suite del plugin dà lo stesso numero di test; annotare in `COMMANDS.md` che il servizio `web` su 8080 non serve più il sito.
- **Non si tocca:** `legacy/`.

## 7. Test

**Mirati durante i blocchi** (`--filter`, mai due suite insieme):
- **A:**
  - `ProductionCheckTest`, `SiteHealthHttpTest`;
  - `PagesSelfInstallTest`;
  - `AdminDatabaseDownTest`;
  - `MailUnitTest` / `MailResilienceTest` (nomi `LAVOLTA_…`);
  - `UploadEntrancesTest` (ZIP solo all'amministratore);
  - `RequestFlowCacheTest` (intestazioni nuove);
  - `MaintenancePageTest`;
  - `ScopeTest` (dipendenze del plugin).
- **B:**
  - `PrivacyToolsTest`: esporta per email; il cancellatore anonimizza; `items_retained` per richieste in attesa e soggiorni in corso; nessun `DELETE`; Storico senza dati personali; rifiuto per i non amministratori;
  - `PrivacyCommandTest`;
  - `ImageSetTest` senza WebP;
  - `MediaUnitTest` senza GD;
  - passo 2 con la copertina e peso dell'HTML.
- **C:** `PackageTest`, cioè `git archive` senza `tests/`, `storage/`, `phpunit*.xml`, `.dev-*`.

**Prove in Docker (C):**
- **Ripristino:**
  1. dump di `agriturismo_wp_http_test` in una cartella temporanea, mai aperto;
  2. import in `agriturismo_wp_restore_test`;
  3. `CHECKSUM TABLE` identico su tutte le tabelle `wph_lavolta_*`;
  4. dump cancellato.
- **Installazione senza SSH:**
  - servizio `wordpress-install` su 127.0.0.1:8083, profilo `install`, con database e volume propri;
  - si eseguono i passi 1–8 del §4;
  - si porta il flusso fino alla ricevuta e si lancia `php bin/send-queued-mail.php`.

**Fine fase, una volta sola:**
1. suite HTTP in ordine normale (circa 40 minuti);
2. suite HTTP in ordine casuale (circa 40 minuti);
3. suite del plugin da root, in ordine casuale;
4. `php -l` sui file toccati;
5. `debug.log` vuoto;
6. `doctor` su 8081.

Se una suite fallisce: correzione, `--filter`, poi si rilancia solo la suite che ha fallito. Gli esiti vanno in `docs/WORDPRESS_FASE7_TEST.md`; niente PASS per ciò che non è stato eseguito.

## 8. Blocchi per `wp-builder`

### A — Installabilità e controlli di produzione

**Lavoro:**
- `Pages::install`:
  - in `Plugin::install()`;
  - in `upgrade()`, quando `Pages::check()` trova mancanze;
  - con il pulsante POST «Ripara le pagine» in `PagesOverviewPage`.
- Messaggi di `SiteChecks` e `Plugin.php:174` con l'alternativa senza WP-CLI.
- `Support/ProductionCheck` (senza WordPress) + `SiteChecks` «Produzione». Controlla:
  - PHP, estensioni, `SELECT VERSION()`;
  - errori a video, `debug.log` pubblico;
  - `LAVOLTA_ENV`, `LAVOLTA_SECRET` ≥ 32;
  - SMTP e cifratura, mittente, indirizzo del gestore;
  - coda ferma, ultimo cron;
  - fuso diverso da `LAVOLTA_TIMEZONE`;
  - HTTPS e HSTS, aggiornamenti spenti;
  - `REMOTE_ADDR` privato con intestazione di inoltro presente (solo la presenza, mai i valori).
- `ConsistencyChecker` in Salute del sito, leggero o asincrono.
- Pagine del plugin quando il PDO è giù.
- Messaggi delle email con i nomi `LAVOLTA_*`.
- Drop-in `maintenance.php` IT/EN.
- `UploadGate`: ZIP solo su `update.php?action=upload-plugin|upload-theme`, con capability.
- Intestazioni per i proxy sui passi del flusso.
- `wordpress/wp-config-lavolta.example.php`.
- `.gitattributes` con `export-ignore`.

**Verifica:** test A mirati; Salute del sito su 8081 senza errori critici nuovi oltre a quelli attesi in sviluppo; `debug.log` pulito.

### B — Privacy e ritocchi

**Lavoro:**
- `src/Wp/Privacy.php`: esportatore e cancellatore su `PersonalDataService`.
- `wp lavolta privacy export|anonymize|purge [--months=N] [--include-active] [--apply]`, in simulazione se manca `--apply`.
- Evento giornaliero di conservazione solo se è definita `LAVOLTA_DATA_RETENTION_MONTHS`.
- `wp_page_for_privacy_policy` uguale alla pagina IT.
- Copertina al passo 2.
- Agganci di test per i casi «senza WebP» e «senza GD».

**Verifica:** test B mirati; prova di *Strumenti › Esporta dati personali* su 8081 con una richiesta di prova.

### C — Consegna

**Lavoro:**
- Documenti nuovi: `WORDPRESS_INSTALLAZIONE.md` e `WORDPRESS_OPERAZIONI.md`, con le regole Nginx.
- README per WordPress.
- `ACCEPTANCE_MATRIX.md`, `MANUAL_CHECKLIST.md`, `DELIVERY_CHECKLIST.md`.
- Avviso «vecchio sito» nei documenti vecchi.
- Prova di ripristino e prova di installazione.
- Revisione di sicurezza statica.
- `PackageTest`.
- `WORDPRESS_FASE7_TEST.md`, `DECISIONS`, `SESSION_STATE`, `TODO`, `MISSING_DATA`.

**Verifica:** §7 «fine fase»; ogni comando della guida eseguito nella prova di installazione; matrice senza PASS non eseguiti.

## 9. Trappole

1. **Loopback in Docker:** non risponde; non si apre la REST per far passare il controllo.
2. **`WP_DEBUG_DISPLAY` acceso:** il 503 di cortesia esce come 200.
3. **`WP_DEBUG_LOG` true:** scrive `wp-content/debug.log`, che è leggibile dal web.
4. **`DISABLE_WP_CRON` senza la seconda riga:** niente aggiornamenti automatici, e gli ZIP privacy (con dati personali) restano in `uploads`.
5. **Cron con `php-cgi`:** lo script esce con codice 1.
6. **`Options` in `.htaccess`:** con un `AllowOverride` che non lo ammette, tutte le foto danno 500.
7. **Nginx ignora `.htaccess`:** `lavolta-storage` e le cartelle del plugin restano esposti.
8. **TLS terminato da un proxy:** `is_ssl()` è falso.
9. **Proxy davanti al server:** i limiti di accesso e del modulo diventano globali per tutti i visitatori.
10. **Due connessioni per richiesta** con un `max_user_connections` basso.
11. **MySQL < 8.0.16:** ignora i CHECK.
12. **MySQL 8:** i nomi `chk_…` sono unici per database, quindi niente seconda copia nello stesso database.
13. **`GET_LOCK('agri_la_volta_migrate')`:** vale per tutto il server.
14. **Immagine WordPress non fissata** e nucleo nel volume.
15. **Aggiornamenti maggiori:** possono cambiare `contentOnly`.
16. **Ripristino con prefisso diverso:** FK e codice non corrispondono più.
17. **`immutable` su `uploads/lavolta`:** la rigenerazione riusa gli stessi URL.
18. **Cloudflare o CDN:** problemi con `img-src 'self'`, script iniettati bloccati dalla CSP, cache di tutto l'HTML.
19. **Plugin di backup** che saltano `lavolta-storage`.
20. **`UploadGate`:** blocca gli ZIP solo dopo l'attivazione.
21. **`tests/` nel pacchetto:** script raggiungibili su Nginx.
22. **Tabelle `pages*`:** sono il seme delle installazioni nuove, non vanno tolte.
23. **Il database di sviluppo** non va mai in produzione.
24. **Esportazione privacy:** serve `zip` e l'SMTP.
25. **Il cancellatore** deve anonimizzare, mai cancellare (`DECISIONS.md:180`).
26. **HSTS:** irreversibile per la durata; serve prima HTTPS su `www` e senza.
27. **Configurazione del sito di prova:** non va mai copiata in produzione.
28. **Archivio:** `vendor/`, `composer.*`, `docker/php` e `web` servono ai test del plugin.

## 10. Decisioni proposte

| Data | Decisione | Alternative | Motivo | Impatto/file |
|---|---|---|---|---|
| 2026-12-28 | Pagine create e riparate all'attivazione, all'aggiornamento e da un pulsante | solo WP-CLI | SPEC §1: SSH solo «preferibilmente» | `Plugin`, `PagesOverviewPage` |
| 2026-12-28 | Controlli di produzione in Salute del sito, logica in `Support/ProductionCheck` | pagina propria; script | strumento standard, testabile | `SiteChecks` |
| 2026-12-28 | Privacy con gli strumenti di WordPress + `wp lavolta privacy`; il cancellatore anonimizza | solo comandi | decisione 13 = A, SPEC §32 | `Wp/Privacy` |
| 2026-12-28 | Conservazione automatica solo con `LAVOLTA_DATA_RETENTION_MONTHS` | periodo predefinito | decisione legale del titolare | `Wp/Privacy` |
| 2026-12-28 | ZIP di plugin e temi riaperti solo sulle schermate di caricamento, con capability | chiusi, solo FTP | aggiornare `lavolta-core` senza FTP | `UploadGate` |
| 2026-12-28 | `X-Accel-Expires: 0` e `X-LiteSpeed-Cache-Control: no-cache` sui passi | solo `no-store` | proxy che ignorano `no-store` | `Headers::flow` |
| 2026-12-28 | Indirizzo del visitatore: diagnosi + `mod_remoteip` dall'hosting | costante dei proxy fidati subito | le intestazioni si falsificano | `SiteChecks` |
| 2026-12-28 | Cron obbligatorio, avviso se la coda è ferma | ripiego su WP-Cron | la SPEC lo esclude | `SiteChecks` |
| 2026-12-28 | Drop-in `maintenance.php` IT/EN | pagina di WordPress | stesse intestazioni del 503 | `dropins/` |
| 2026-12-28 | Pacchetto con `git archive` + `export-ignore` | zip a mano | riproducibile | `.gitattributes` |
| 2026-12-28 | Tabelle `pages*` tenute | toglierle | seme delle installazioni nuove | — |
| 2026-12-28 | `import legacy --apply` non eseguito | eseguirlo su 8081 | i valori li verifica il titolare | `MISSING_DATA` |
| 2026-12-28 | `RateLimiter` invariato | contare solo i precedenti | caso raro, logica testata | — |

## 11. Domande

**Per l'utente** (consigliata in grassetto):
1. **Pagine senza WP-CLI:** **(a) attivazione + aggiornamento + pulsante**; (b) solo pulsante; (c) WP-CLI obbligatorio.
2. **Controlli:** **(a) Salute del sito**; (b) pagina «Sistema › Controlli».
3. **Privacy:** **(a) strumenti di WordPress + comando**; (b) solo comando.
4. **Conservazione:** **(a) evento solo con la costante**; (b) solo a mano.
5. **ZIP di plugin e temi:** **(a) riaperti solo per l'amministratore su quelle due schermate**; (b) chiusi.
6. **Cache:** **(a) intestazioni in più + prova sull'hosting**; (b) solo la prova.
7. **Indirizzo del visitatore:** **(a) diagnosi + `mod_remoteip`**; (b) `LAVOLTA_TRUSTED_PROXIES` ora.
8. **Hosting senza cron:** **(a) requisito + avviso**; (b) ripiego su WP-Cron.
9. **GD:** **(a) requisito GD + proposta di modifica SPEC §1** («GD o Imagick» → «GD (JPEG; WebP consigliato)», più `zip`); (b) supporto Imagick.
10. **Manutenzione:** **(a) drop-in proprio**; (b) pagina di WordPress.
11. **Prova di installazione:** **(a) servizio Docker `wordpress-install` su 8083**; (b) solo sull'hosting vero.
12. **Pacchetto:** **(a) `git archive`**; (b) a mano.
13. **Matrice:** **(a) riscrivere `ACCEPTANCE_MATRIX.md`**; (b) file nuovo.
14. **Guide:** **(a) due documenti nuovi, i vecchi con un avviso**; (b) riscrivere i vecchi.
15. **`import legacy --apply`:** **(a) non eseguirlo**; (b) eseguirlo su 8081.
16. **Modifica di SPEC §30** (serve il consenso): «Le pagine sono pagine WordPress. Le foto sono registrate in una tabella del plugin (descrizione IT/EN, provenienza, varianti) e caricate solo da Sito › Foto; ogni foto ha un allegato della libreria media come specchio (`media.attachment_id`).» (a) approvare; (b) lasciare il testo attuale.
17. **Archivio di `app/`:** **(a) `git rm` dei percorsi del §6 con tag locale, commit separato**; (b) spostarli in `archive/`; (c) lasciarli.
18. **Tabelle `pages*`:** **(a) tenerle**; (b) toglierle.
19. **Aggiornamenti maggiori del nucleo:** **(a) a mano ogni mese dopo una prova in Docker**; (b) tutti automatici.
20. **Account:** confermare B? (a) sì; (b) riaprire.
21. **Passo 2, «Fotografia in arrivo»:** **(a) mostrare la copertina**; (b) togliere la foto dal passo 2.
22. **Copertine 16:10 e galleria non ritagliata:** (a) va bene così; (b) galleria anch'essa 16:10.

**[titolare]** (non decise qui):
- **T1:** hosting e verifica dei requisiti.
- **T2:** credenziali SMTP, indirizzo del gestore, prova di consegna reale.
- **T3:** periodo di conservazione dei dati.
- **T4:** testi inglesi della home.
- **T5:** «Tutti i campi sono obbligatori» al passo 1.
- **T6:** backup (chi, dove, ogni quanto).
- **T7:** quando accendere HSTS.
- **T8:** prove manuali.
- **T9:** chi fa il controllo mensile.
- **T10:** testi di privacy e cookie, foto con provenienza, listino, recapiti (bloccano la messa in linea, non la fase).

### Risposte (2026-12-28)

Dal 2026-12-28 vale il via libero dell'utente: «accetto di base tutto quello che consiglia», confermato nella sessione principale. Sono quindi adottate le opzioni consigliate:
- **1–8, 10–15, 18, 19, 21:** opzione (a).
- **9:** (a) per il codice, che resta solo GD. La **modifica di SPEC §1 non è applicata**: SPEC si cambia solo con il consenso esplicito dell'utente, quindi resta una proposta aperta.
- **16:** aperta. Serve il consenso esplicito alla modifica di SPEC §30.
- **17:** aperta. L'archivio del vecchio sito toglie gran parte del repository e il §6 chiede l'approvazione esplicita; non si fa senza un ordine dell'utente.
- **20:** (a), B confermata.
- **22:** (a), va bene così. Nessuna raccomandazione era indicata; è la scelta che non cambia nulla.
- **T1–T10:** restano al titolare.
