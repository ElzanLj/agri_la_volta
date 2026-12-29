# Architettura WordPress — APPROVATA (2026-12-26; scelte in `docs/DECISIONS.md`)

> Proposta di `wp-architect` del 2026-12-26, basata su `docs/WORDPRESS_MAPPA.md`; i punti sul fuso orario e sulla connessione sono stati verificati nel codice.
> Tutte le domande del §9 hanno risposta (2026-12-26, in `docs/DECISIONS.md`): consigliata ovunque tranne la 5 (un solo amministratore, quindi nessun ruolo «Gestore»). `docs/SPEC.md` e `AGENTS.md` sono stati aggiornati su approvazione dell'utente (`docs/WORDPRESS_MODIFICHE_SPEC.md`). In caso di differenze vale `docs/DECISIONS.md`.

## 0. Cose emerse dalla lettura del codice che cambiano la proposta

- **Il dominio non dipende da nessun framework:** `app/Domain` usa solo `DateTimeImmutable`, `DateTimeZone` e `RuntimeException`. Servizi e repository usano `PDO` (40 file).
- **Primo bug se si porta il codice così com'è: «oggi».** `BusinessDay.php:20` e `Labels.php:82` usano `date_default_timezone_get()`, che oggi vale Europe/Rome solo perché lo imposta `bootstrap.php:34`. WordPress forza UTC. Esempio: il 10 agosto alle 00:30 in Italia sono le 22:30 UTC del 9, quindi con preavviso 1 un arrivo il 10 verrebbe accettato. → Fuso esplicito, e il plugin non chiama mai `date_default_timezone_set`.
- **Il database dipende dalla sessione:** `DEFAULT CURRENT_TIMESTAMP` e `NOW()` (`PageAdminService.php:87`) funzionano solo perché `Connection.php:52-53` imposta `time_zone = '+00:00'` e lo strict mode. `$wpdb` toglie lo strict mode, non lancia eccezioni e non espone i codici 1205/1213.
- **Il sito non è mai stato pubblicato:** non ci sono prenotazioni reali da migrare, e gli URL nuovi non sono ancora indicizzati. Per la SEO conta solo `/dovesiamo` del vecchio sito.
- **`FormToken` contiene l'ora di emissione:** se una cache dell'hosting serve la pagina con il token dentro, il modulo smette di funzionare. → Le pagine del flusso non vanno mai in cache.

## 1. Struttura

Un plugin con tutta la logica e un tema sottile per la presentazione. **Correzione della proposta iniziale: tema classico/ibrido, non tema a blocchi.**

```
wp-content/plugins/lavolta-core/        namespace LaVolta\   prefisso lavolta_
  lavolta-core.php, uninstall.php (non cancella i dati senza una costante esplicita)
  migrations/0001_schema.sql (+ CHECKSUMS)   content/it.php, en.php
  templates/admin/…, templates/public/request/…   assets/      # public/request: superato, i passi sono nel tema (fase WP 5)
  src/Domain/      ← app/Domain invariato (cambia solo il namespace)
  src/Database/    Connection (PDO da wp-config), TransactionRunner, Migrator, RowVersion, Tables
  src/Repository/  src/Service/  src/Mail/  src/Media/  src/Security/  src/Support/
  src/Wp/          l'unico codice che chiama WordPress: Plugin, Roles, Admin\, Front\, Cli\, Cron, Privacy, SiteHealth
  tests/Unit, Integration, Concurrency, Http
wp-content/themes/lavolta/               tema classico + theme.json
  header.php, footer.php, front-page.php, page.php, 404.php, template-parts/, assets/site.css (lo schema «Sezione» è registrato dal plugin, fase WP 6)
```

- **Riuso quasi invariato:** Domain, Repository, Service, Database, Support, RateLimiter, PasswordPolicy, FormToken, MessageBuilder, Media, testi; test Unit, Integration e Concurrency (cambiano il namespace e il prefisso delle tabelle).
- **Da riscrivere:** Router, Request/Response, middleware, Session/AdminAuth, controller (diventano pagine admin + `admin-post`), template pubblici (diventano template del tema), `bin/*` (diventa WP-CLI), i 25 file di test HTTP.

| Decisione proposta | Alternative scartate | Motivo |
|---|---|---|
| Plugin su misura `lavolta-core` | Plugin di prenotazione di terzi (MotoPress, WP Hotel Booking…) | Nessuno copre le regole attuali (centesimi, tariffa ambigua, minimo notti = massimo tra i periodi, `free_units`, conferma sotto lock, coda dopo il commit); molti spingono verso i pagamenti online, che sono vietati; si perderebbero i test |
| Dominio separato da WordPress (`src/Wp` è l'unico punto di contatto) | Logica dentro gli hook | Testabile senza WP; nessun hook dentro le transazioni |
| **Tema classico/ibrido** + `theme.json` | Tema a blocchi (FSE) | Il titolare non può rompere intestazione e template; si riusano i template accessibili; CSP migliore |
| Nessuna API REST propria | REST per il flusso e l'admin | Tutto server-side, meno superficie esposta |

## 2. Dati (prefisso `{$wpdb->prefix}lavolta_`)

| Tabella attuale | Destinazione |
|---|---|
| `admin` | utente WP amministratore con la capability `lavolta_manage` (decisione «Account», nessun ruolo dedicato) |
| `apartments`, `apartment_translations` | **tabelle custom** (bersaglio di `FOR UPDATE` e delle FK) |
| `booking_requests`, `bookings`, `availability_blocks`, `seasonal_rates`, `pricing_rules`, `audit_log`, `rate_limit_hits`, `email_outbox` | tabelle custom |
| `site_settings` | tabella custom singleton (le opzioni WP non hanno `row_version` né CHECK) |
| `media` | tabella custom come registro (testo alternativo IT/EN, provenienza, varianti); l'allegato di WordPress ne è lo specchio (`attachment_id`, fase WP 6) |
| `amenities`, `apartment_amenities`, `apartment_photos` | tabelle custom (`pre_delete_attachment` impedisce di cancellare una foto in uso) |
| `pages`, `page_translations` | pagine WP, una per lingua, meta `_lavolta_page_key` / `_lavolta_locale` |
| `page_sections` (+ traduzioni) | blocchi nello schema bloccato `contentOnly` `lavolta/section`, letti come dati dal plugin (`Front/BlockContent`); le sezioni «[DA VERIFICARE]» sono nascoste (classe `lv-hidden`) e il lettore le salta |
| `schema_migrations` | tabella del plugin + opzione `lavolta_db_version` |

| Decisione proposta | Alternative scartate | Motivo |
|---|---|---|
| **Migratore proprio** (quello attuale con `{prefix}` e `GET_LOCK`) all'attivazione, all'aggiornamento e con `wp lavolta migrate` | `dbDelta` | `dbDelta` non gestisce FK, CHECK e ALTER mirati; `AGENTS.md` chiede SQL versionato |
| Schema consolidato (`0001` = stato finale della 0014) + seed | Portare le 14 migrazioni | Non esiste un database di produzione |
| CHECK nel `CREATE TABLE` e nella validazione del servizio | Solo validazione applicativa | Doppia protezione; la versione minima del DB si controlla in Salute del sito |
| Importazione con `wp lavolta import` | A mano | Riproducibile; cosa importare dipende dalla domanda 8 |

## 3. Prenotazioni e concorrenza

| Decisione proposta | Alternative scartate | Motivo |
|---|---|---|
| **Connessione PDO dedicata** (credenziali da `wp-config`, `parse_db_host`), con `time_zone` UTC e strict mode; `TransactionRunner` invariato | Transazioni su `$wpdb` | Strict mode tolto, nessuna eccezione, niente 1205/1213; gli hook di terzi finirebbero dentro la transazione |
| Regola «niente WordPress dentro dominio e servizi» verificata da un test statico | Fidarsi della revisione | Rende controllabile il rischio delle transazioni annidate |
| `PostCommitNotifier` invariato | `wp_mail` dentro un hook | Il database resta la fonte primaria |
| `row_version` invariato sulle tabelle custom | — | — |
| «Oggi» = `BusinessDay` con `LAVOLTA_TIMEZONE` (predefinito Europe/Rome); avviso in Salute del sito se il fuso di WP è diverso | `wp_timezone()` come fonte | Un cambio involontario nelle impostazioni sposterebbe preavviso e scadenze |

Costo: due connessioni al database nelle richieste del plugin; `pdo_mysql` da verificare sull'hosting.

## 4. Admin

- **Pagine del plugin** (menu Gestione, Listino, Sito, Sistema) per tutti i dati strutturati; i moduli inviano in POST alla pagina stessa, gestiti in `load-{hook}` con capability, nonce letto solo dal corpo e controllo dell'origine (decisioni WP 2: niente `admin-post.php` né `check_admin_referer`), poi redirect (PRG); i GET non modificano nulla.
- **Editor di WordPress** solo per il contenuto delle 7 pagine.
- **Un solo account amministratore**, con la capability `lavolta_manage` (domanda 5: il ruolo `lavolta_gestore` non serve); `DISALLOW_FILE_EDIT`.
- **Accesso:** 5 tentativi / 15 min per IP (riuso di `RateLimiter`), password minima 12, XML-RPC e password per le applicazioni spenti, enumerazione degli utenti chiusa, sessione 2 h di inattività / 12 h al massimo, «esci da tutti» con `WP_Session_Tokens::destroy_all()`.
- **Riautenticazione:** password richiesta ogni 5 minuti per le azioni delicate, legata al token di sessione.
- Scartati Limit Login Attempts / Wordfence: poche righe sopra codice già testato, nessuna chiamata esterna.

## 5. Sito pubblico e lingue

- Permalink `/%postname%` senza barra finale; pagine IT al primo livello, EN figlie della pagina `en` (`/en/the-farm` nativo).
- Regole di riscrittura per `/appartamenti/{slug}`, `/en/apartments/{slug}` e i passi del modulo; slug sconosciuto → 404.
- Da spegnere: indovinare i 404 con un redirect, feed, archivi per autore e per data, ricerca, commenti, pagine degli allegati, oEmbed, emoji, sitemap native.
- Sitemap con hreflang, robots, meta, canonical e `/dovesiamo` → `/dintorni` generati dal plugin.
- Un test di regressione su tutti gli URL di `WORDPRESS_MAPPA.md` §2.

| Lingue: proposta | Alternative scartate | Motivo |
|---|---|---|
| **Soluzione propria minima** (meta di lingua e di traduzione, `switch_to_locale`, testi da `content/*.php`) | Polylang (traduzione della base di un CPT solo nella versione Pro a pagamento; regole di riscrittura in conflitto); WPML (a pagamento, pesante); TranslatePress (spinge alla traduzione automatica) | 2 lingue, 7 pagine fisse, appartamenti in tabella; URL identici a oggi; zero dipendenze. Polylang ha senso se il titolare creerà molte pagine nuove |

## 6. Modulo, email, foto, sicurezza

- **Modulo:** restano FormToken HMAC (`LAVOLTA_SECRET` in `wp-config`), honeypot, tempo minimo, controllo dell'origine, limite 6/ora, deduplica `submission_key`, ricevuta di 15 minuti. I nonce WP non vanno bene per i visitatori anonimi. **Obbligatori** `nocache_headers()`, `DONOTCACHEPAGE` e `no-store` su tutte le pagine del flusso (non su `/appartamenti`: come nel vecchio sito, deciso in fase 4).
- **Email:** `SmtpTransport` sopra il PHPMailer **incluso in WordPress** (la dipendenza Composer sparisce); credenziali in `wp-config`; coda invariata; **cron di sistema** ogni 5 minuti; `DISABLE_WP_CRON`. Scartato `wp_mail`: risponde solo vero/falso e i filtri di terzi possono modificare i messaggi.
- **Foto:** si caricano solo da «Sito › Foto» (gli altri ingressi di WordPress sono chiusi); controlli di `MediaService`, master ricodificato senza EXIF/GPS in `wp-content/lavolta-storage/media` (mai pubblico), varianti 480/800/1200/1600 WebP e JPEG in `uploads/lavolta/` (fase WP 6).
- **Intestazioni:** CSP pubblica senza nonce e senza `unsafe-inline`: un solo script del tema (`assets/site.js`) e nessuno stile in linea (`style-src 'self'; script-src 'self'; font-src 'self'`; fase 8, supera la scelta della fase 4); nell'admin solo `frame-ancestors`, `no-store`, `noindex`.

## 7. Test e sviluppo

- Docker: `wordpress:php8.2-apache` + `mariadb:10.11` + `wordpress:cli` (da approvare).
- Unit senza WP (si portano per primi); Integration e Concurrency con PDO **senza caricare WP**; Http a scatola nera contro WP nel container; `wp-phpunit` per ruoli e riscritture solo se approvato (compatibilità con PHPUnit 10 da verificare).
- `wp-env` scartato: richiede Node, e Docker c'è già.

## 8. Piano a fasi

0. **Decisioni e documenti:** risposte al §9; revisione di SPEC e AGENTS con consenso; righe in DECISIONS.
1. **Fondamenta del plugin:** ramo `fase-wp-01-fondamenta`, Docker con WP, scheletro del plugin, connessione PDO, prefisso, migratore + schema consolidato + seed, copia del dominio con namespace `LaVolta\`, fuso esplicito (+ test sulle 00:30), test «niente WP nel dominio», `wp lavolta migrate|status|doctor`. *Verifica:* l'attivazione crea le tabelle con CHECK e FK; Unit, Integration e Concurrency verdi come prima; disattivazione e riattivazione non toccano i dati.
2. **Admin «Gestione» e accesso:** ruolo, LoginGuard, sessione, riautenticazione, richieste, prenotazioni, blocchi, calendario, storico, CSV, coda email + cron + SMTP.
3. **Listino e configurazione:** tariffe, regole, copia, simulatore, impostazioni, appartamenti, servizi.
4. **Tema e URL:** tema, pagine IT/EN, riscritture, redirect, sitemap, hreflang, robots, 404, intestazioni.
5. **Modulo pubblico:** 6 passi *(superato: 4 passi, poi invio e ricevuta; vedi `WORDPRESS_FASE5_PROGETTO.md`)*, anti-spam, idempotenza, nocache, date alternative. *Verifica* anche con una cache di pagina attiva.
6. **Contenuti e foto:** schemi bloccati, importazione, pulizia EXIF/GPS (test su `uploads/`), gallerie.
7. **Rifinitura e consegna:** sicurezza, accessibilità, prestazioni, guida per l'hosting condiviso, matrice di accettazione; il vecchio `app/` va in archivio solo dopo l'approvazione.

## 9. Domande da decidere (raccomandazione in grassetto)

0. **Perché WordPress?** (a) il titolare vuole modificare le pagine da solo; (b) piattaforma standard per altri sviluppatori; (c) aggiungere plugin in futuro. — Va chiarito prima della Fase 1: orienta tutto il resto.
1. **Tema:** **(a) classico/ibrido**; (b) a blocchi con Editor del sito; (c) a blocchi con template bloccati.
2. **Modifica delle pagine:** **(a) editor a blocchi con sezioni bloccate**; (b) moduli del gestionale come oggi; (c) editor libero.
3. **Appartamenti:** **(a) moduli del plugin**; (b) CPT nell'editor.
4. **Lingue:** **(a) soluzione propria**; (b) Polylang gratuito; (c) WPML.
5. **Account:** **(a) «Gestore» limitato + account tecnico amministratore separato**; (b) un solo amministratore; (c) solo «Gestore».
6. **Aggiornamenti:** **(a) automatici + controllo mensile**; (b) a mano; (c) affidati all'hosting.
7. **Hosting:** **(a) condiviso con PHP 8.2+, MariaDB 10.6+/MySQL 8, `pdo_mysql`, GD/Imagick con WebP, cron, possibilmente SSH + WP-CLI**; (b) WordPress gestito; (c) VPS (escluso dai vincoli).
8. **Dati esistenti:** (a) importare testi e foto inseriti nel gestionale locale; (b) ripartire dai seed e dalla 0013. — Dipende da cosa c'è già nel database locale.
9. **URL:** **(a) mantenere quelli attuali**; (b) quelli predefiniti di WP con redirect.
10. **Foto:** **(a) libreria media con pulizia al caricamento**; (b) pipeline attuale separata.
11. **Dipendenze di sviluppo:** **(a) Docker WP subito, `wp-phpunit` dopo la Fase 4**; (b) tutto subito; (c) solo test a scatola nera.
12. **Sessione admin:** **(a) 2 h / 12 h come oggi**; (b) predefiniti di WP.
13. **Dati personali:** **(a) collegarsi agli strumenti privacy di WP**; (b) solo comandi del plugin. Il periodo di conservazione lo decide il titolare.

## 10. Rischi residui e cosa si perde

1. Superficie d'attacco e manutenzione di WordPress (login, XML-RPC, REST, plugin futuri, aggiornamenti).
2. CSP più debole (stili inline nel pubblico, nessuna CSP stretta nell'admin).
3. Identità visiva dell'admin (22b) solo nell'area dei contenuti: menu e cornice sono quelli di WP.
4. Pagine WP senza blocco ottimistico (si recupera con le revisioni).
5. Limiti strutturali sui contenuti da rifare con filtri al salvataggio.
6. I 25 file di test HTTP vanno riscritti; il conteggio dei test scende prima di risalire.
7. Bootstrap più pesante e due connessioni al database.
8. Cron di sistema indispensabile per le email.
9. Una cache dell'hosting che ignora `DONOTCACHEPAGE` romperebbe il modulo: da provare.
10. Da verificare: PHPUnit 10 con la suite WP, `pdo_mysql` e `GET_LOCK` sull'hosting, `redirect_canonical` senza barra finale su LiteSpeed.
11. Da approvare nella SPEC: P1, `/admin` → `/wp-admin`, account unico, Composer/PHPMailer, sessioni.
12. I dati mancanti del titolare restano aperti e non vanno inventati.

## 13. Fase 8 — sito finale del mockup (2026-12-29)

- **Contenuti:** ogni pagina è fatta di sezioni bloccate dell'editor (`Front/SectionKinds`); foto, servizi e luoghi sono blocchi a campi. Marchio, mappa, CIN e recapiti stanno nelle Impostazioni.
- **Foto e video:** video MP4 H.264/AAC in «Sito › Foto», ripuliti dalla posizione; ogni file ha uno stato dei diritti.
- **Modulo:** verifica disponibilità su una pagina (GET) e «Scriveteci» (POST) che crea una richiesta oppure un messaggio (`contact_messages`, pagina «Messaggi»). Sostituisce i quattro passi descritti nella fase 5.
- **Intestazioni:** CSP senza `unsafe-inline`; il tema ha un solo script e funziona anche senza.
