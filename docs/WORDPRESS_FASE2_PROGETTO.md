# Fase WP 2 — progetto di dettaglio («Gestione» e accesso)

> Progetto di `wp-architect` del 2026-12-26, con le ipotesi controllate su WordPress 7.2 nel container. Ramo `fase-wp-02-gestione`.
> Le decisioni del §8 sono registrate in `docs/DECISIONS.md` («Decisioni fase WP 2»).

## 1. Struttura del codice

- **Codice puro** (coperto da `WordPressBoundaryTest`):
  - `src/Security/SessionPolicy.php`: 2 h di inattività, 12 h al massimo, orologio tornato indietro;
  - `src/Security/ReauthGuard.php`: con le interfacce `ReauthStore` e `PasswordChecker`;
  - `src/Security/LoginThrottle.php`: 5 tentativi in 15 minuti sopra `RateLimiter`;
  - `src/Security/OriginCheck.php` e `src/Http/InvisibleChars.php`;
  - `src/Admin/{Labels,ErrorMessages,EmailStatusText}.php`. `Labels::dateTime` deve usare `BusinessDay::timezone()`.
- **Codice che chiama WordPress, in `src/Wp/`:**
  - `Capability`: `lavolta_manage` all'amministratore, assegnata in `install()`, tolta in `uninstall.php`;
  - `Auth/{LoginGuard,SessionGuard,SessionData,Hardening,PasswordRules,WpReauthStore}`;
  - `Admin/{Menu,Page,Input,Flash,AdminUrl,View,helpers}` e `Admin/Pages/*`;
  - `Mail/Delivery`: `shutdown` → `DeferredWork::flush()`, link dell'admin per `MessageBuilder`;
  - `Cli`: in più `mail:send`.
- **Menu:** quattro voci di primo livello (Gestione, Listino, Sito, Sistema) con `lavolta_manage`.
  - In fase 2: Gestione (Home `lavolta`, `lavolta-richieste`, `lavolta-prenotazioni`, `lavolta-calendario`, `lavolta-blocchi`) e Sistema (`lavolta-email`, `lavolta-storico`, `lavolta-export`, `lavolta-accesso`).
  - `lavolta-conferma-password` è nascosta: si toglie dal menu con `remove_submenu_page` a priorità 999.
- **Indirizzi delle pagine:** `admin.php?page=<slug>` con `&id=N` e `&view=nuova|modifica|cancella|rifiuta|bozza`.
  - Filtri: `stato`, `appartamento`, `origine`, `dal`, `al`, `pagina`; il calendario usa `mese`.
  - Non usare mai `action` come nome di parametro.
- **Invio dei moduli:** il POST va alla pagina stessa ed è gestito in `load-{hook}`.
  - `verifyPost()` controlla, in ordine: metodo POST, `current_user_can('lavolta_manage')`, `wp_verify_nonce` (letto **solo** da `$_POST`) con l'azione e l'id, `OriginCheck`.
  - Niente `check_admin_referer`: legge `$_REQUEST`, quindi accetterebbe il nonce nella query string.
  - Se va a buon fine: messaggio flash e `wp_safe_redirect($url, 303); exit;`.
  - Le azioni senza campi da riscrivere, se falliscono, danno un flash e un redirect.
  - I moduli che falliscono vengono rimostrati con i valori scritti. Codici di risposta: 422 per la validazione; 409 per avvisi, versione vecchia, conflitti e `BusyException` (non 503: i proxy degli hosting lo sostituiscono con una loro pagina); 400 per filtri non validi; 404 per id inesistenti.
- **Messaggi flash:** nell'array del token di sessione (`lavolta_flash`, al massimo 5, letti una volta sola). Niente transient.

## 2. Template

- Si riusano i template di `templates/admin/`; sparisce `layout.php`.
  - `View::render()` stampa `<div class="wrap lavolta-admin"><h1>…</h1><hr class="wp-header-end">`, poi i flash, poi il contenuto.
- **Escaping:** `e()` con namespace (`use function LaVolta\Wp\Admin\{e, admin_link, nonce_field, field_error, invalid_attrs, old, row_version_field}`), con doppia codifica; `esc_url()` per i link.
- **Helper:** `url('/admin/…')` (126 chiamate) diventa `admin_link('richieste', ['id' => $id])`; `csrf_field()` diventa `nonce_field('azione', $id)`. Nei moduli GET dei filtri serve un campo nascosto `page`.
- **`assets/admin.css`:**
  - si carica solo sugli hook salvati da `Menu`;
  - le regole stanno sotto `.lavolta-admin`;
  - `notice` diventa `lv-notice`: il JavaScript di WordPress sposta ogni `div.notice` in cima alla pagina;
  - `row-actions` diventa `lv-row-actions`: WordPress la nasconde.

## 3. Sicurezza dell'accesso

| Punto | Hook | Dettaglio |
|---|---|---|
| Limite tentativi | `authenticate` (999), `wp_login_failed`, `wp_login` | Conta solo se i campi non sono vuoti. Al limite restituisce `WP_Error` anche sopra un utente valido. Registra prima e conta dopo, per resistere ai tentativi in parallelo. IP = `REMOTE_ADDR`. Se il database non risponde: fail-open con registrazione |
| Messaggio generico | `login_errors` | Stesso testo per utente sconosciuto e per password sbagliata |
| Password | `user_profile_update_errors`, `validate_password_reset` | `PasswordPolicy`; confronto con `wp_check_password`. WP-CLI aggira la regola: va documentato |
| Registrazione | `pre_option_users_can_register` | sempre `'0'` |
| XML-RPC | `xmlrpc_enabled`, `xmlrpc_methods`, `wp_headers`, `init` (0) | 403 |
| Password per le applicazioni | `wp_is_application_passwords_available` | false |
| `/wp/v2/users` | `rest_pre_dispatch` | 404 senza `list_users` (vale anche per `?rest_route=`) |
| `?author=` | `template_redirect` (1) | 404; niente sitemap degli utenti |
| Sessione 12 h | `auth_cookie_expiration` | 12 ore |
| Inattività 2 h | `attach_session_information`, `determine_current_user` (30), `init` (1) | Aggiornamento al massimo una volta al minuto, saltando AJAX, cron e CLI: l'heartbeat non tiene viva la sessione |
| Riautenticazione | dati del token di sessione | `lavolta_reauth_at` vale 5 minuti, solo in quella sessione. Pagina nascosta con destinazione validata. Limite 5 tentativi in 15 minuti |
| «Esci da tutti» | POST su `lavolta-accesso` | password, poi `destroy_others` |
| `/admin` | nativo di WordPress | richiede i permalink: serve un test |
| Intestazioni | `load-{hook}` | `X-Robots-Tag`, `Referrer-Policy`, `frame-ancestors 'self'`, `DONOTCACHEPAGE` |

## 4. Email e cron

- **SMTP:** `SmtpTransport` sopra il PHPMailer di WordPress.
  - Costanti `LAVOLTA_SMTP_HOST|PORT|ENCRYPTION|USERNAME|PASSWORD|TIMEOUT`, `LAVOLTA_MAIL_FROM_ADDRESS|FROM_NAME|ADMIN_ADDRESS|TRANSPORT|LOG_DIR`, `LAVOLTA_SECRET`.
- **Due correzioni:**
  - il link `APP_URL . '/admin/richieste/N'` in `MessageBuilder` (righe 68 e 235) passa a `admin_url('admin.php?page=lavolta-richieste&id=N')`;
  - un hook `shutdown` (1000) chiama `DeferredWork::flush()`.
- **Comandi:** `wp lavolta mail:send [--limit=20]` (il nome con i due punti va verificato), più `bin/send-queued-mail.php` per gli hosting senza WP-CLI, con un `.htaccess` di negazione.
- **Cron:** `DISABLE_WP_CRON` richiede **due** righe di crontab: le email ogni 5 minuti e `wp-cron.php` ogni 15. Altrimenti si fermano anche gli aggiornamenti automatici.

## 5. Test

- **Ambiente:** servizio `wordpress-test` su 127.0.0.1:8082, con lo stesso volume del codice di WordPress.
  - Database `agriturismo_wp_http_test`, prefisso `wph_`, `LAVOLTA_ENV=testing`, SMTP verso il server finto.
  - I test girano da un esecutore basato su `wpcli`, con il repository montato e `vendor/phpunit`.
- **Preparazione:**
  - creazione del database, `core install`, permalink `/%postname%`, attivazione del plugin, un utente con ruolo editor;
  - la classe base rifiuta di partire se il database non finisce con `_test` o se `siteurl` non corrisponde;
  - tra un test e l'altro si svuotano, via PDO, le tabelle del plugin, `rate_limit_hits` e `session_tokens`.
- **Login nei test:** GET `wp-login.php` (cookie di prova), poi POST con `log`, `pwd`, `testcookie`, `redirect_to`. Un helper DOM legge i campi del modulo. Le scadenze si simulano modificando il token nel database.
- **File da portare, per priorità:**
  1. `AdminAccessTest`
  2. `AdminCsrfTest`
  3. `AdminSessionTest`
  4. `AccountTest`, solo le parti su «esci da tutti» e riautenticazione
  5. `AdminActionsTest`
  6. `BookingToolsHttpTest`, senza simulatore e copia dei periodi
  7. `AdminMailTest`
  8. `AdminExportTest`
  9. `SecurityTest`, solo le parti sull'admin

  In più `ReauthGuardTest` e `AdminStyleTest`.
- **Test nuovi:**
  - limite dei tentativi, anche con 20 tentativi in parallelo;
  - XML-RPC, REST, enumerazione degli utenti;
  - heartbeat e durata della sessione;
  - riautenticazione legata al token;
  - un editor riceve 403 ovunque;
  - nonce di un'altra sessione o nella query string, `Origin` estraneo;
  - `/admin`;
  - `admin.css` assente dalla Bacheca;
  - invio delle email dopo la conferma senza cron, e link dell'admin nelle email;
  - `bin/` con 403 dal web;
  - `Labels` con il fuso giusto.
- `wp-phpunit` non serve in fase 2.

## 6. Blocchi

- **A — accesso, sicurezza, menu, cornice, flash, helper, infrastruttura dei test.**
  - Test: punti 1–4 del §5, `ReauthGuardTest`, `AdminStyleTest`, escaping, capability, tutto il §3.
  - Criterio di fine: tutti verdi; Unit, Integration e Concurrency come la baseline (1246 test, 2 fallimenti noti); nessun avviso PHP in `debug.log`.
- **B — richieste e prenotazioni**, compresa la bozza di cancellazione, l'hook `shutdown` e il trasporto `log` nel sito di test.
  - Test: richieste e prenotazioni in `AdminActionsTest`, `BookingToolsHttpTest`, `AdminMailTest`, escaping.
- **C — blocchi, calendario, storico, CSV, coda email, cron, SMTP**, più la documentazione.
  - Test: il resto della suite; un invio reale passa dal server SMTP finto attraverso il PHPMailer di WordPress.

## 7. Trappole

- **Barre aggiunte:** `$_POST`, `$_GET` e `$_COOKIE` arrivano con le barre di WordPress, quindi serve sempre `wp_unslash`. Niente `sanitize_text_field` sui testi liberi.
- **Nonce:** decadono dopo un nuovo accesso. Il modulo va rimostrato con un nonce nuovo, non con `wp_nonce_ays`.
- **Redirect:** qualsiasi output prima di `header()` lo rompe. Va sempre seguito da `exit`, con stato 303.
- **`admin-post.php`:** con un anonimo risponde 400, e lancia `admin_init` per tutti. Ogni handler deve controllare la capability da sé.
- **Nomi degli hook dei sottomenu:** dipendono dal titolo tradotto del menu padre, quindi vanno salvati, non scritti a mano.
- **Titolo delle pagine nascoste:** serve il filtro `admin_title`.
- **Ricorsione:** `determine_current_user` non deve chiamare funzioni sull'utente corrente.
- **`session_tokens`:** non si aggiorna in modo atomico. Riscriverlo al massimo una volta al minuto e rileggerlo prima di scrivere.
- **IP condiviso dietro un proxy:** un blocco vale per tutti. Da verificare con l'hosting.
- **`mod_php`:** l'invio delle email avviene durante la risposta. Con il server SMTP spento, la conferma può aspettare fino a circa 30 secondi.
- **`/admin`:** il reindirizzamento funziona solo con i permalink attivi.
