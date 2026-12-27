# Fase WP 4 — test portati, nuovi ed esclusi

Progetto: `docs/WORDPRESS_FASE4_PROGETTO.md`. Dominio, servizi e migrazioni non sono cambiati. Questa fase aggiunge il sito pubblico (indirizzi, tema, SEO, pagina di cortesia) e i test che lo provano.

## Come si eseguono

- Suite HTTP: `sh docker/wordpress-test/run.sh` (vedi `docs/COMMANDS.md`). Lo script attiva il tema, installa le 14 pagine, accende la visibilità ai motori di ricerca e riscrive le regole.
- Unit, Integration e Concurrency del plugin: comando di `docs/COMMANDS.md`, da root nel container `web`.

## Risultati

Eseguiti il 2026-12-27 sul codice finale della fase.

| Controllo | Esito |
|---|---|
| Suite HTTP sul sito 8082, ordine normale | 376 test, 8910 asserzioni, tutti superati |
| Suite HTTP, ordine casuale (seme 1798371638) | 376 test, 8910 asserzioni, tutti superati |
| Suite del plugin completa (unitari, integrazione, concorrenza) come root in `web` | 1424 test, 17126 asserzioni, 2 fallimenti, i due noti di `MediaServiceTest` (cartelle non scrivibili, che per root restano scrivibili) |
| `php -l` su plugin e tema | nessun errore |
| `wp lavolta doctor` sul sito di sviluppo 8081 | «Nessuna incoerenza trovata» |

`debug.log` del sito di prova: nessun avviso durante le suite (ogni test fallisce se ne trova). Dopo la prova a mano qui sotto contiene solo gli avvisi di mysqli prodotti dal database spento; `prepare.sh` lo azzera al giro successivo.

## Blocco A (indirizzi, pagine, superficie, intestazioni)

| File | Metodi | Origine |
|---|---|---|
| `tests/Unit/CanonicalHostTest.php` | 7 | `Unit/CanonicalHostTest`, invariato |
| `tests/Http/ExistingFixesTest.php` | 4 | `ExistingFixesTest` 26, 38, 48, 61 |
| `tests/Http/UrlRegressionTest.php` | 11 | `PublicPagesTest` 179 (barra finale) e 340 (tabella degli indirizzi); nuovi: un solo 301, altri indirizzi 404, maiuscole, 405, cache e indicizzazione, permalink |
| `tests/Http/WordPressSurfaceTest.php` | 6 | nuovo: indirizzi di WordPress 404, commenti rifiutati, HTML senza feed, `wp-json`, emoji, oEmbed, REST chiusa, barra e Customizer spenti, menu nascosti |
| `tests/Http/SecurityHeadersTest.php` | 2 | `SecurityTest` 20 e la parte HTTP di 56; `PublicPagesTest` 308 |
| `tests/Http/PageGuardTest.php` | 6 | nuovo: le 14 pagine non si spostano, non si cestinano; `pages install` e `check` |

Cambiati: `HardeningTest` (REST anonima 401 invece di 404 per gli utenti; «i feed non stampano il nome di accesso» diventa «i feed sono 404»), `HttpTestCase` (tabelle delle pagine e slug/genitore delle 14 pagine nel controllo «niente è cambiato»), `HttpClient`, `tests/Http/prepare.sh`.

## Blocco B (template del tema, grafica del mockup)

| File | Metodi | Origine |
|---|---|---|
| `tests/Support/Http/PublicSiteHttpTestCase.php` | - | base comune: appartamenti, testi, catalogo e impostazioni ripristinati dopo ogni test |
| `tests/Http/PublicPagesTest.php` | 24 | `PublicPagesTest` 35–263, 318 e, per il solo segnaposto, 290; `SiteSettingsTest` 434/487 (connessione del plugin rifiutata); nuovi: menu, maiuscole, file del tema, ricerca in home e riepilogo |
| `tests/Http/ContentImportHttpTest.php` | 5 | `ContentImportHttpTest` 46–114 |
| `tests/Http/PageContentHttpTest.php` | 6 | `PageContentHttpTest` 127, 144, 511, 616 e le parti pubbliche dei testi del titolare |
| `tests/Http/ApartmentContentHttpTest.php` | 10 | `ApartmentContentHttpTest` 411, 504–627 |
| `tests/Http/PublicAdditionsTest.php` | 3 | `PublicAdditionsTest` 34 (parte pubblica), 65, 125 (parte Maps) |
| `tests/Http/SiteSettingsTest.php` | 10 | `SiteSettingsTest` 106, 162, 184, 193, 316–399 |
| `tests/Unit/PublicSiteUnitTest.php` | 21 | `PublicSiteUnitTest`; il controllo delle chiavi di testo e delle rotte legge tema e `src/Wp/Front` |
| `tests/Unit/ContrastTest.php` | 4 | `ContrastTest`, sui colori di `assets/site.css` del tema |
| `tests/Unit/ThemeBoundaryTest.php` | 2 | nuovo: niente dati, script, stili in linea o `esc_html` nel tema |
| `tests/Unit/ArchitectureGuardTest.php` | 10 | esteso all'escaping e agli indirizzi esterni del tema |

`ScopeTest` esclude la sola frase approvata «Nessun pagamento online».

## Blocco C (SEO, pagina di cortesia, controlli)

| File | Metodi | Origine |
|---|---|---|
| `tests/Http/PublicSeoTest.php` | 16 | `PublicSeoTest` 18–230, 274–310 (senza i passi del modulo) |
| `tests/Http/HreflangTest.php` | 2 | nuovo: le coppie delle pagine sono quelle della sitemap e sono reciproche; nessuna sulle pagine non indicizzabili |
| `tests/Http/SeoEndpointsTest.php` | 3 | nuovo: cache di un'ora, HEAD, `blog_public` = 0, appartamenti attivi nella sitemap |
| `tests/Http/PublicInputTest.php` | 1 | `SecurityTest` 122, sugli indirizzi e parametri di questa fase |
| `tests/Http/SiteChecksTest.php` | 4 | nuovo: `doctor`, Salute del sito, drop-in del sito di test uguale a quello del plugin e muto se richiesto direttamente |
| `tests/Http/SiteSettingsTest.php` | +2 | `SiteSettingsTest` 150 (LodgingBusiness), 434 (avviso e contatti con la connessione rifiutata; 503 anche sulla sitemap) |
| `tests/Http/PublicAdditionsTest.php` | +1 | `PublicAdditionsTest` 94 (dati strutturati dell'appartamento) |
| `tests/Unit/UnavailablePageTest.php` | 7 | nuovo: lingua dal percorso anche in sottocartella, intestazioni del 503, contatti dalla cache come testo, drop-in da riga di comando, CSP, HSTS (`SecurityTest` 56) |
| `tests/Unit/HeadTextTest.php` | 2 | nuovo: titolo e descrizione troncata a 155 caratteri |

`ArchitectureGuardTest` controlla anche `dropins/` (file di negazione, funzioni vietate).

### Database di WordPress spento: prova a mano

Non si può automatizzare: il database è lo stesso delle suite.

Eseguita il 2026-12-27 con `docker compose stop db`, poi `docker compose start db`. Il servizio `db` è condiviso da 8080, 8081 e 8082 e tiene i dati in un volume persistente: dopo il riavvio 8080 (`/`), 8081 (`/`, `/en`) e 8082 (`/`, `/en`) hanno risposto 200.

Sito 8082 (errori PHP non visibili, come va configurata la produzione):

| Indirizzo | Stato | Lingua |
|---|---|---|
| `/`, `/contatti`, `/robots.txt`, `/sitemap.xml`, `/wp-admin/`, `/wp-login.php` | 503 | italiano («Torniamo presto») |
| `/en`, `/en/contact`, `/en/apartments/rosa`, `HEAD /en` | 503 | inglese («We will be back soon») |

Su tutte: `Retry-After: 120`, `Cache-Control: no-store, max-age=0`, `X-Robots-Tag: noindex`, `Content-Type: text/html; charset=UTF-8`, CSP, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`. Nessun HSTS (richiesta in HTTP). La pagina non mostrava contatti (nessun `<li>`).

Sito di sviluppo 8081 (`WP_DEBUG` con errori a video): la pagina di cortesia compare con lingua e testi giusti, ma lo stato è **200** e mancano le nostre intestazioni, perché WordPress stampa gli avvisi di `mysqli_real_connect()` prima di caricare il drop-in. In produzione servono `WP_DEBUG` spento (WordPress in quel caso zittisce la chiamata) o almeno `WP_DEBUG_DISPLAY` spento e `display_errors` spento: da controllare nella guida di installazione (fase 7).

WP-CLI con il database spento (`wp option get siteurl`): esce con codice 1 per un errore fatale del nucleo (`Call to undefined function wp_cache_get()`) sollevato prima che il drop-in venga caricato. Il ramo da riga di comando del drop-in è quindi coperto solo dal test unitario.

## Esclusi

| Test del vecchio sito | Motivo |
|---|---|
| `ApartmentContentHttpTest` 425, 452, 463, 479, 647; `PageContentHttpTest` 555, 583, 597 | foto: fase WP 6 |
| `PageContentHttpTest` 106–493 (parti admin), 518, 543, 633, 648; `ContentImportHttpTest` 126, 141, 146 | pagina admin «Pagine»: fase WP 6 |
| `PublicPagesTest` 290 e 318 (passi della richiesta); `PublicSeoTest` 248; `PublicRequestFlowTest`, `PublicAntispamTest`, `AlternativeDatesHttpTest`, `EndToEndTest`; `SecurityTest` 160, 179, 215; `ExistingFixesTest` 84–202 | modulo pubblico: fase WP 5 |
| `ExistingFixesTest` 68 | senza `APP_URL` non c'era redirect: in WordPress l'indirizzo del sito non è mai vuoto |
| `SiteSettingsTest` 408 | le variabili d'ambiente sono costanti fisse nel contenitore di prova: lo coprono gli unitari su `Contacts` (`SiteSettingsUnitTest`) |
| `SiteSettingsTest` 434, parte del pannello (503 «Il database non risponde») | con la sola connessione del plugin giù le pagine admin non hanno ancora un messaggio proprio: annotato in `docs/TODO.md` |
| `SecurityTest` 83 | servirebbe un innesco di errore solo per i test |
| `PublicAdditionsTest` 74 (errori del modulo admin dei servizi a testo libero) | il campo non esiste più dal prompt 20 |

## Aspettative cambiate rispetto al vecchio sito

| Vecchio sito | Plugin e tema | Perché |
|---|---|---|
| `Disallow: /admin` | anche `Disallow: /wp-admin/` con `Allow: /wp-admin/admin-ajax.php` | indirizzo del pannello di WordPress |
| Database spento: Contatti 200 | con il database di WordPress spento anche Contatti è 503 | WordPress senza database non arriva al plugin |
| CSP senza `'unsafe-inline'` | `style-src` ammette gli stili in linea | WordPress e la pagina di cortesia |
| HSTS predefinito con `APP_URL` https | solo con HTTPS e `LAVOLTA_HSTS_MAX_AGE` > 0 | decisione della fase 4 |
| Foglio di stile con regola `prefers-reduced-motion` | il test la richiede solo se c'è un movimento | il nuovo foglio non ne ha |
