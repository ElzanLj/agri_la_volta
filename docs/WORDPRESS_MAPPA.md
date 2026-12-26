# Mappa del progetto per la migrazione a WordPress

> Ricognizione in sola lettura del 2026-12-26 (agente `wp-explorer`, verificata a campione). Base: commit `6b4e00a` (prompt 23).
> Serve a decidere l'architettura (`wp-architect`): **nessuna scelta è ancora approvata** (vedi `docs/DECISIONS.md`, «Migrazione a WordPress»).
> I suggerimenti «→ WP» sono ipotesi da valutare, non decisioni.

## 1. Database — 21 tabelle (migrazioni 0001–0014)

Convenzioni: intervalli `[check_in, check_out)`, importi in **centesimi interi**, `DATETIME` in UTC (`0001:8-11`).

| Tabella | Contenuto | Vincoli importanti | → WP (ipotesi) |
|---|---|---|---|
| `admin` | unico account, `session_version` | UNIQUE username | utenti WP + ruolo dedicato |
| `apartments` | 6 appartamenti seed (0002): capienza, minimo persone, bambini/animali, orari, «Da X» | UNIQUE slug, CHECK | CPT `apartment` + tabella/meta per i numeri |
| `apartment_translations` | descrizioni, regole, meta SEO per lingua | PK (id, locale) | meta per lingua / plugin lingue |
| `booking_requests` | richieste pubbliche (dati personali), `submission_key` | UNIQUE, CHECK stato/date/ospiti | **tabella custom** (mai CPT pubblico) |
| `bookings` | prenotazioni confermate/cancellate, origine, `row_version` | FK RESTRICT, CHECK; **nessun vincolo di non sovrapposizione** | tabella custom |
| `availability_blocks` | chiusure | CHECK end > start | tabella custom |
| `seasonal_rates` | tariffe per periodo, minimo notti | nessun vincolo di non sovrapposizione (controllo nel servizio) | tabella custom |
| `pricing_rules` | supplementi adulti/bambini/animali/soggiorno | CHECK | tabella custom |
| `audit_log` | storico | indici | tabella custom |
| `rate_limit_hits` | limiti tentativi | indice | tabella custom (i transient non sono contatori atomici) |
| `email_outbox` | coda email con tentativi | CHECK tipo/stato | tabella custom + cron |
| `site_settings` | riga unica: recapiti, avviso, orari, condizioni, tassa, preavviso | CHECK id = 1 e campi | opzione WP o tabella singleton |
| `media` | foto, alt IT/EN, provenienza | UNIQUE file_key, CHECK | libreria media WP + meta |
| `amenities`, `apartment_amenities` | servizi | UNIQUE nome | tassonomia `amenity` |
| `apartment_photos` | galleria ordinata | UNIQUE coppia | meta ordinata |
| `pages`, `page_translations` | 7 pagine fisse | CHECK chiave, bozza solo privacy/cookie | pagine WP |
| `page_sections`, `page_section_translations` | sezioni modificabili | CHECK | blocchi / pattern |
| `schema_migrations` | versioni | — | non serve (versione schema in opzione + `dbDelta`) |

## 2. Rotte pubbliche (`app/Site/Routes.php:13-28`)

| Pagina | IT | EN |
|---|---|---|
| home | `/` | `/en` |
| agriturismo | `/agriturismo` | `/en/the-farm` |
| appartamenti | `/appartamenti`, `/appartamenti/{slug}` | `/en/apartments`, `/en/apartments/{slug}` |
| dintorni | `/dintorni` | `/en/around-us` |
| contatti | `/contatti` | `/en/contact` |
| privacy / cookie | `/privacy`, `/cookie` | `/en/privacy`, `/en/cookies` |
| richiesta | `/richiedi-disponibilita` + `/appartamenti`, `/dati`, `/riepilogo`, `/invia`, `/ricevuta` | `/en/request-availability/...` |
| SEO | `/robots.txt`, `/sitemap.xml` (con hreflang) | — |

Redirect: `/dovesiamo` → `/dintorni` (301), barra finale tolta (301), host canonico (301).

**Flusso di richiesta:** 1) date e ospiti → 2) appartamenti disponibili con prezzo, motivo del rifiuto, date alternative ±3 giorni → 3) dati (FormToken) → 4) riepilogo (controllo origine, tempo minimo, honeypot, prezzo calcolato sul server) → 5) invio (limite 6/ora, deduplica `submission_key`, INSERT `pending`, email al gestore in coda, commit prima dell'invio) → 6) ricevuta (codice visibile 15 minuti). Solo l'admin conferma (lock sull'appartamento, controllo sovrapposizioni, rifiuto se «scaduta»).

## 3. Admin (`app/routes_admin.php`)

Guardie su tutto `/admin`: `no-store`/`noindex`, login obbligatorio, CSRF su ogni POST; i GET non modificano nulla.

- **Gestione:** home, richieste (conferma/rifiuto), prenotazioni (nuova, modifica, ripristino, cancellazione), bozza email di cancellazione, coda email, blocchi, calendario, storico, export CSV.
- **Listino:** tariffe, regole, copia periodi, simulatore.
- **Sito:** appartamenti (solo modifica: nessuna creazione/eliminazione), servizi, pagine e sezioni, foto, impostazioni.
- **Sistema:** account, cambio password, «esci da tutti», conferma password per le azioni delicate.

→ WP (ipotesi): menu del plugin con pagine admin, `admin-post.php` con nonce + `current_user_can`.

## 4. Logica di business da portare (`app/Domain`, `app/Service`)

- `StayDates`: massimo 60 notti, massimo 2 anni in avanti, preavviso. `GuestCounts` / `GuestRules`: capienza, minimo persone, bambini, animali.
- `PriceCalculator` / `PriceQuote`: segmenti di tariffa, «notte senza tariffa», **tariffa ambigua blocca il prezzo**, minimo notti = il massimo tra i periodi, regole `free_units` per notte o per soggiorno.
- `BookingService`: **unico punto di scrittura dell'occupazione**: READ COMMITTED, `SELECT … FOR UPDATE` sull'appartamento, controllo ripetuto sotto lock, nessuna transazione annidata (`TransactionRunner`), timeout lock 10 s, deadlock → `BusyException`.
- `PricingConfigService`: CRUD con avvisi, copia periodi, buchi di copertura, regole che si sommano.
- `AlternativeDates`, `StaySimulator`, `BusinessDay` («oggi» = Europe/Rome), `RowVersion` (blocco ottimistico), `AuditLog`, `PersonalDataService` (export/cancellazione/purge), `ConsistencyChecker`.

→ WP (ipotesi): il dominio (`app/Domain`) è PHP puro e si può portare quasi invariato nel plugin con i suoi test unitari; i repository passano da PDO a `$wpdb` (o a un PDO dedicato), mantenendo le transazioni InnoDB.

## 5. Sicurezza attuale da riprodurre

Login con limite 5/15 min, password minima 12 caratteri, sessione legata all'hash e a `session_version`, CSRF + controllo origine, riautenticazione 5 min, rate limit in database, FormToken HMAC + honeypot + tempo minimo, intestazioni (CSP, X-Frame-Options, Permissions-Policy, COOP, HSTS facoltativo), limite del corpo 1 MB (12 MB per le foto), `.htaccess` di negazione.

## 6. Contenuti e lingue

- Testi fissi: `content/it.php` e `content/en.php` (circa 200 chiavi ciascuno, stesse chiavi, verificato da test) → file di traduzione `.po/.mo` o stringhe del plugin/tema.
- 7 pagine con sezioni; privacy e cookie in bozza; sezioni «[DA VERIFICARE]»/«[DA SCRIVERE]» nascoste.
- IT senza prefisso, EN con `/en/`, **nessuna traduzione automatica**. → WP: plugin multilingua o soluzione propria; **da decidere**.
- Testi delle email scritti nel codice (`app/Mail/MessageBuilder.php`).

## 7. Foto

Upload controllato (firma del contenuto, MIME, massimo 10 MB e 40 Mpx), master senza metadati in `storage/media/` (fuori dalla radice web), varianti 480/800/1200/1600 WebP+JPEG in `public/media/<aa>/`, alt IT obbligatorio, provenienza dichiarata, quota 1500 MB. Oggi ci sono solo foto di prova. → WP: libreria media con dimensioni registrate; resta da decidere come conservare la rimozione dei metadati GPS.

## 8. Email

| Tipo | Quando | Destinatario |
|---|---|---|
| `new_request_admin` | richiesta pubblica inviata | gestore |
| `request_confirmed` | conferma dell'admin | ospite IT/EN |
| `request_rejected` | rifiuto dell'admin | ospite |
| `cancellation` | solo dopo la bozza modificata e inviata a mano | ospite |

Coda con 4 tentativi (attese di 5/30/120 minuti), invio dopo il commit, cron `bin/send-queued-mail.php`. → WP: `wp_mail` + SMTP, coda in una tabella, **cron di sistema** (WP-Cron non è affidabile con poco traffico).

## 9. Test

Unit 24 file, Integration 33, Http 25, Concurrency 4 (1832 test dichiarati in `SESSION_STATE`; `COMMANDS.md:116` dice ancora 763: da correggere). → WP: portare per primi i test di dominio e di concorrenza.

## 10. Configurazione

Variabili `.env.example`: APP_*, DB_*, MAIL_*/SMTP_*, WHATSAPP_*, PUBLIC_*, APP_SECRET, PUBLIC_FORM_MIN_SECONDS, HSTS_MAX_AGE, DATA_RETENTION_MONTHS (`MEDIA_STORAGE_PATH`/`MEDIA_PUBLIC_PATH` sono lette dal codice ma mancano dall'esempio). Docker solo per lo sviluppo (PHP + MariaDB 10.11). Comandi in `bin/` → WP-CLI.

## 11. Rischi della migrazione (fatti verificati)

1. **CHECK constraint** ovunque: `dbDelta` non li gestisce bene → validazione applicativa e/o `ALTER TABLE` separati.
2. **Non sovrapposizione garantita solo dal codice**: servono InnoDB, transazione e `FOR UPDATE`; `$wpdb` lavora in autocommit.
3. **Transazioni non annidabili**: gli hook di WordPress e di altri plugin non devono scrivere dentro la transazione.
4. **Fuso orario**: DB in UTC, «oggi» in Europe/Rome; WordPress ha la sua opzione `timezone_string`.
5. Date semiaperte `[check_in, check_out)` e **centesimi interi**.
6. **Blocco ottimistico** (`row_version`) su 9 tabelle.
7. **Email** dopo il commit + cron di sistema.
8. **Foto**: schema dei file diverso da quello degli allegati WP; metadati GPS da togliere.
9. **URL e SEO da preservare**: tutti i percorsi del §2, gli slug, `/dovesiamo`, la barra finale, hreflang, l'host canonico.
10. **Dati personali** in richieste e prenotazioni: non esporli; conservazione non ancora decisa.
11. **Accesso admin**: oggi c'è un account unico con sessioni proprie; in WP bisogna decidere ruolo, capability e limite dei tentativi di login.
12. **Intestazioni e CSP**: WordPress e i plugin caricano script inline; la CSP attuale (`script-src 'self'`) va rivista.
13. **Anti-spam e idempotenza** del modulo da ricreare (i nonce WP non bastano per i visitatori).
14. Dati mancanti del titolare (`docs/MISSING_DATA.md`) restano aperti.

## 12. Discrepanze trovate nei documenti

- Numero di test: 1832 (`SESSION_STATE.md`) contro 763 (`COMMANDS.md:116`).
- Il menu admin in `templates/admin/layout.php` è a elenco piatto, mentre la decisione D9 prevede quattro gruppi «realizzati nel prompt 25» (non ancora fatto: coerente).
