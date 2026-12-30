# Comandi verificati del progetto

> **Vecchio sito.** Questo documento riguarda la prima versione PHP (cartelle `app/`, `public/`, …), che non va pubblicata. Per il sito WordPress: `docs/WORDPRESS_INSTALLAZIONE.md` e `docs/WORDPRESS_OPERAZIONI.md`. In questo file restano validi i comandi delle sezioni WordPress.

Per l'installazione su hosting, il database, l'amministratore, i backup e la manutenzione vedi `docs/INSTALL_SHARED_HOSTING.md` e `docs/OPERATIONS.md`; per l'architettura `docs/ARCHITECTURE.md`.

> Inserire solo comandi realmente presenti o verificati nel repository.

## Ambiente rilevato

Verificato il 2026-10-05.

- OS/runtime host: Windows 11 Pro, Git Bash / PowerShell
- Docker: Docker Compose v5.4.0
- PHP: 8.2.34 nel container `web` (`docker/php/Dockerfile`: `php:8.2-apache` + `pdo_mysql`, `mod_rewrite`, `mod_headers`). PHP non installato sull'host.
- Composer: 2.10.3 nel container `web`, solo per PHPUnit (sviluppo); l'applicazione usa un autoloader interno e la produzione non richiede Composer
- MySQL/MariaDB: MariaDB 10.11 nel container `db`

## Requisiti minimi produzione

- PHP **8.1+** con estensione `pdo_mysql` (il codice usa proprietà `readonly` e il tipo di ritorno `never`).
- MySQL 5.7+ / 8.0 oppure MariaDB 10.3+, motore InnoDB, `utf8mb4`.
  - I vincoli `CHECK` sono applicati da MariaDB 10.2+ e MySQL 8.0.16+; MySQL 5.7 li ignora (l'applicazione valida comunque i dati).
- Apache con `mod_rewrite` e `.htaccess` abilitati (`AllowOverride All`).

## Sviluppo locale (Docker, solo sviluppo)

Prima volta:

```bash
cp .env.example .env
# Impostare in .env: APP_ENV=development, APP_DEBUG=true, DB_HOST=db,
# DB_PASSWORD e DB_ROOT_PASSWORD (valori a scelta, solo locali).
docker compose up -d --build
docker compose exec web php bin/migrate.php
docker compose exec web php bin/create-admin.php admin   # chiede la password due volte
```

Sito: http://localhost:8080 · Admin: http://localhost:8080/admin

Il container `web` usa la **root del repository** come document root, così in sviluppo si verifica anche il fallback `.htaccess` per hosting senza document root configurabile.

Comandi utili:

```bash
docker compose ps
docker compose exec web php bin/migrate.php --status
docker compose exec db sh -c 'mariadb -uagriturismo -p"$MARIADB_PASSWORD" agriturismo'
docker compose down            # ferma i container; i dati restano nel volume db_data
```

`docker compose down -v` **cancella** il database locale (volume `db_data`).

### Permessi dei file creati nel container (solo sviluppo)

`docker compose exec web ...` esegue i comandi come **root**, mentre Apache usa `www-data`. Se un comando o un test crea per primo il file di log del giorno (`storage/logs/app-AAAA-MM-GG.log`) o una sessione, il file resta di root e Apache non può più scriverci. Il sito non si rompe più (il `Logger` ripiega su `error_log`), ma il log del giorno non viene scritto. Per rimediare:

```bash
docker compose exec web chown -R www-data:www-data storage
```

Per evitarlo, lancia i comandi come `www-data`: `docker compose exec -u www-data web php bin/migrate.php`.

## Database / migrazioni

```bash
php bin/migrate.php            # applica le migrazioni mancanti, in ordine
php bin/migrate.php --status   # [x] applicata / [ ] da applicare
```

- File in `migrations/NNNN_descrizione.sql`, applicati una sola volta (tabella `schema_migrations`).
- Ogni file termina con `INSERT IGNORE INTO schema_migrations ...`: su hosting senza riga di comando si possono importare i file **in ordine** da phpMyAdmin e `bin/migrate.php` li riconoscerà come già applicati.
- Le migrazioni sono **solo in avanti**: MySQL/MariaDB confermano le istruzioni DDL una per una, quindi non esiste rollback automatico.

### Formato e protezioni delle migrazioni

- Contano solo i file `NNNN_nome.sql` (quattro cifre, nome in minuscolo con `a-z`, cifre e `_`), con numeri consecutivi. Qualsiasi altro file in `migrations/` viene ignorato (e un test segnala quelli con un nome diverso).
- Un'istruzione termina con un `;` **fuori da testo tra apici, virgolette, backtick e commenti**: un `;` o una riga che inizia con `--` dentro un testo non spezza la query. I commenti `-- `, `#` e `/* */` vengono ignorati.
- **Due esecuzioni insieme sono impossibili**: `bin/migrate.php` prende un lock del database (`GET_LOCK`). La seconda esecuzione si ferma subito con "Another migration run is in progress"; riprova quando la prima ha finito.
- **Una migrazione rilasciata non si modifica mai**: `migrations/CHECKSUMS` elenca l'impronta SHA-256 di ogni file (a capo normalizzati) e un test fallisce se un file cambia o se ne manca la riga. Per modificare lo schema si crea un file nuovo col numero successivo, poi `php bin/migration-checksums.php` ne aggiunge la riga (aggiunge soltanto, non riscrive le esistenti).
- Alcune migrazioni controllano i dati **prima** di partire. Esempio: la `0007` aggiunge vincoli e, se nel database ci sono righe che li violano, si ferma con un messaggio che dice cosa correggere e **non modifica nulla**.

### Migrazione interrotta a metà

Una migrazione che fallisce a metà lascia applicate le istruzioni già eseguite e **non** viene registrata come applicata. Prima di riprovare:

1. leggi l'errore (nome del file e istruzione);
2. con `php bin/migrate.php --status` verifica che il file sia ancora `[ ]`;
3. guarda nel database cosa è già cambiato (tabelle e colonne create dal file) e annulla a mano le istruzioni già eseguite, oppure ripristina il backup fatto prima di migrare (consigliato);
4. correggi la causa e riesegui `php bin/migrate.php`.

Non cancellare mai righe da `schema_migrations` per "forzare" un file già applicato.

### Coerenza dei dati

```bash
php bin/check-consistency.php   # sola lettura; esce con 0 se tutto è coerente, 1 se trova qualcosa, 2 se non riesce a controllare
```

Cerca: prenotazioni confermate sovrapposte nello stesso appartamento, prenotazioni sovrapposte a un blocco, richieste "confermate" senza prenotazione confermata, prenotazioni attive collegate a una richiesta non confermata, email rimaste in invio oltre il tempo consentito. Stampa solo numeri e riferimenti, **non corregge nulla**: serve capire la causa. La pagina nell'admin e l'avviso in dashboard arrivano con il prompt 26.

### Backup e ripristino (strategia)

Prima di applicare migrazioni a un database con dati reali:

```bash
mysqldump --single-transaction --routines --default-character-set=utf8mb4 -h HOST -u USER -p DB_NAME > backup-AAAAMMGG.sql
```

Ripristino: creare un database vuoto e importare il dump (`mysql ... DB_NAME < backup-AAAAMMGG.sql` o import phpMyAdmin). Procedura completa di backup in Fase 8.

## Test automatici (PHPUnit, solo sviluppo)

Prima volta: `docker compose up -d --build` (l'immagine include Composer), poi:

```bash
docker compose exec web composer install      # installa PHPUnit in vendor/ (ignorato da Git)
docker compose exec web composer test         # prepara il DB di test (applica le migrazioni), poi esegue tutte le suite (763 test, circa 7 minuti; con `-- --order-by=random` si prova l'indipendenza dall'ordine)
```

Suite singole:

```bash
docker compose exec web composer test -- --testsuite unit          # secondi, senza DB
docker compose exec web composer test -- --testsuite integration   # circa 3 s
docker compose exec web composer test -- --testsuite http          # circa 3 minuti: area admin e sito pubblico via HTTP reale (sicurezza, azioni, CSV, pagine, flusso di richiesta, antispam)
docker compose exec web composer test -- --testsuite concurrency   # circa 70 s, processi PHP reali in parallelo
docker compose exec web vendor/bin/phpunit --testsuite unit --testdox
```

- I test usano il database `agriturismo_test` (creato da `tests/prepare-db.php` con `DB_ROOT_PASSWORD` di `.env`). Si rifiutano di partire se il nome non finisce con `_test`: non toccano mai i dati di sviluppo.
- La suite `concurrency` avvia 2-16 processi PHP (`tests/Support/worker.php`), ciascuno con la propria connessione, rilasciati nello stesso istante; ripete ogni scenario per 8 round.
- La suite `http` avvia l'applicazione dietro il server PHP built-in (porta libera casuale, DB `agriturismo_test`) e la interroga con un client HTTP che gestisce i cookie; confronta checksum delle tabelle prima e dopo ogni richiesta rifiutata.
- Dopo ogni round la suite controlla con SQL che non esistano prenotazioni `confirmed` sovrapposte né prenotazioni sopra un blocco.

### Listino prezzi

Il listino non è nel codice né nelle migrazioni: si inserisce tramite `PricingConfigService` (interfaccia admin in Fase 3). Dopo `git pull` con nuove migrazioni eseguire `php bin/migrate.php`.

## Email

Configurazione (`.env` o variabili dell'hosting; esempio in `.env.example`):

| Variabile | Significato |
|---|---|
| `MAIL_TRANSPORT` | `smtp` (predefinito) oppure `log` (solo sviluppo: scrive i messaggi in `storage/mail/`, **rifiutato in produzione**) |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_ENCRYPTION` (`tls`/`ssl`/`none`), `SMTP_USERNAME`, `SMTP_PASSWORD` | server SMTP; con `SMTP_HOST` vuoto le email restano in coda |
| `SMTP_TIMEOUT` | secondi di attesa del server (10) |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`, `MAIL_ADMIN_ADDRESS` | mittente e destinatario delle notifiche |
| `WHATSAPP_NUMBER`, `WHATSAPP_DEFAULT_COUNTRY_CODE` | numero dell'agriturismo (cifre, senza `+`) e prefisso per i numeri senza prefisso (39) |

Come funziona: le email nascono nella stessa transazione della modifica (tabella `email_outbox`) e partono subito dopo il commit; un errore di invio non tocca mai richieste o prenotazioni. Stato e tentativi sono in **Admin > Email**, con pulsante "Riprova invio".

Script per il cron (facoltativo): `php bin/send-queued-mail.php [--limit=20]` invia ciò che è in coda e scaduto (es. ogni 10 minuti).

**Produzione:** PHPMailer richiede la cartella `vendor/`. Va generata in locale e caricata sull'hosting:

```bash
composer install --no-dev --optimize-autoloader
```

Poi caricare `vendor/` insieme al resto del sito (non è versionata). Senza `vendor/` l'invio fallisce con "PHPMailer non installato" e le email restano in coda.

Applicare la migrazione `0004` (`php bin/migrate.php` oppure importando `migrations/0004_email_outbox.sql`) **prima** di pubblicare; se manca, il sito continua a salvare tutto ma non accoda le email (viene registrato nei log).

## Sito pubblico

Pagine (IT senza prefisso, EN sotto `/en`; la tabella degli URL è `app/Site/Routes.php`): home, L'agriturismo, Appartamenti, pagina di ogni appartamento, Dintorni, Richiedi disponibilità, Contatti, Privacy, Cookie.

Flusso di richiesta (nessun JavaScript): date e ospiti → appartamenti disponibili con prezzo → dati del cliente → riepilogo e consenso privacy → "Richiesta ricevuta". Il prezzo è sempre calcolato dal server; la richiesta nasce `pending` e non è mai una prenotazione.

Configurazione (`.env` o variabili dell'hosting; tutte facoltative, una voce vuota non viene mostrata):

| Variabile | Significato |
|---|---|
| `PUBLIC_PHONE`, `PUBLIC_EMAIL`, `PUBLIC_ADDRESS` | recapiti mostrati su Contatti e nel piè di pagina |
| `WHATSAPP_NUMBER` | abilita il pulsante WhatsApp pubblico (messaggio precompilato e modificabile) |
| `APP_SECRET` | segreto per firmare i token dei moduli pubblici; in produzione impostare un valore casuale lungo (se manca viene derivato dalle credenziali DB) |
| `PUBLIC_FORM_MIN_SECONDS` | secondi minimi per compilare il passo dei dati (3; `0` disattiva il controllo) |

Contenuti: i testi fissi sono in `content/it.php` e `content/en.php` (stesse chiavi: un test lo verifica); descrizioni, capienza, orari e regole degli appartamenti si inseriscono dall'admin e le pagine omettono ciò che è vuoto. Le foto sono segnaposto finché non ne viene verificata la provenienza.

I moduli pubblici non usano sessioni né cookie: sono protetti da un token firmato, controllo `Origin`, honeypot, controllo temporale e rate limit (6 invii all'ora per IP, salvato solo come hash).

### SEO, accessibilità e immagini

- `/robots.txt` e `/sitemap.xml` sono generati dal codice (URL e appartamenti attivi); non vanno modificati a mano.
- I colori del sito sono variabili `:root` in `public/assets/css/site.css`; `ContrastTest` verifica il contrasto WCAG: se si cambia la palette, eseguire `composer test -- --testsuite unit`.
- Immagini: nessuna foto è pubblicata finché non ne è verificata la provenienza (`docs/IMAGES.md`). Per generare le varianti responsive di una foto verificata: `php bin/optimize-images.php <originale> <nome> [larghezze]` (richiede PHP con GD e WebP; non disponibile nel container di sviluppo).
- Cache e compressione degli asset sono in `public/.htaccess`; gli URL degli asset hanno `?v=<data di modifica>`.

## Privacy e sicurezza

Dati personali (solo riga di comando; simulazione di default, `--apply` per eseguire):

```bash
php bin/privacy.php export mario.rossi@example.com            # tutto ciò che il sistema conserva su una persona (JSON)
php bin/privacy.php erase mario.rossi@example.com             # cosa verrebbe anonimizzato
php bin/privacy.php erase mario.rossi@example.com --apply     # anonimizza (nome, email, telefono, note); date e appartamento restano
php bin/privacy.php purge --months=24                         # simula: soggiorni terminati da più di 24 mesi
php bin/privacy.php purge --months=24 --apply
```

Richieste in attesa e soggiorni non ancora finiti vengono saltati e segnalati (`--include-active` per includerli in `erase`). Senza `--months` il comando usa `DATA_RETENTION_MONTHS`; se è vuota non fa nulla. I backup del database non vengono modificati.

Storico: da ottobre 2026 lo Storico non copia più il testo libero dei motivi (registra solo "motivo presente: sì/no"). Per ripulire le voci scritte da versioni precedenti:

```bash
php bin/privacy.php audit-clean            # simula: quante voci contengono un motivo scritto a mano
php bin/privacy.php audit-clean --apply    # le sostituisce con "motivo presente"; si può ripetere senza danni
```

Un'anonimizzazione toglie anche la chiave di invio del modulo (un hash derivato dai dati dell'ospite).

Client e proxy: il limite dei tentativi usa **solo** l'indirizzo della connessione (`REMOTE_ADDR`); gli header `X-Forwarded-For`, `CF-Connecting-IP` e simili vengono ignorati perché chiunque può falsificarli. Se l'hosting mette un proxy davanti al sito, tutti i visitatori sembreranno avere lo stesso indirizzo e condivideranno i limiti: va verificato sull'hosting scelto (l'avviso in "Stato del sistema" arriva con il prompt 26).

Host canonico: se `APP_URL` è impostato, le richieste GET/HEAD verso un altro nome di dominio (per esempio senza `www`) ricevono un redirect 301 verso l'host di `APP_URL`, mantenendo percorso e parametri. Non c'è redirect se `APP_URL` è vuoto, per i POST o se la richiesta porta `X-Forwarded-Host` (un proxy che riscrive `Host` creerebbe un ciclo: in quel caso lascia `APP_URL` vuoto). Il passaggio da http a https resta compito dell'hosting.

`APP_ENV` accetta solo `production`, `development`, `testing`; qualsiasi altro valore (anche `prod` o `Production`) vale `production` e viene segnalato nel log.

Variabili: `HSTS_MAX_AGE` (secondi, solo con `APP_URL` https, 0 disattiva), `DATA_RETENTION_MONTHS`, `APP_SECRET`. Revisione completa in `docs/SECURITY_REVIEW.md`.

## Controllo di produzione

```bash
php bin/check-production.php            # esce con 1 se c'è un errore bloccante
php bin/check-production.php --strict   # esce con 1 anche per gli avvisi
```

Sola lettura: controlla `APP_ENV`, `APP_URL` https, `APP_SECRET`, PHP e estensioni, `vendor/` senza strumenti di sviluppo, cartelle `storage`, permessi di `.env`, file di sviluppo, database, migrazioni, amministratore, listino, descrizioni, posta (trasporto `smtp`, host, mittente) e recapiti. **Non contatta SMTP né altri servizi e non stampa mai password.** Usato nella guida `docs/RELEASE_GUIDE.md` §6.

## Area amministrativa

- Indirizzo: `/admin` (sul container: http://localhost:8080/admin). Non compare nella navigazione pubblica e non è indicizzata.
- Pagine: Home, Richieste, Prenotazioni (+ nuova manuale), Calendario, Blocchi, Appartamenti, Listino, Storico, Export (CSV richieste e prenotazioni).
- Tutta l'area è protetta da tre guardie a livello di prefisso (vedi `app/routes_admin.php`): risposte private, autenticazione, CSRF. Le nuove rotte sotto `/admin` le ereditano automaticamente; regola: **le modifiche sono solo POST**.
- Il cambio password si fa solo da riga di comando e chiude le sessioni aperte.
- Conferma e rifiuto inviano l'email al cliente (se l'invio fallisce la decisione resta salvata e lo stato è visibile in Admin > Email). La cancellazione **non invia nulla da sola**: prepara una bozza modificabile che si invia solo con un'azione esplicita.
- Dal dettaglio di richiesta e prenotazione: link WhatsApp verso il cliente (testo modificabile prima dell'invio).

## Amministratore

C'è **un solo account**. Non esiste registrazione pubblica né recupero via email.

**Cambiare la password** (la cosa che si fa di solito): *Admin → Account → Cambia la password*. Servono la password attuale e la nuova due volte; dopo il cambio gli altri dispositivi collegati vengono disconnessi e questo no. *Esci da tutti i dispositivi* (stessa pagina) chiude le altre sessioni senza cambiare la password; la pagina mostra anche l'accesso riuscito precedente a questo e i tentativi falliti delle ultime 24 ore.

**Regole della password** (Account e comando): almeno 12 caratteri; rifiutata se è una password comune (anche con maiuscole, numeri o simboli aggiunti, o con caratteri "somiglianti" come `@` per `a`), se contiene il nome utente o il nome dell'agriturismo, se è troppo ripetitiva o uguale a quella attuale. Una frase lunga va benissimo. L'elenco delle password comuni è il file `app/Security/common-passwords.txt`.

### Creare l'account o recuperare la password

**Con SSH** (o in locale con accesso al database):

```bash
php bin/create-admin.php [nome-utente]
```

Crea l'account oppure, se esiste già, ne cambia nome utente e password. La password è letta da terminale (nascosta su Linux/macOS) o da due righe di standard input; **mai come argomento** (un secondo argomento viene rifiutato).

**Senza SSH** (hosting condiviso con solo phpMyAdmin) — vale sia per creare l'account sia per recuperare una password dimenticata, e non richiede la vecchia password:

1. Sul computer di chi ha il progetto (PHP oppure Docker; **non serve il database**), nella cartella del progetto:
   ```bash
   docker compose exec web php bin/create-admin.php nome-utente --print-sql > admin.sql
   ```
   (senza Docker: `php bin/create-admin.php nome-utente --print-sql > admin.sql`).
2. Scrivi la password due volte quando richiesto (le domande compaiono a video, il file contiene solo SQL).
3. Apri `admin.sql`: contiene tre istruzioni (aggiorna l'account se c'è, lo crea solo se la tabella è vuota, registra l'evento nello Storico) e **l'impronta (hash) della password, mai la password**.
4. In phpMyAdmin scegli il database del sito → scheda *SQL* → incolla il contenuto (oppure *Importa* il file) → *Esegui*.
5. Cancella `admin.sql` e accedi da `/admin`. Se l'account esisteva, le sessioni aperte si chiudono da sole.

Gli stessi controlli della pagina Account valgono per il comando: una password debole viene rifiutata **prima** di scrivere qualsiasi SQL. Se hai troppi tentativi falliti il login si blocca per 15 minuti per quell'indirizzo; per sbloccare subito: `DELETE FROM rate_limit_hits;`.

**Niente installer web**: non esiste una pagina che crea l'amministratore e non verrà aggiunta.

### Per chi sviluppa: chiedere di nuovo la password per un'azione delicata

`App\Security\ReauthGuard` ricorda per **5 minuti**, solo nella sessione corrente, che la persona ha riscritto la password. La conferma finisce con la sessione, con il cambio password e con "Esci da tutti i dispositivi"; gli errori hanno un limite di tentativi proprio (5 in 15 minuti) e contano tra gli accessi falliti. In un controller di `app/Http/Controllers/Admin`, all'inizio dell'azione:

```php
if ($redirect = $this->needsReauth('/admin/pagina-con-il-modulo')) {
    return $redirect;
}
```

La persona va alla pagina «Conferma la tua password» e poi torna a `/admin/pagina-con-il-modulo` (solo percorsi sotto `/admin`, nessun indirizzo esterno); l'azione non viene rieseguita da sola. Un modulo che chiede già la password attuale (come Account) può chiamare direttamente `ReauthGuard::confirm()`. Ogni rotta nuova va comunque nella matrice di `AdminAccessTest::REVIEWED_ADMIN_ROUTES`.

## Impostazioni del sito (prompt 18)

**Admin → Impostazioni** (`/admin/impostazioni`) contiene i recapiti (fisso, cellulare, email, indirizzo, WhatsApp, orari del telefono IT/EN), i dati aziendali (ragione sociale, Partita IVA con controllo della cifra, REA), i link (Google Maps, TripAdvisor, Google, Instagram, Facebook), l'avviso su tutte le pagine (interruttore, testo IT/EN, data di fine) e gli orari e le regole comuni a tutti gli appartamenti. Tutto è facoltativo e **un campo vuoto non compare sul sito**.

- **Database prima, `.env` come riserva:** `PUBLIC_PHONE`, `PUBLIC_EMAIL`, `PUBLIC_ADDRESS` e `WHATSAPP_NUMBER` valgono solo per i dettagli che le impostazioni lasciano vuoti (un campo vuoto non cancella il valore di `.env`). `PUBLIC_PHONE` è mostrato come «Telefono» solo se né il fisso né il cellulare sono compilati. `WHATSAPP_DEFAULT_COUNTRY_CODE` resta in `.env`.
- **Appartamenti:** il campo dell'appartamento vince, campo per campo; ciò che lascia vuoto (orari di arrivo e partenza, regole della casa) viene dai valori comuni. Vale anche per le email di conferma.
- **Firma delle email:** «Agriturismo La Volta» + telefoni + email dalle impostazioni, in conferma, rifiuto e bozza di cancellazione (solo ciò che è compilato).
- **Migrazione:** `0009_site_settings` (una riga, tutti i campi vuoti). Si applica come le altre: `php bin/migrate.php` oppure import in phpMyAdmin.
- **Cache `storage/cache/settings.php`:** copia dei soli dati pubblici, riscritta ad ogni salvataggio (file temporaneo + `rename`). Serve quando il database non risponde. Formato: `<?php exit; ?>` + JSON, letta come testo. Se manca viene ricreata dal database alla prima richiesta; **si può cancellare in sicurezza**. Una modifica fatta direttamente nel database (phpMyAdmin) **non** è visibile finché non si salva dall'admin o non si cancella il file. La cartella `storage/cache/` deve essere scrivibile dal server web (nel container: eseguire i comandi con `-u www-data`); se non lo è l'admin lo segnala dopo il salvataggio e il sito continua a funzionare leggendo il database.
- **Database non raggiungibile:** le pagine che lo richiedono (home, appartamenti, richiesta) rispondono **503** con `Retry-After: 120`, `noindex` e i contatti dalla cache (o da `.env`); Contatti, Privacy e Cookie rispondono normalmente dalla cache; l'admin mostra un 503 chiaro. Solo gli errori di connessione diventano 503: ogni altro errore resta un 500 registrato. Nessun dettaglio tecnico compare nella pagina.
- **Blocco ottimistico:** il modulo porta `_version` (campo nascosto, `row_version_field()`); se qualcuno ha salvato nel frattempo il salvataggio è rifiutato (409) e il modulo riappare con ciò che si era scritto. Per i moduli dei prossimi prompt: `App\Database\RowVersion::update()` (un `UPDATE … WHERE id = ? AND row_version = ?`) + `row_version_field($version)` nel template + `RowVersion::parse($request->rawInput(RowVersion::FIELD))` nel controller; la `StaleVersionException` diventa la risposta 409.

## Libreria foto (prompt 19)

**Admin → Foto** (`/admin/foto`): carica (JPEG, PNG, WebP), descrive (italiano obbligatorio, inglese e credito facoltativi, dichiarazione di provenienza obbligatoria), «Rigenera le versioni» ed «Elimina» (con pagina di conferma; una foto in uso non si elimina). La pagina mostra lo spazio usato, `upload_max_filesize`, `post_max_size`, `memory_limit`, il peso massimo accettato e i megapixel massimi. Dettagli e regole in `docs/IMAGES.md`.

- **Dove stanno i file:** master (JPEG senza metadati) in `storage/media/<chiave>.jpg`, mai raggiungibile dal web; versioni in `public/media/<aa>/<chiave>-<larghezza>.webp|jpg`; lavoro temporaneo in `storage/media/tmp/`. Le due cartelle sono ignorate da Git (`.gitignore`) e devono essere **scrivibili dal server web** (nel container: comandi con `-u www-data`). `public/media/.htaccess` impedisce l'esecuzione di script (nessuna direttiva `php_*`: compatibile con PHP-FPM).
- **Spazio:** 1500 MB per default, modificabile in Impostazioni → Foto (200–20000 MB). Conta master e versioni.
- **Estensioni PHP necessarie** (anche sull'hosting): `gd` con JPEG (e WebP per le versioni WebP), `fileinfo`. Non richiesta: `exif` (l'orientamento si legge dai byte), `zip` serve al backup (prompt 27).
- **Immagine Docker di sviluppo (prompt 19):** `docker/php/Dockerfile` ora installa GD (JPEG, PNG, WebP), exif e zip e carica `docker/php/uploads.ini` (`upload_max_filesize = 12M`, `post_max_size = 13M`, `memory_limit = 128M`). Dopo aver aggiornato il repository: `docker compose build web && docker compose up -d`. Verifica: `docker compose exec web php -m | grep -E "gd|exif|zip|fileinfo"` e `php -r "var_dump(gd_info()['WebP Support']);"`.
- **Da riga di comando:** `php bin/optimize-images.php <foto.jpg> <nome-base> [larghezze…]` scrive `public/assets/img/<nome-base>-<larghezza>.webp|jpg` con gli stessi controlli e senza metadati (non passa dal database: serve per immagini fisse del tema). `php bin/check-consistency.php` ora controlla anche foto senza file, file senza riga e cartelle di lavoro dimenticate; «Rigenera le versioni» ripara le versioni mancanti.
- **Limite del corpo delle richieste:** 1 MB ovunque, tranne `POST /admin/foto` (12 MB, o `post_max_size` se minore). In `public/.htaccess`: `LimitRequestBody 12582912`; l'applicazione rifiuta con 413 il resto.
- **Per i test:** `MediaPaths::override(storage, public)` e le variabili `MEDIA_STORAGE_PATH` / `MEDIA_PUBLIC_PATH` spostano le cartelle (i test non toccano le foto vere). Fixture generate al volo da `tests/Support/ImageFixtures.php` (nessun file binario nel repository).
- **Prima di un rilascio:** eliminare le foto di prova (credito «LEGACY – NON PUBBLICARE»), controllare che `public/media/` e `storage/media/` siano vuote o contengano solo foto verificate, e provare con un vero `.htaccess` ridotto (prompt 28).

## Foto, servizi e dettagli degli appartamenti (prompt 20)

- **Migrazione `0011_apartment_content`:** `apartment_photos`, `amenities`, `apartment_amenities`; `apartments.floor`, `step_free`, `row_version`; `apartment_translations.short_description`. Il catalogo parte con 7 servizi **non attivi** (vecchio sito) e nessuna assegnazione.
- **Admin → Appartamenti → Modifica:** sezione **Foto** (aggiungi dalla libreria, Su/Giù/Togli, la prima è la copertina, massimo 20), **Servizi** (caselle del catalogo, massimo 30), piano e «accessibile senza scale» (non indicato / sì / no), descrizione breve IT/EN (160 caratteri). Le foto si caricano da **Admin → Foto**.
- **Admin → Servizi:** catalogo con nome italiano (unico) e inglese, attivo o no, ordine Su/Giù, modifica, eliminazione (solo se non assegnato). Un servizio compare sul sito **solo se è attivo e assegnato**.
- **Avviso sulle conseguenze:** salvando un appartamento che viene disattivato, che spegne le richieste online o la cui capienza scende sotto un gruppo già in lista, la pagina elenca le richieste in attesa e le prenotazioni future toccate e chiede «Ho capito, salva comunque». Non cambia nulla di ciò che esiste.
- **Sito pubblico:** galleria senza JavaScript (copertina `fetchpriority="high"`, le altre `lazy`, `width`/`height`), copertina nelle schede, descrizione breve, servizi attivi, piano e accessibilità (solo se indicati), tabella di confronto (da due appartamenti in su), `og:image` dalla copertina. Senza foto resta il segnaposto; una foto i cui file mancano non dà errore.
- **Servizi in testo libero** (vecchio campo): usati solo se l'appartamento non ha servizi del catalogo; la migrazione nel catalogo non è stata fatta dal prompt 22 (nessun dato da migrare): vedi `TODO`.

## Regole di prenotazione e strumenti del listino (prompt 23)

- **Migrazione `0014_booking_rules`:** `apartments.min_guests_enabled/min_guests` (regola accesa con 2 su tutti), `site_settings.min_notice_days`, `conditions_it/en`, `tourist_tax_note_it/en`, `row_version` su `seasonal_rates`, `pricing_rules` e `bookings`, `bookings.modified_at`. Solo `ALTER` e un `UPDATE` della regola (non scrive testi).
- **Admin → Appartamenti:** casella «Regola numero minimo di persone attiva» e numero; salvando, l'elenco delle richieste e prenotazioni sotto il nuovo minimo (non vengono cambiate). **Impostazioni → Prenotazioni:** preavviso, condizioni, nota sulla tassa.
- **Admin → Simulatore:** `/admin/simulatore?check_in=…&check_out=…&adults=…`: una ricerca, non salva nulla.
- **Admin → Prenotazioni:** «Modifica la prenotazione», «Ripristina la prenotazione» (se cancellata, date libere), «Calcola il totale dal listino» nel modulo manuale. **Blocchi:** «Tutti gli appartamenti (chiusura)». **Listino:** «Copia periodi» e, sotto le regole, «Regole che si sommano».
- **Sito:** al passo 2, date vicine con disponibilità e il messaggio per i gruppi; nel riepilogo, condizioni e nota sulla tassa.
- **Per i test:** `DatabaseTestCase` riporta la regola del minimo **spenta** su tutti gli appartamenti; chi prova la regola la accende. `BusinessDay::today($istante)` permette di provare «oggi» in Italia.
## Componenti dell'admin (prompt 22b)

Foglio di stile: `public/assets/css/admin.css`, caricato **solo** da `templates/admin/layout.php`. **Regola per ogni nuova schermata (prompt 23–27):** usare questi componenti e le variabili `--a-*`; niente colori, niente `style=""`, niente `<script>` nei template (un test lo controlla). Se manca un componente, aggiungerlo a `admin.css` e a questo elenco.

| Componente | Come si scrive |
|---|---|
| Struttura | il layout mette menu e `<main>`; il modello scrive solo il contenuto: un `<h1>` e poi blocchi |
| Intestazione con azione | `<div class="a-page-head"><h1>Titolo</h1><a class="button" href="…">Azione principale</a></div>` |
| Pulsanti | principale `class="button"` (ocra, **uno per schermata**); secondario `button button-secondary`; distruttivo `button button-danger`, in una zona separata (`<div class="decision-reject">`) e mai accanto al principale; piccolo `button-small` |
| Avvisi | `<p class="alert alert-error" role="alert">`, `<p class="alert alert-ok" role="status">`, `<p class="notice">` (attenzione), `<p class="alert a-info">` (informazione) |
| A cosa serve | `<p class="a-why"><strong>A cosa serve:</strong> una frase semplice.</p>` in cima alla pagina o alla scheda |
| Modulo | `<div class="field"><label for="x">Nome</label><input id="x" …><p class="hint" id="hint-x">Aiuto</p><p class="a-example" id="ex-x"><strong>Esempio:</strong> …</p><p class="field-error" id="err-x">Errore</p></div>`, con `aria-describedby` che elenca aiuto, esempio ed errore, e `aria-invalid="true"` sul campo sbagliato (bordo rosso). Casella: `field field-check`. Righe affiancate: `field-row` |
| Schede (tab) | `<ul class="a-tabs"><li><a href="?scheda=dati" aria-current="page">Dati</a></li><li><a href="?scheda=foto">Foto</a></li></ul>`: sono **link**, la corrente ha `aria-current="page"`, nessun JavaScript |
| Riquadro | `<section class="a-card">…</section>`; più riquadri affiancati: `<div class="a-grid">…</div>` |
| Tabella | `<div class="table-wrap"><table><caption class="visually-hidden">…</caption><thead>…</thead><tbody>…</tbody></table></div>`. Su telefono: `<table class="a-cards">` con `data-label="Colonna"` su ogni `<td>` (lo adotta il prompt 25) |
| Etichette di stato | `<span class="badge badge-confirmed">` (anche `badge-pending`/`badge-new` ocra, `badge-waiting`/`badge-sending` blu, `badge-rejected`/`badge-cancelled`/`badge-failed` rosso, `badge-skipped` grigio); il testo dice sempre lo stato, il colore non basta |
| Barra dei filtri | `<form method="get" class="filters">` con `field` e un `button` |
| Impaginazione | `<p class="pagination">…</p>` (vedi `_pagination.php`) |
| Elenco di dettaglio | `<dl class="details"><dt>Nome</dt><dd>Valore</dd>…</dl>` |
| Riquadri del cruscotto | `<dl class="stats"><div><dt>Etichetta</dt><dd>5</dd></div>…</dl>` |
| Stato vuoto | `<p class="a-empty">Nessuna prenotazione. <a href="…">Aggiungine una</a>.</p>` |
| Calendario e foto | `table.calendar` con `td.cell-booking` / `td.cell-block`; `ul.media-list`; `ul.section-list` (`li.is-hidden` per le nascoste) |
| Testo nascosto per gli screen reader | `visually-hidden` |

**Variabili:** colori `--a-bg`, `--a-surface`, `--a-text`, `--a-muted`, `--a-ochre`, `--a-forest`, `--a-danger`, `--a-*-bg`/`--a-*-fg` (stati); scala `--a-fs-*`, spazi `--a-space-1…4`, raggi `--a-radius`, `--a-radius-lg`, bersaglio `--a-target` (2,75 rem = 44 px). Una nuova coppia di colori entra in `:root` **e** in `tests/Unit/AdminStyleTest::pairs()`.

### Componenti dell'admin nel plugin WordPress: moduli chiari (fase WP 9, blocco D)

Foglio `wordpress/wp-content/plugins/lavolta-core/assets/admin.css`, funzioni in `src/Wp/Admin/helpers.php`. Valgono le regole sopra (niente colori fuori dalle variabili, niente `style=""`, niente `<script>`).

| Pezzo | Come si scrive |
|---|---|
| Campo | sempre in quest'ordine: etichetta, spiegazione (con l'esempio), campo, errore. `text_field($values, $errors, 'nome', 'Etichetta', ['hint' => …, 'example' => …, 'optional' => true])` lo fa da solo (id `f-nome`, spiegazione `hint-nome`, errore `err-nome`) |
| Campo scritto a mano | `<label for="x">Etichetta<?= optional_mark() ?></label>`, `field_hint('hint-x', 'A cosa serve', 'esempio')`, il controllo con `field_attrs($errors, 'x', 'err-x', 'hint-x')`, poi `field_error($errors, 'x', 'err-x')`. `field_attrs` mette `aria-describedby="hint-x err-x"`: la spiegazione resta letta anche quando compare l'errore (`invalid_attrs` è solo per i campi senza spiegazione) |
| Casella da spuntare | `<div class="field field-check">` con casella, etichetta e spiegazione sotto l'etichetta (la casella punta alla spiegazione) |
| Errori | `error_summary($errors, 'f-')` in cima: «Non salvato: N campi da correggere» con un link a ogni campo; più l'errore sotto il campo |
| Modulo lungo | **un solo `<form>`** (Appartamento e Impostazioni salvano tutti i campi insieme: un modulo diviso spegnerebbe caselle e servizi), diviso in `<section class="a-section" id="sez-…">` con `<h2>` o in `<fieldset id="sez-…">`, con l'indice `<nav class="a-toc"><ol><li><a href="#sez-…">…` in cima |
| Barra di salvataggio | `<div class="a-savebar">` **dentro** il modulo, in fondo: resta visibile mentre si scorre; **un solo** pulsante principale (`button`), niente pulsanti secondari o distruttivi. Le azioni distruttive stanno fuori, in fondo alla pagina o in una pagina di conferma |

**Regole di scrittura (per ogni testo nuovo del pannello):**

- Etichetta breve, il nome della cosa («Partenza», «Email pubblica»). I campi che si possono lasciare vuoti hanno «(facoltativo)»; **niente asterischi**.
- Sotto l'etichetta una frase che dice a cosa serve il campo e cosa succede sul sito (anche se resta vuoto), poi «Esempio: …». Si scrive solo ciò che il codice fa davvero (limiti, cosa compare, valore di riserva): se non è sicuro, si descrive solo cos'è il campo.
- Pulsanti = verbo + oggetto: «Salva l'appartamento», «Registra la prenotazione», «Conferma la richiesta», «Chiudi le date». Mai solo «Salva», «Invia», «OK».
- Date sempre gg/mm/aaaa. La partenza è esclusa e si dice una volta sola: «il giorno di partenza: quella notte resta libera».
- I blocchi di disponibilità nell'interfaccia sono «date chiuse» (decisione D3). Niente sigle (P/B), niente parole tecniche (`.env`, «record», «slug»).
- In cima alle pagine il cui scopo non è ovvio, una riga `a-why` («A cosa serve»).
## Importazione dei contenuti e vecchio indirizzo (prompt 22)

- **Migrazione `0013_content_import`:** inserisce i testi di `content/*.php` (titoli, descrizioni, introduzione della home, privacy e cookie come sezioni visibili) e le sezioni nascoste «[DA VERIFICARE]» (vecchio sito) e «[DA SCRIVERE]» (da compilare). Solo `INSERT`: non cambia né cancella nulla di ciò che esiste già; una pagina che ha già sezioni non ne riceve. **È l'ultima migrazione che scrive contenuti.**
- **Da phpMyAdmin:** importare il file **intero, in una sola importazione** (usa variabili `@has_<pagina>` che valgono solo nella stessa connessione), dopo la `0012`; l'ultima riga segna la migrazione come applicata.
- **Se si interrompe a metà:** le tabelle di pagine potrebbero avere sezioni senza testi. In sviluppo: `DELETE FROM page_sections` (cancella anche i testi) e rilanciare; **in produzione, con testi del titolare già scritti, non farlo**: chiedere aiuto.
- **`/dovesiamo`** (indirizzo del vecchio sito) risponde 301 verso `/dintorni`; la tabella è in `app/Site/LegacyRedirects.php`.
- **Sezioni con titolo «[DA VERIFICARE]» o «[DA SCRIVERE]»:** non si possono mostrare finché il titolo le contiene; Admin → Pagine ne mostra il numero (rosso dopo 30 giorni).

## Pagine e sezioni amministrabili (prompt 21)

- **Migrazione `0012_pages`:** `pages` (le sette pagine fisse, inserite dalla migrazione), `page_translations`, `page_sections`, `page_section_translations`. Nessun testo né sezione inseriti; privacy e cookie nascono in **bozza**.
- **Admin → Pagine:** elenco delle sette pagine; per ognuna titolo, introduzione, titolo e descrizione per Google in italiano e inglese (se lasci vuoto, il sito usa il testo di prima); per la home la **foto principale**; per privacy e cookie la spunta **Bozza**.
- **Sezioni** (home, agriturismo, dintorni, privacy, cookie; fino a 30 per pagina): titolo, testo (riga vuota = nuovo paragrafo, righe con «- » = elenco), una foto dalla libreria, un link (testo + indirizzo `https://`), italiano e inglese; Su/Giù, Mostra/Nascondi, Elimina con conferma. Una sezione nascosta non compare mai sul sito; in inglese compare solo se è scritta anche in inglese.
- **Sito pubblico:** a tabelle vuote le pagine sono identiche a prima. La foto principale e le foto delle sezioni hanno `width`/`height`; la prima immagine di una pagina ha `fetchpriority="high"`. Una foto usata da una pagina non si elimina dalla libreria.
- **Per i test:** `tests/fixtures/pages_before_prompt21/` contiene il confronto con le pagine di prima (titolo, descrizione e contenuto di otto pagine).

## Verifiche eseguite in Fase 1

```bash
# sintassi PHP
docker compose exec web sh -c 'for f in $(find app bin public templates -name "*.php"); do php -l "$f" >/dev/null || echo "FAIL $f"; done'
```

Test HTTP manuali con `curl` (vedi `docs/TEST_REPORT.md`). Nessuna suite automatica ancora: PHPUnit arriva in Fase 2A.

## Note hosting condiviso

- Document root su `public/` quando il pannello lo consente; altrimenti caricare il progetto nella root del sito: il `.htaccess` principale reindirizza tutto in `public/` e rende irraggiungibili `.env`, `app/`, `migrations/`, `storage/` ecc. Se `mod_rewrite` manca, il sito risponde 403 invece di esporre file.
- Le cartelle private (`storage/`, `app/`, `migrations/`, `bin/`, `templates/`, `content/`, `docs/`, `prompts/`, `tests/`, `docker/`) contengono un `.htaccess` che nega ogni accesso. È una **difesa parziale**: funziona solo se il server legge i `.htaccess`. Se l'hosting li ignora, queste cartelle sono raggiungibili: la difesa vera è puntare il document root a `public/`, e la verifica va fatta con richieste HTTP reali (`docs/RELEASE_GUIDE.md`; controllo automatico in "Stato del sistema" nel prompt 26 e verifica dopo la pubblicazione nel prompt 32).
- Con server LiteSpeed, l'invio delle email dopo la risposta funziona come con PHP-FPM (`litespeed_finish_request`).
- `storage/logs/` e `storage/sessions/` devono essere scrivibili da PHP.
- Variabili d'ambiente reali del pannello hosting, se presenti, prevalgono su `.env`.

## WordPress e plugin `lavolta-core` (migrazione, fase WP 1)

Solo sviluppo. Da Git Bash anteporre `MSYS_NO_PATHCONV=1` ai comandi con percorsi del container.

```bash
docker compose --profile tools build wordpress wpcli    # immagini WordPress + WP-CLI con pdo_mysql (docker/wordpress, docker/wpcli)
docker compose up -d wordpress                          # http://localhost:8081 (credenziali locali in wordpress/.dev-admin.txt, ignorato da Git)
docker compose --profile tools run --rm -T wpcli wp plugin activate lavolta-core   # crea le tabelle wp_lavolta_*
docker compose --profile tools run --rm -T wpcli wp lavolta status                 # migrazioni, tabelle, fuso, cartella privata
docker compose --profile tools run --rm -T wpcli wp lavolta doctor                 # controlli di coerenza
docker compose --profile tools run --rm -T wpcli wp lavolta migrate
# test del plugin (database agriturismo_wp_test, prefisso wpt_, fuso di PHP a UTC come WordPress)
# Va lanciato come root (il predefinito di `exec`): come www-data fallisce sulla cache, perché storage/cache del plugin è di root.
docker compose exec -T web sh -c 'cd /var/www/html/wordpress/wp-content/plugins/lavolta-core && php tests/prepare-db.php && /var/www/html/vendor/bin/phpunit'
```

Il database `agriturismo_wp` si crea una volta sola con l'utente root del container `db` (la password resta nel container):
`docker compose exec db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "CREATE DATABASE IF NOT EXISTS agriturismo_wp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON agriturismo_wp.* TO \`$MARIADB_USER\`@\`%\`;"'`

**Non lanciare insieme** i test della radice e quelli del plugin da due sessioni sullo stesso database di prova.

### Test HTTP del plugin (fase WP 2)

Provano il plugin dentro un WordPress vero, a scatola nera, sul servizio `wordpress-test` (127.0.0.1:8082, profilo `test`). Non usano il sito di sviluppo (8081).

```bash
sh docker/wordpress-test/run.sh                                  # prepara il sito e lancia la suite
sh docker/wordpress-test/run.sh --filter AdminCsrfTest           # gli argomenti vanno a PHPUnit
sh docker/wordpress-test/run.sh --order-by=random
docker compose --profile test stop wordpress-test                # ferma il servizio
```

- Lo script crea il database `agriturismo_wp_http_test` (la password di root resta nel container `db`), installa WordPress con prefisso `wph_` e permalink `/%postname%`, attiva il plugin, crea un amministratore e un editor di prova; all'amministratore dà un nome pubblico e un indirizzo autore diversi dal nome utente (come nel passo di installazione qui sotto).
- `wordpress-test` usa lo stesso volume del codice di WordPress di `wordpress` (`wp_core`); il log degli errori è in `wordpress/.dev-test-storage/debug.log` (ignorato da Git).
- I test si rifiutano di partire se il database non finisce con `_test`, il prefisso non è `wph_` o `siteurl` non è quello atteso.
- Il server SMTP finto ascolta nel container che esegue i test (`wptests`, porta 2525); nessuna email esce.

Comandi da riga di comando e password: `wp user update` e `wp user reset-password` **non applicano** le regole sulla password del plugin (12 caratteri, password comuni). Usarli solo in emergenza, con una password forte.

### Sito pubblico: tema, pagine e pagina di cortesia (fase WP 4)

```bash
docker compose up -d wordpress    # ricrea il contenitore se sono cambiati i montaggi (tema, db-error.php)
docker compose --profile tools run --rm -T wpcli wp theme activate lavolta
docker compose --profile tools run --rm -T wpcli wp lavolta pages install   # crea o ripara le 14 pagine e la pagina iniziale
docker compose --profile tools run --rm -T wpcli wp lavolta pages check     # controlla senza modificare (codice 1 se trova problemi)
docker compose --profile tools run --rm -T wpcli wp rewrite flush           # solo se Salute del sito dice che gli indirizzi non sono registrati
docker compose --profile tools run --rm -T wpcli wp lavolta doctor          # dati e sito pubblico (indirizzi, pagine, tema, db-error.php, visibilità)
```

Passi di installazione su un hosting, dopo aver copiato plugin e tema:

1. attivare il plugin, poi il tema (*Aspetto → Temi*) e lanciare `wp lavolta pages install` (senza SSH/WP-CLI oggi non c'è un equivalente dal pannello);
2. copiare `wp-content/plugins/lavolta-core/dropins/db-error.php` in `wp-content/db-error.php`, e ricopiarlo quando cambia dopo un aggiornamento (Salute del sito e `doctor` lo segnalano);
3. in *Impostazioni → Lettura* lasciare spenta la visibilità ai motori di ricerca solo durante le prove: prima del lancio va accesa;
4. `LAVOLTA_HSTS_MAX_AGE` in `wp-config.php` solo quando HTTPS funziona su tutto il dominio.

In sviluppo `db-error.php` è montato da `docker-compose.yml` (in sola lettura): dopo averlo modificato ricreare i contenitori (`docker compose up -d --force-recreate wordpress`).

### Passo di installazione: nome pubblico dell'amministratore (fase WP 2)

WordPress crea l'account con nome pubblico e indirizzo autore uguali al nome utente. Dopo aver creato l'amministratore, cambiarli:

```bash
wp user update NOME_UTENTE --display_name="Agriturismo La Volta" --user_nicename=agriturismo --skip-email
```

Senza WP-CLI, il nome pubblico si cambia da *Profilo → Nickname* e *Nome pubblico da mostrare*; l'indirizzo autore (`user_nicename`) solo dal database. Nei feed il plugin stampa comunque il nome del sito al posto dell'autore e le pagine autore rispondono 404.

### Email, SMTP e cron del plugin (fase WP 2)

#### Costanti di `wp-config.php`

Vanno prima della riga «That's all, stop editing!». I valori qui sono segnaposto: le credenziali vere si scrivono solo nel `wp-config.php` dell'hosting, mai nel repository.

```php
define('LAVOLTA_SMTP_HOST', 'smtp.example.com');
define('LAVOLTA_SMTP_PORT', '587');
define('LAVOLTA_SMTP_ENCRYPTION', 'tls');          // tls (STARTTLS), ssl (TLS implicito) oppure none
define('LAVOLTA_SMTP_USERNAME', 'utente');
define('LAVOLTA_SMTP_PASSWORD', 'password');
define('LAVOLTA_SMTP_TIMEOUT', '10');              // secondi
define('LAVOLTA_MAIL_FROM_ADDRESS', 'info@example.com');
define('LAVOLTA_MAIL_FROM_NAME', 'Agriturismo La Volta');
define('LAVOLTA_MAIL_ADMIN_ADDRESS', 'titolare@example.com');   // riceve le nuove richieste
define('LAVOLTA_SECRET', 'una-lunga-stringa-casuale');          // cifra le chiavi dei limiti di tentativi e, dalla fase 3, i token dei moduli pubblici
define('DISABLE_WP_CRON', true);                   // solo se si aggiungono le DUE righe di crontab qui sotto
```

- Le stesse costanti `LAVOLTA_SMTP_*` e `LAVOLTA_MAIL_FROM_*` valgono anche per le email di WordPress (recupero della password). Senza `LAVOLTA_SMTP_HOST` le email del plugin restano in coda e WordPress usa il suo invio predefinito.
- Facoltative, solo sviluppo: `LAVOLTA_MAIL_TRANSPORT` (`smtp`, predefinito, oppure `log`, rifiutato in produzione) e `LAVOLTA_MAIL_LOG_DIR` (predefinita `wp-content/lavolta-storage/mail`).
- Le email di WordPress non passano dalla coda del plugin: se il server SMTP è spento non vengono ritentate (si chiede di nuovo il recupero). Quelle di richieste e prenotazioni restano in coda e si riprovano da **Sistema → Email**, da `wp lavolta mail:send` o dal cron.

#### Coda da riga di comando

```bash
wp lavolta mail:send [--limit=20]                                            # con WP-CLI
php wp-content/plugins/lavolta-core/bin/send-queued-mail.php [--limit=20]     # senza WP-CLI
```

Inviano le email in coda e quelle da ritentare già scadute. La cartella `bin/` ha un `.htaccess` che nega l'accesso dal web (Apache e LiteSpeed; con altri server va negata nella configurazione) e lo script rifiuta comunque di girare fuori dalla riga di comando.

Serve il PHP **da riga di comando** (`php-cli`). Con il binario CGI (`php-cgi`, che su alcuni hosting è il `php` del cron) lo script non invia nulla: scrive il motivo su STDERR ed esce con codice 1. In quel caso indicare nel cron il percorso esplicito del binario CLI (`php -v` deve dire `(cli)`).

#### Crontab sull'hosting

L'invio subito dopo una conferma o un rifiuto **non** dipende dal cron: il cron serve per le riprove automatiche. Se si imposta `DISABLE_WP_CRON`, servono **entrambe** le righe: senza la seconda si fermano anche le attività di WordPress (aggiornamenti automatici compresi).

```cron
# email in coda, ogni 5 minuti
*/5 * * * *  cd /percorso/del/sito && wp lavolta mail:send >/dev/null
# attività pianificate di WordPress, ogni 15 minuti
*/15 * * * * cd /percorso/del/sito && wp cron event run --due-now >/dev/null
```

Senza WP-CLI:

```cron
*/5 * * * *  /percorso/di/php-cli /percorso/del/sito/wp-content/plugins/lavolta-core/bin/send-queued-mail.php >/dev/null
*/15 * * * * /percorso/di/php-cli /percorso/del/sito/wp-cron.php >/dev/null
```

Il binario da riga di comando del cron deve essere 8.2 o superiore con `pdo_mysql` (sugli hosting condivisi il percorso può essere diverso: controllare nel pannello).

#### Export CSV

**Sistema → Export**: scarica richieste o prenotazioni. Chiede di nuovo la password (vale 5 minuti); poi si sceglie di nuovo cosa scaricare.
