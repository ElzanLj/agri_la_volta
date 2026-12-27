# Fase WP 4 — progetto di dettaglio («Tema e URL»)

> Progetto di `wp-architect` del 2026-12-27 sul ramo `fase-wp-04-tema` (da `cb45274`). Verificato a campione: il tema non esiste ancora, `docker-compose.yml` monta solo il plugin, `WORDPRESS_ARCHITETTURA.md` §6 prevede la CSP con nonce, nel vecchio sito `no-store` c'è solo sui passi della richiesta (`RequestFlowController`). Le decisioni del §9 vanno in `docs/DECISIONS.md` («Decisioni fase WP 4») dopo l'approvazione; le risposte alle domande del §10 sono registrate lì.

## 0. Cosa c'è già e cosa no

- **Già nel plugin, da non toccare:** `src/Site/{Routes,Locale,LegacyRedirects,Seo,PageContent,ContentText,ApartmentContent,Amenities,Contacts,SiteSettings,SettingsCache,Text,Format,ImageSet}`, `ApartmentRepository::{listPublic,findPublicBySlug}`, `content/{it,en}.php`, `Hardening` (XML-RPC, utenti REST, `?author=`, sitemap utenti, autore nei feed). Tabelle `pages`/`page_sections` già popolate dal seed (0013).
- **Non c'è:** il tema; hook pubblici; pagine WP con meta; regole di riscrittura; `CanonicalHost`; il montaggio del tema in `docker-compose.yml` (volume `wp_core` condiviso da 8081 e 8082).
- **Fuori fase:** modulo pubblico (fase 5); foto, gallerie, schemi e pagina admin «Pagine» (fase 6).
- **Nessuna migrazione, nessuna modifica a dominio o servizi.**

## 1. Struttura: tema e plugin

**Regola:** il plugin decide *che cosa* risponde un indirizzo (rotta, lingua, stato, intestazioni, SEO); il tema decide *come appare*. Il tema non chiama PDO, `$wpdb` né servizi (test statico).

```
wordpress/wp-content/themes/lavolta/
  style.css            intestazione del tema
  functions.php        title-tag, html5, enqueue di site.css (ver = filemtime), nessuno script;
                       senza plugin: pagina minima 503 invece di un errore fatale
  theme.json           v3: palette = variabili di site.css; preimpostazioni predefinite spente;
                       contentSize 50rem, wideSize 70rem; nessuno stile (resta in site.css)
  header.php, footer.php           da templates/layout.php (head dal plugin con wp_head)
  front-page.php, page.php         → template-parts/page-{chiave}.php secondo _lavolta_page_key
  apartment.php                    rotta virtuale (template_include)
  request.php                      segnaposto della fase 4 (§5)
  404.php, index.php               index.php = ripiego che rende la 404
  template-parts/                  home, farm, around, contact, privacy, cookies, apartments, apartment,
                                   _apartment_card, _compare, _facts, _photo (segnaposto), _sections,
                                   error, unavailable
  assets/site.css, assets/favicon.svg, assets/.htaccess
```

**Riuso dei template:** copiati da `templates/public/*.php` e `templates/layout.php` con le stesse variabili; `View::capture('public/_x', $vars)` → `part('_x', $vars)` (helper del plugin: `locate_template` + `extract` EXTR_SKIP); `e()`, `t()`, `lurl()` da `LaVolta\Wp\Front`. Doppia codifica, mai `esc_html`.

**Plugin, codice nuovo in `src/Wp/Front/`:**

| File | Compito |
|---|---|
| `Rewrites.php` | Regole `top` generate da `Routes::PATHS` per `apartment` e le 6 rotte `request*`; query var `lavolta_route`, `lavolta_locale`, `lavolta_slug`; opzione `lavolta_rewrite_version` (flush solo all'attivazione o al cambio di versione) |
| `Pages.php` | Installa o ripara le 14 pagine, `show_on_front=page`; blocca slug, genitore, stato, cestino; `wp lavolta pages install\|check` |
| `Resolver.php` | `template_redirect` (2): richiesta → rotta, lingua, parametri; allowlist (§4), il resto 404 |
| `Redirects.php` | `template_redirect` (0), GET/HEAD, **un solo 301**: `LegacyRedirects`, poi `CanonicalHost`, poi barra finale |
| `Surface.php` | Funzioni di WordPress da spegnere (§4) |
| `Headers.php` | Intestazioni e CSP; `X-Robots-Tag`/`nocache_headers` per 404, 405, 503 e segnaposto |
| `Head.php` | Titolo, `wp_robots`, description, canonical, hreflang, OG, JSON-LD (logica spostata da `layout.php`) |
| `SeoEndpoints.php` | `robots_txt` e `/sitemap.xml` (`Seo::sitemap`) |
| `ViewData.php` | Dati per il tema (`PageContent`, `ApartmentContent`, `Contacts`, `SiteSettings`); `Connection::isUnavailable` → 503 |
| `helpers.php` | `e`, `t`, `lurl`, `part`, `asset` |

Altro: `src/Http/CanonicalHost.php` (copia invariata), `src/Site/UnavailablePage.php` (503 senza WordPress), `dropins/db-error.php`, controlli in Salute del sito e `doctor` (permalink, 14 pagine, pagina iniziale, tema, drop-in, `blog_public`). **URL di base da `home_url()`** (oggi `Url::useBasePath` legge `LAVOLTA_URL`, vuota in WP).

## 2. Mappa URL

### 2.1 Pagine (GET/HEAD; altri metodi → 405 con `Allow: GET, HEAD`)

| IT (= vecchio) | EN | Come |
|---|---|---|
| `/` | `/en` | pagina WP `home` come pagina iniziale (`/home` → 301 a `/`); EN pagina WP `en` |
| `/agriturismo` | `/en/the-farm` | pagina WP; EN figlia di `en` |
| `/appartamenti` | `/en/apartments` | pagina WP |
| `/appartamenti/{slug}` | `/en/apartments/{slug}` | regola; slug inesistente o non attivo → 404 nella lingua giusta |
| `/dintorni` | `/en/around-us` | pagina WP |
| `/contatti` | `/en/contact` | pagina WP |
| `/privacy`, `/cookie` | `/en/privacy`, `/en/cookies` | pagine WP |
| `/richiedi-disponibilita` | `/en/request-availability` | regola, segnaposto 200 `noindex` `no-store` (§5) |
| altri 5 passi della richiesta | equivalenti EN | regole registrate; in fase 4 **404**, gestore in fase 5 |
| `/robots.txt`, `/sitemap.xml` | — | filtro `robots_txt`; regola `^sitemap\.xml$` |

### 2.2 Redirect (un solo salto)

- `/dovesiamo`, `/DoveSiamo`, `/dovesiamo/` → 301 `/dintorni`.
- Barra finale: ogni percorso ≠ `/` con `/` finale → 301 senza barra.
- Host diverso da `home_url()` → 301 allo stesso percorso (tranne con `X-Forwarded-Host`).
- Nativi: `/admin` → `/wp-admin`, `/home` → `/`.

### 2.3 404 / 410 / 503

- **404** (pagina del tema, lingua dal percorso, `noindex`): feed, ricerca, autori, archivi, articoli, pagine WP senza `_lavolta_page_key`, allegati, `…/embed`, paginazione, `/wp-sitemap.xml`, `/favicon.ico`, percorsi sconosciuti, nessuna indovinata (`/en/agriturismo`, `/apartments`).
- **410: nessuno** (mai pubblicato).
- **503** (`Retry-After: 120`, `no-store`, `noindex`, contatti dalla cache delle impostazioni):
  1. cade solo la connessione PDO del plugin: 503 del tema su tutte le pagine tranne Contatti (200 con `content/*.php`, come oggi);
  2. database di WordPress spento: il plugin non si carica; il drop-in `wp-content/db-error.php` carica solo `bootstrap.php`, legge `SettingsCache` come testo e invia `UnavailablePage` IT/EN. Qui anche Contatti è 503;
  3. `.maintenance` nativo (fase 7).

## 3. Lingua

- Meta `_lavolta_page_key` + `_lavolta_locale` sulle 14 pagine; traduzione = stessa chiave nell'altra lingua; unicità garantita da `Pages::install`, controllata da `pages check`.
- Lingua: dal meta (pagine), dalla query var (rotte virtuali), da `Locale::fromPath` (404); `Locale::set()` in `template_redirect` (2).
- `switch_to_locale('en_US')` sulle rotte EN solo per le stringhe del core; testi pubblici da `Text::get`; `lang`, `og:locale`, hreflang dal plugin.
- hreflang `it`, `en`, `x-default` = IT, solo sulle pagine indicizzabili; stesse coppie nella sitemap.
- Selettore di lingua: link all'alternativa (stesso slug per l'appartamento); sulla 404 alla home dell'altra lingua.
- **Testi in fase 4:** da `PageContent::load` (seed 0013) con ripiego `content/*.php`; menu, piè di pagina, errori da `content/*.php`; recapiti, avviso, orari da `SiteSettings`/`Contacts`. **Il `post_content` delle pagine WP non si usa fino alla fase 6** (cambierà solo `ViewData::page()`); nell'editor delle 14 pagine un avviso lo dice.

## 4. Cosa spegnere, intestazioni, SEO

**Allowlist** (`Resolver`, `template_redirect` 2): passano solo rotte `lavolta_route`, pagine pubblicate con `_lavolta_page_key`, robots e sitemap; il resto `set_404()`, `status_header(404)`, `nocache_headers()`. Per le rotte virtuali `posts_pre_query` (vuoto) e `template_include`.

**Hook:** `do_redirect_guess_404_permalink` → false; via `feed_links`/`feed_links_extra`; commenti chiusi, supporto commenti tolto, `pre_comment_on_post` → 403, menu Articoli e Commenti nascosti; `wp_attachment_pages_enabled` → 0; oEmbed tolto (link, host js, endpoint REST); emoji tolte; testa e `Link` ripuliti (`wp_generator`, `rsd_link`, shortlink, `rest_output_link_*`, `adjacent_posts_rel_link_wp_head`, `rel_canonical` sostituito da `Head`); speculation rules → null; `wp_sitemaps_enabled` → false; barra di amministrazione e Customizer secondo le risposte del §10; permalink forzati a `/%postname%`; slug, genitore e cestino delle 14 pagine bloccati; REST anonima secondo il §10.

**Intestazioni (solo pubblico):**
- `Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'; object-src 'none'` (senza nonce: il pubblico non ha script; il JSON-LD non si esegue).
- Invariate da `app/Http/Response.php`: `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, `X-Permitted-Cross-Domain-Policies`; via `X-Powered-By`; HSTS solo con `is_ssl()` e `LAVOLTA_HSTS_MAX_AGE` > 0.

**SEO:** titolo «X – Agriturismo La Volta», description da `PageContent`/`Text` (appartamento: `meta_*` → descrizione breve → inizio testo); canonical `home_url()` + `Routes::path`, mai sulle `noindex`; `og:image` solo con foto reale (mai in fase 4); JSON-LD BreadcrumbList, LodgingBusiness solo con recapiti, Apartment solo con dati; `noindex` su 404, 405, 503 e segnaposto; `blog_public` = 0 → `noindex` ovunque e `Disallow: /`; robots = `Seo::robots` + `Disallow: /wp-admin/` + `Allow: /wp-admin/admin-ajax.php`; sitemap = `Seo::sitemap(home_url())`; `Cache-Control: public, max-age=3600` su entrambi.

## 5. Modulo pubblico in fase 4

- Pagine appartamento e contatti portate identiche (già contengono solo il pulsante «Richiedi disponibilità»).
- `/richiedi-disponibilita` (IT/EN): segnaposto `noindex` `no-store` con `h1` = `request.title`, recapiti di `contact.php` e una riga `[FASE 5]` (unica stringa nuova, da togliere in fase 5). Gli altri passi 404.
- In fase 5 cambia solo il gestore della rotta.

## 6. Test

**Ambiente:** montare il tema e il drop-in in `wordpress`, `wpcli`, `wordpress-test`, `wptests` (anche in `/repo`); `prepare.sh` con `wp theme activate lavolta`, `wp lavolta pages install`, `blog_public 1`, `wp rewrite flush`; `HttpTestCase::WATCHED` con le tabelle delle pagine e slug/genitore delle 14 pagine.

**Da portare:**

| Origine | Metodi | Blocco |
|---|---|---|
| `Unit/CanonicalHostTest` | 7 | A |
| `Http/ExistingFixesTest` | 26, 38, 48, 61, 68 | A |
| `Http/PublicPagesTest` | 35, 51, 66, 92, 106, 126, 139, 148, 168, 179, 187, 201, 233, 250, 263, 308, 318 (solo pagine e appartamento); 290 solo `request`; 340 → `UrlRegressionTest` | A/B |
| `Http/ContentImportHttpTest` | 46, 64, 82, 101, 114 | A/B |
| `Http/PublicAdditionsTest` | 34, 65, 74, 94, 125 | B |
| `Http/ApartmentContentHttpTest` | 411 (senza foto), 504, 513, 525, 547, 561, 580, 603, 611, 627 | B |
| `Http/SiteSettingsTest` | 106, 150, 162, 184, 316, 338, 345, 357, 371, 399; 434 e 487 sul «PDO del plugin rifiutato» | B/C |
| `Http/PageContentHttpTest` | 127, 144, 511, 616 | B |
| `Http/PublicSeoTest` | 18, 34, 60, 73, 84, 104, 121, 153, 166, 173, 213, 230, 274, 283, 298, 310 | C |
| `Http/SecurityTest` | 20, 56 (parte HTTP), 122 | A/C |
| `Unit/ContrastTest`, `PublicSiteUnitTest`, `ArchitectureGuardTest` (esteso al tema) | — | B |

**Esclusi:**

| Test | Motivo |
|---|---|
| `ApartmentContentHttpTest` 425, 452, 463, 479, 647; `PageContentHttpTest` 555, 583, 597 | foto: fase 6 |
| `PageContentHttpTest` 106–493, 518, 543, 633, 648; `ContentImportHttpTest` 126, 141, 146 | admin «Pagine»: fase 6 |
| `PublicPagesTest` 290/318 (passi); `PublicSeoTest` 248; `PublicRequestFlowTest`, `PublicAntispamTest`, `AlternativeDatesHttpTest`, `EndToEndTest`; `SecurityTest` 160, 179, 215; `ExistingFixesTest` 84–202 | modulo: fase 5 |
| `SiteSettingsTest` 408 | costanti fisse nel container: unitario su `Contacts` |
| `SecurityTest` 83 | servirebbe un innesco di errore solo per i test: prova manuale |
| 503 con database WP spento | database condiviso con le suite: unitario su `UnavailablePage` + prova a mano su 8081 |

**Da aggiornare:** `HardeningTest::testTheFeedsDoNotPrintTheNameUsedToSignIn` → «i feed sono 404».

**Nuovi:** `UrlRegressionTest` (ogni `Routes::PATHS` × 2 lingue: stato, nessun redirect, `lang`, canonical; barra finale e `/dovesiamo` in un solo 301; permalink = `Routes::path`; `/appartamenti/ROSA` 200 con canonical minuscolo); `WordPressSurfaceTest` (lista 404, commenti rifiutati, HTML senza feed/generator/wp-json/emoji/speculationrules/oembed, nessun `Link`, amministratore collegato con la stessa CSP); `SecurityHeadersTest`; `HreflangTest`; `SeoEndpointsTest`; `PageGuardTest`; `ThemeBoundaryTest` (statico); unitari `UnavailablePage`, CSP, `Head`.

**`wp-phpunit`:** non serve (vedi §10).

## 7. Blocchi di lavoro per `wp-builder`

- **A — Infrastruttura URL e superficie:** montaggi Docker, tema minimo, `Pages` + `wp lavolta pages`, `Rewrites`, `Resolver`, `Redirects` + `CanonicalHost`, `Surface`, `Headers`, URL di base da `home_url()`. Verifica: `UrlRegressionTest` (stati e redirect), `WordPressSurfaceTest`, `SecurityHeadersTest`, `PageGuardTest`, `CanonicalHostTest`, `ExistingFixesTest` 26–68, HTTP della fase 3 ancora verdi, suite non HTTP (2 fallimenti noti), `debug.log` pulito.
- **B — Template pubblici:** header/footer, 7 pagine, elenco e scheda appartamento senza galleria, confronto, 404 IT/EN, segnaposto richiesta, 503 del tema, helper, `site.css`, favicon, `Head` (title, description, canonical, hreflang). Verifica: test B, `ThemeBoundaryTest`, guardiani di escaping, contrasto, HTML sotto 20 KB, prova a mano (tastiera, telefono).
- **C — SEO, 503 e chiusura:** OG, JSON-LD, `wp_robots`, robots, sitemap, `blog_public`, drop-in + `UnavailablePage`, Salute del sito e `doctor`; `WORDPRESS_FASE4_TEST.md`, `DECISIONS`, `SESSION_STATE`, `TODO`, documenti del §11. Verifica: `PublicSeoTest`, `HreflangTest`, `SeoEndpointsTest`, `SiteSettingsTest` 434/487, prova del drop-in a database spento, tutte le suite normale e casuale.

## 8. Trappole

1. Rotte virtuali trattate come `is_home`: servono `posts_pre_query`, `template_include`, allowlist.
2. `redirect_guess_404_permalink` indovinerebbe gli indirizzi.
3. `redirect_canonical` non copre host e barra delle rotte del plugin: il primo 301 deve essere quello finale.
4. Flush: l'attivazione gira prima di `init`; mai flush a ogni richiesta.
5. Pagine e allegati condividono gli slug: pagine prima delle foto.
6. Il titolare può rompere gli URL: bloccare, non solo segnalare.
7. Speculation rules: script in linea, rompono la CSP.
8. `theme.json`: stili globali in linea pesano sull'HTML (20 KB); verificare `wp-block-library` e `classic-theme-styles`.
9. `frame-ancestors 'none'` rompe l'anteprima del Customizer.
10. `send_headers` arriva prima della 404: stato, `noindex`, `no-store` in `template_redirect`.
11. Database WP spento: solo il drop-in risponde, niente funzioni WP, cache letta come testo.
12. `LAVOLTA_URL` vuota: fonte unica `home_url()`.
13. Tema senza plugin: guardia in `functions.php`.
14. `esc_html` al posto di `e()` ricodificherebbe le entità.
15. Maiuscole (collazione `ci`): comportamento fissato nel test.
16. Cache di pagina dell'hosting: documentare in fase 7.
17. Volume `wp_core` condiviso tra 8081 e 8082.
18. `favicon.ico`: WordPress reindirizza al suo logo, va intercettato (404).
19. `PageContentHttpTest` partiva da tabelle vuote: i test del ripiego svuotano e ripristinano.

## 9. Decisioni proposte

| Data | Decisione | Alternative | Motivo | Impatto/file |
|---|---|---|---|---|
| 2026-12-27 | 14 pagine WP con `_lavolta_page_key` + `_lavolta_locale`; traduzione = stessa chiave | meta con id della traduzione | gli id cambiano se una pagina si ricrea | `Front/Pages.php` |
| 2026-12-27 | Testi della fase 4 da `PageContent` (seed 0013) + `content/*.php`; `post_content` ignorato fino alla fase 6 | `post_content` subito; solo `content/*.php` | parità col vecchio sito; in fase 6 cambia una sola fonte | `ViewData`, tema |
| 2026-12-27 | Scheda appartamento e flusso con regole da `Routes::PATHS` | pagina WP «richiedi» | una sola tabella degli URL | `Rewrites.php` |
| 2026-12-27 | Allowlist: il resto → 404 | spegnere funzione per funzione | copre anche funzioni future | `Resolver.php` |
| 2026-12-27 | 404 (non 410) per gli indirizzi di WordPress | 410 | nulla è mai stato pubblicato | — |
| 2026-12-27 | Segnaposto su `/richiedi-disponibilita`, altri passi 404 | tutto 404 | nessun lavoro doppio in fase 5 | `request.php` |
| 2026-12-27 | CSP senza nonce; cambia ARCHITETTURA §6 | nonce | il pubblico non ha script | `Headers.php` |
| 2026-12-27 | SEO, intestazioni e redirect nel plugin; tema solo presentazione | SEO nel tema | sopravvive a un cambio di tema | `src/Wp/Front` |
| 2026-12-27 | Template copiati nel tema con le stesse variabili (`part`) | `get_template_part` con `$args` | diff minimo, test riusati | tema |
| 2026-12-27 | 503: PDO del plugin giù → tema (Contatti 200); database WP giù → drop-in, anche Contatti 503; cambia CMS_DESIGN §6 | pagina 500 di WordPress | WordPress senza database non arriva al plugin | drop-in, `UnavailablePage` |
| 2026-12-27 | Drop-in nel repository, copiato dalla guida d'installazione, controllato da Salute del sito | scritto dal plugin all'attivazione | nessuna scrittura fuori dal plugin | guida, `SiteHealth` |
| 2026-12-27 | Permalink `/%postname%` forzato; slug, genitore e cestino delle 14 pagine bloccati | solo avviso | SPEC §21: URL identici | `Pages.php` |
| 2026-12-27 | URL di base da `home_url()`; `CanonicalHost` portato | `LAVOLTA_URL` | una sola fonte | `Redirects` |
| 2026-12-27 | Menu Articoli e Commenti nascosti | lasciarli | gli articoli sarebbero 404 | `Surface.php` |
| 2026-12-27 | Lingua dalla rotta; `switch_to_locale('en_US')` solo per il core | filtro `locale` | nessun pacchetto di lingua | `Resolver`, `Head` |
| 2026-12-27 | `blog_public` = 0 rispettato | ignorarlo | prova prima del lancio | `SeoEndpoints` |
| 2026-12-27 | `no-store` solo sui passi della richiesta, non su `/appartamenti` (correzione di ARCHITETTURA §6) | `no-store` anche su `/appartamenti` | così faceva il vecchio sito (`RequestFlowController`) | `Headers.php` |

## 10. Domande per il titolare o l'utente

1. **Aspetto del sito pubblico:** (a) `site.css` com'è, mockup valutato dopo (consigliata); (b) mockup ora; (c) solo palette e spaziature dal mockup. Il mockup (`docs/mockup-sito-pubblico/`, non tracciato) ha la stessa palette e le stesse pagine, ma aggiunge caratteri Fraunces/Inter (file nuovi), illustrazioni SVG, un modulo di ricerca in home (cambia il flusso della fase 5), testi nuovi da approvare e attributi `style=""`.
2. **`wp-phpunit`** (dipendenza nuova): (a) no, scatola nera + unitari (consigliata); (b) sì ora; (c) decidere in fase 6.
3. **Barra di amministrazione sul sito:** (a) nascosta, CSP semplice (consigliata); (b) visibile con «Modifica pagina» e CSP con nonce per i collegati.
4. **REST anonima spenta** (401 per i non collegati): sì / no.

### Risposte dell'utente (2026-12-27)

1. **Aspetto: adottare il mockup** `docs/mockup-sito-pubblico/index.html` come riferimento grafico del tema, con questi adattamenti:
   - **caratteri di sistema** (risposta separata): titoli `Georgia, "Times New Roman", serif`, testo `system-ui, -apple-system, "Segoe UI", Roboto, sans-serif`; niente Fraunces/Inter, niente file di caratteri, `font-src 'self'` invariato;
   - **testi nuovi della home approvati** così come sono nel mockup: sottotitolo «Scegli le date e gli ospiti: ti mostriamo subito gli appartamenti disponibili e il prezzo.» e i riquadri «Disponibilità online», «Nessun account», «Risposta dal gestore» con le loro frasi. Vanno in `content/it.php`; la traduzione inglese è una bozza da rivedere (segnata in `MISSING_DATA.md`);
   - **modulo di ricerca in home:** modulo GET (date, adulti, bambini) verso `/richiedi-disponibilita` (EN `/en/request-availability`); in fase 4 il segnaposto mostra le date ricevute come riepilogo, in fase 5 il flusso le usa come valori iniziali. Nessun JavaScript: niente `onsubmit`;
   - il mockup è una pagina unica con viste alternate via script: nel tema ogni vista diventa la sua pagina/template; `style=""` (41) spostati in `site.css`; nessuno `<script>`; illustrazioni SVG solo come file in `assets/` o SVG in linea senza script;
   - il mockup comprende anche le viste del flusso (`s1`–`s4`, `ok`): in fase 4 servono solo come riferimento per il segnaposto; si realizzano in fase 5;
   - segnaposto `[località]`, `[Titolo della sezione]`, `[Luogo N]`: restano i testi/ripieghi esistenti di `PageContent`/`content/*.php`, non quelli del mockup;
   - contrasto (`ContrastTest`) e budget HTML di 20 KB valgono anche con la nuova grafica.
2. **`wp-phpunit`: no.** Scatola nera + unitari; nessuna dipendenza nuova.
3. **Barra di amministrazione sul pubblico: nascosta;** Customizer spento; CSP senza nonce.
4. **REST anonima: chiusa** (401 per i non collegati, tranne ciò che serve a WordPress stesso, da verificare con i test).

Il blocco B del §7 usa quindi il mockup come riferimento grafico (non `site.css` del vecchio sito); i test del vecchio sito su testi e struttura si adattano dove la nuova grafica cambia il markup, senza perdere le verifiche di accessibilità, escaping, SEO e lingua.

**Dati mancanti** (`docs/MISSING_DATA.md`): nessuno blocca la fase; restano segnaposto (recapiti, testi agriturismo e dintorni, foto e `og:image`, descrizioni appartamenti, privacy e cookie in bozza, P.IVA e REA, link esterni). `HSTS_MAX_AGE` non serve in sviluppo.

## 11. Contraddizioni tra documenti (da sistemare nel blocco C)

1. `WORDPRESS_ARCHITETTURA.md` §6 «CSP pubblica con nonce» ↔ il pubblico non ha script.
2. `WORDPRESS_ARCHITETTURA.md` §6 «`no-store` su `/appartamenti`» ↔ vecchio sito: solo i passi della richiesta.
3. `CMS_DESIGN.md` §6 (Contatti 200 a database spento) ↔ WordPress senza database.
4. `WORDPRESS_ARCHITETTURA.md` §1 mette `patterns/` nel tema già ora ↔ schemi in fase 6.
5. `DECISIONS.md:494` mette «disattivare i feed» tra le alternative scartate ↔ SPEC §21 «feed disattivati».
6. `MISSING_DATA.md:32` versioni PHP/MySQL ↔ `DECISIONS.md:445` e `lavolta-core.php` (PHP 8.2+, MariaDB 10.6+/MySQL 8).
7. `MISSING_DATA.md:12` minimo notti «del periodo d'arrivo» ↔ D6 = B del prompt 23 («il più alto tra i periodi»).
8. `MISSING_DATA.md:53` «si modificano in `content/*.php`» ↔ 0013/Pagine e fase 6.
9. `WORDPRESS_FASE1_TEST.md` mette tutto `PublicPagesTest` in fase 4 ↔ 290 e 318 in parte fase 5.
10. `SESSION_STATE.md` «Snapshot» e «Prossimo passo» descrivono ancora il vecchio sito.
