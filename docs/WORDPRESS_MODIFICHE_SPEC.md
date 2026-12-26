# Modifiche a `docs/SPEC.md` e `AGENTS.md` per WordPress — APPROVATE E APPLICATE (2026-12-26)

> Fase 0 di `docs/WORDPRESS_ARCHITETTURA.md`. Approvate tutte dall'utente in chat il 2026-12-26 («Approvo tutto») e applicate a `docs/SPEC.md` e `AGENTS.md`; registrazione in `docs/DECISIONS.md` («Migrazione a WordPress»).
> Ogni modifica riporta il testo precedente («Prima») e quello in vigore («Dopo»).

## Cosa NON cambia

Restano invariati: nessun pagamento online (§3); nessun account o login per gli ospiti; richieste `pending` confermate solo dall'admin; nessuna sovrapposizione; prezzi ricalcolati sul server; intervalli `[check_in, check_out)`; il database come fonte primaria e l'email dopo; nessuna traduzione automatica; nessuna integrazione Novasol/Booking/Airbnb/iCal; hosting Linux condiviso con PHP e MySQL/MariaDB; nessun VPS, Node.js persistente o servizio cloud; migrazioni SQL versionate; divieto di inventare dati.

---

## `docs/SPEC.md`

### S1 — Preambolo (riga 15)

**Prima:**
> Non introdurre framework, servizi cloud, microservizi, container, code, database esterni o infrastrutture aggiuntive se non sono realmente necessarie.

**Dopo:**
> Il sito è costruito su **WordPress** (decisione dell'utente del 2026-12-26: il titolare modifica le pagine da solo, la piattaforma è standard e si potranno aggiungere plugin). Oltre a WordPress, non introdurre altri framework, servizi cloud, microservizi, container in produzione, database esterni o infrastrutture aggiuntive se non sono realmente necessari.

### S2 — §1 Hosting e infrastruttura (dopo la riga 57)

**Aggiunta:**
> Requisiti minimi dell'hosting: PHP 8.2 o successivo con estensioni `pdo_mysql`, GD o Imagick con supporto WebP, `fileinfo`; MariaDB 10.6+ o MySQL 8.0.16+ (motore InnoDB); **cron di sistema** (l'invio delle email non deve dipendere da WP-Cron); preferibilmente accesso SSH con WP-CLI. Una cache di pagina dell'hosting deve rispettare `DONOTCACHEPAGE` / `Cache-Control: no-store`: va verificato prima della pubblicazione.

### S3 — §2 Architettura tecnica (righe 105–114)

**Prima:**
> Non imporre un framework se non necessario.
>
> È possibile utilizzare: Composer; librerie PHP mature; JavaScript moderno; CSS moderno; strumenti di build utilizzati soltanto durante lo sviluppo.

**Dopo:**
> La piattaforma è WordPress, organizzata così:
>
> - un **plugin su misura** (`lavolta-core`) con tutta la logica (disponibilità, prezzi, regole, richieste, prenotazioni, email, foto, area amministrativa). Il dominio e i servizi non chiamano funzioni di WordPress e usano una connessione PDO propria per le transazioni;
> - un **tema classico/ibrido** (`lavolta`) per la presentazione; il titolare modifica il contenuto delle pagine con l'editor a blocchi, dentro sezioni bloccate;
> - **nessun plugin di terze parti** nel flusso di prenotazione o nell'area amministrativa. Altri plugin si possono aggiungere in futuro solo se non toccano quel flusso, dopo averne verificato l'effetto su sicurezza, cache e prestazioni.
>
> È possibile utilizzare: librerie PHP mature (quelle incluse in WordPress, come PHPMailer, hanno la precedenza); JavaScript moderno; CSS moderno; strumenti di build e Composer soltanto durante lo sviluppo. In produzione non serve `vendor/`.

### S4 — §14 Area amministrativa (righe 368–374)

**Prima:**
> Crea una sezione: `/admin` […] È previsto un unico account amministratore condiviso.

**Dopo:**
> L'area amministrativa è il pannello di WordPress (`/wp-admin`), con un menu «La Volta» (Gestione · Listino · Sito · Sistema). `/admin` reindirizza a `/wp-admin`.
>
> È previsto un **unico account amministratore WordPress condiviso** (rischio accettato: l'account d'uso quotidiano ha pieni poteri; compensato da password robusta, limite di tentativi, sessione di 2 ore di inattività e 12 ore al massimo, modifica dei file disattivata, aggiornamenti automatici di sicurezza e backup).

Il resto del §14 (elenco delle funzioni, nessuna registrazione pubblica) resta invariato.

### S5 — §21 Pagine pubbliche (riga 555)

**Prima:** `- /admin`

**Dopo:** `- /admin (reindirizza al pannello di WordPress; non indicizzata)`

Aggiunta in fondo al §21:
> Gli indirizzi italiani e inglesi in uso al 2026-12-26 (`docs/WORDPRESS_MAPPA.md` §2) restano identici; `/dovesiamo` reindirizza a `/dintorni`. Archivi, feed, ricerca, commenti e pagine degli allegati di WordPress sono disattivati.

### S6 — §28 Sicurezza (dopo la riga 717)

**Aggiunta all'elenco:**
> - nonce di WordPress e controllo della capability su ogni azione amministrativa;
> - XML-RPC, password per le applicazioni ed enumerazione degli utenti disattivati;
> - limite dei tentativi di accesso al pannello;
> - modifica di temi e plugin dal pannello disattivata (`DISALLOW_FILE_EDIT`);
> - aggiornamenti automatici di sicurezza per WordPress e plugin, con un controllo mensile.

### S7 — §30 Database (righe 739–756)

**Prima (estratto):** `- admin;` […] `Utilizza migrazioni SQL versionate.`

**Dopo:**
> L'account amministratore è un utente WordPress (la tabella `admin` non serve). Le altre strutture sono tabelle del plugin con il prefisso di WordPress (`wp_lavolta_…`). Le pagine sono pagine WordPress e le foto sono allegati della libreria media.
>
> Utilizza migrazioni SQL versionate gestite dal plugin (non `dbDelta`), con vincoli CHECK e chiavi esterne.

### S8 — §35 Configurazione (righe 822–839)

**Prima:**
> Crea un file di esempio, ad esempio: `.env.example` senza credenziali reali.

**Dopo:**
> La configurazione di produzione sta in `wp-config.php` (database, chiavi di WordPress, costanti `LAVOLTA_*` per SMTP, mittente, segreto dei moduli, fuso orario, numero WhatsApp, ambiente). Il repository contiene un esempio (`wp-config-sample` del progetto o `.env.example` per lo sviluppo) **senza credenziali reali**.

---

## `AGENTS.md`

### A1 — Vincoli assoluti (dopo la riga 40)

**Aggiunta:**
> - Piattaforma **WordPress**: plugin su misura `lavolta-core` (logica e admin) + tema classico/ibrido `lavolta`. Nessun plugin di terze parti nel flusso di prenotazione o nell'admin.

### A2 — Vincoli di prodotto («Unico account amministratore condiviso»)

**Dopo:**
> - Unico account amministratore WordPress condiviso; nessuna registrazione pubblica.

### A3 — «SMTP tramite variabili d'ambiente»

**Dopo:**
> - SMTP tramite costanti in `wp-config.php` o variabili d'ambiente; mai credenziali reali nel repository, nel database (opzioni di WordPress) o nei log.

### A4 — Guardrail di fase

**Aggiunta all'elenco dei file da non aprire o stampare:** `wp-config.php` (tranne l'esempio senza credenziali), `wp-content/uploads` con foto reali, i dump del database WordPress.

### A5 — Architettura: principi (riga 140)

**Aggiunta:**
> Il dominio (`src/Domain`), i repository e i servizi non chiamano WordPress (`do_action`, `apply_filters`, `wp_*`, `get_option`, `$wpdb`): lo verifica un test statico. L'unico codice di collegamento è in `src/Wp/`.

### A6 — Database e concorrenza

**Aggiunta:**
> - Le operazioni sull'occupazione usano la connessione PDO del plugin (UTC, strict mode, READ COMMITTED, `SELECT … FOR UPDATE` sull'appartamento) e mai `$wpdb`; nessun hook di WordPress dentro una transazione.
> - «Oggi» si calcola con il fuso esplicito del plugin (`LAVOLTA_TIMEZONE`, predefinito Europe/Rome), mai con il fuso predefinito di PHP (WordPress lo forza a UTC).

### A7 — Sicurezza minima

**Aggiunta:**
> In WordPress: `check_admin_referer` + `current_user_can` su ogni azione, sanitizzazione in ingresso, `esc_*` in uscita; per i moduli pubblici, token HMAC propri (i nonce di WordPress non proteggono i visitatori anonimi) e pagine del flusso mai in cache.

---

## Decisioni precedenti superate (da segnare in `docs/DECISIONS.md` all'approvazione)

- **P1** (PHP senza framework) → WordPress.
- **P2** (Composer per PHPMailer) → PHPMailer incluso in WordPress; Composer solo in sviluppo.
- Sessioni in `storage/sessions` e account nella tabella `admin` → sessioni e utenti di WordPress.
- `/admin` come area propria → pannello di WordPress con reindirizzamento.
