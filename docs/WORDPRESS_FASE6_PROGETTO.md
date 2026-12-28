# Fase WP 6 — progetto di dettaglio («Contenuti e foto»)

> Progetto di `wp-architect` del 2026-12-28 sul ramo `fase-wp-06-contenuti` (da `ea9ad38`). Verificato a campione: `MediaPaths.php:40` (varianti in `lavolta-storage/media-public`, 403 dal web), `MediaPaths.php:89-92` (URL `/media/…` inesistenti in WordPress), `Pages.php:253` (avviso «dalla fase 6» nell'editor), volume `wp_core` condiviso tra 8081 e 8082 (`docker-compose.yml:49,69,113,133`), `HttpTestCase::WATCHED` senza `media` e `apartment_photos`. Le decisioni del §9 vanno in `docs/DECISIONS.md` («Decisioni fase WP 6») dopo l'approvazione; le risposte alle domande del §10 sono registrate sotto.

## 0. Cosa c'è già e cosa no

- **Nel plugin, da riusare:** `Service/MediaService` (caricamento tutto o niente, descrizioni, rigenerazione, eliminazione, quota `media_quota_mb` predefinita 1500 MB, `usages()`); `Media/{ImageInspector,ImageProcessor,ExifOrientation,MediaLimits,MediaException}`; `Service/ApartmentGalleryService`; `Site/ApartmentContent::attach`/`coverPath`; `Site/ImageSet::pictureFromMedia`; `Site/ContentText`, `Site/PageContent`; `Service/PageAdminService` (limiti, marcatori «[DA VERIFICARE]», 30 sezioni); `Service/ConsistencyChecker` (usato da `doctor`); `SafeUrl`, `AuditLog`, `RateLimiter`; campo `media_quota_mb` in Impostazioni.
- **Nello schema (`0001_schema.sql`):** `media` (`file_key` casuale, `alt_it` obbligatorio, `CHECK provenance_declared = 1`), `apartment_photos` (FK RESTRICT), `pages` (`hero_media_id` RESTRICT), `page_sections` (`media_id` RESTRICT), traduzioni già popolate dal seed.
- **Test già portati:** `Integration/MediaServiceTest` (34; 397 e 411 falliscono da root), `Unit/MediaUnitTest`, `Unit/ImageSetTest`, `Integration/{ApartmentContentTest,PageContentTest,SeededContentTest,ConsistencyCheckerTest}`; `Support/ImageFixtures` (il suo `jpegWithExif` ha solo un testo che imita il GPS).
- **Nel tema:** `_photo.php` mostra sempre «Fotografia in arrivo»; `_sections.php` non mostra la foto della sezione.
- **Non c'è:** foto servite davvero; allegati WordPress; pagina «Sito › Foto»; galleria in `ApartmentsPage`; `og:image`; controllo dei caricamenti nativi di WordPress; `.htaccess` della cartella pubblica delle foto; uso di `post_content`; schemi di blocco; una `uploads` separata per il sito di prova.

## 1. Dove vivono i contenuti modificabili

- **Proposta: editor a blocchi con sezioni bloccate; i blocchi sono dati, non HTML.**
- Le 14 pagine WordPress (una per lingua) contengono i testi: titolo = `post_title` (tranne la home: `h1` da `home.lead`/introduzione); introduzione = `post_excerpt`; titolo e descrizione per Google e «Bozza» (privacy, cookie) in un **meta box classico** con nonce e capability; foto principale = immagine in evidenza (solo home); sezioni = blocchi in `post_content`.
- **Schema `lavolta/section` registrato dal plugin:** `core/group` (classe `lv-section`, `templateLock: contentOnly`) con `core/heading` (h2), `core/paragraph`, `core/list`, al massimo un `core/image` e un `core/button`. Solo questi blocchi; nessuno su Contatti e Appartamenti. Editor di codice spento; formati del paragrafo (grassetto, link) tolti con uno script in linea solo nell'admin.
- **Lettura** (`src/Wp/Front/BlockContent.php`): `parse_blocks` restituisce lo stesso array di `PageContent::load`; testo estratto senza tag, nessun HTML salvato arriva al pubblico; una query per le foto; sezioni nascoste (`blockVisibility === false`) e con «[DA …]» nel titolo non lette. Cambia solo `ViewData::page()`; `_sections.php` mostra la foto della sezione.
- **Salvataggio** (`rest_pre_insert_page`): blocchi ammessi, max 30 sezioni, titolo ≤ 120, testo ≤ 5000, link ≤ 60 e solo `https`, sezione visibile con titolo IT e testo o foto, nessuna proposta visibile, immagini solo della libreria del sito; errore → `WP_Error` 400 con messaggio italiano; filtro di riserva su `wp_insert_post_data`; Storico «Pagina X modificata».
- **Inglese:** la pagina EN mostra le sue sezioni; se l'IT ne ha di visibili e l'EN nessuna → «in preparazione» (agriturismo, dintorni) o il testo di `content/en.php` (privacy, cookie). Cambia CMS_DESIGN §5.3.
- **Passaggio tabelle → blocchi:** conversione idempotente in `Plugin::upgrade` + `wp lavolta content convert [--dry-run]`; scrive solo se `post_content` è vuoto e manca `_lavolta_content_version`; mai sovrascrivere. Test byte per byte sulle 14 pagine prima e dopo. SEO invariata. Tabelle `pages*` in sola lettura fino alla fase 7.
- **Resta nel codice:** testi dell'interfaccia, menu, piè di pagina, indirizzi, marchio, email, descrizione tecnica dei cookie, appartamenti, recapiti.
- **«Sito › Pagine»:** solo panoramica (14 pagine, link all'editor, proposte, «manca EN», bozze).

## 2. Foto

- **Un solo ingresso, «Sito › Foto»** (porting di `MediaController`): descrizione IT obbligatoria (5–150, non generica), EN, credito, provenienza obbligatoria; `lavolta_manage`, nonce legato all'azione, origine, `is_uploaded_file`, 30 caricamenti/ora; corpo oltre `post_max_size` → messaggio sul limite, non 403.
- **Ingressi di WordPress chiusi:** `wp_handle_upload_prefilter` e `wp_handle_sideload_prefilter` rifiutano («Carica le foto da Sito › Foto»); `upload_mimes` ridotto a jpg, png, webp.
- **Pulizia:** tipo dal contenuto; HEIC, GIF, SVG, animati, CMYK, PNG 16 bit rifiutati; master JPEG ricodificato con GD (lato lungo 2400), rotazione dai byte; nessun EXIF/GPS/XMP/IPTC sopravvive; varianti 480/800/1200/1600 JPEG 82 + WebP 80.
- **File:** master **privato** in `wp-content/lavolta-storage/media/<key>.jpg`; varianti in `wp-content/uploads/lavolta/<aa>/<key>-<w>.{jpg,webp}`; nome casuale; `uploads/lavolta/.htaccess` di negazione (script, svg, indici), controllato in Salute del sito.
- **Libreria media:** dopo il commit si crea l'allegato (titolo = descrizione IT, file = variante 1600, metadati nostri); `UPDATE media SET attachment_id`, compensazione se fallisce; niente miniature di WordPress; modifica e ritaglio dalla libreria spenti (`map_meta_cap`).
- **Migrazione `0003_media_attachment`:** `media.attachment_id` NULL UNIQUE.
- **Alt:** una sola fonte, la riga `media`; EN, altrimenti IT.
- **Gallerie** in `ApartmentsPage` (aggiungi, sposta, togli; max 20; la prima è la copertina); numero di foto nell'elenco.
- **Foto del sito:** home dall'immagine in evidenza; sezioni dal blocco immagine.
- **Quota:** invariata (avviso 80 %, rifiuto oltre).
- **Cancellazione:** da «Sito › Foto» con conferma e controllo d'uso (gallerie, sezioni, blocchi, immagine in evidenza); dalla libreria: `pre_delete_attachment` rifiuta se in uso; incoerenze segnalate da `doctor`.

## 3. Importazione

- Contenuti del plugin → pagine WP: la conversione del §1.
- Vecchio sito: controllo in sola lettura del database locale `agriturismo` (solo `pages*` e `site_settings`); se ci sono differenze dal seed, `wp lavolta import legacy --dry-run|--apply` scrive solo nei campi ancora uguali al seed.
- Foto del vecchio sito: nessuna (le 6 di prova «LEGACY – NON PUBBLICARE» restano fuori).

## 4. Sicurezza, privacy, prestazioni

- **Sicurezza:** capability, nonce e origine su ogni POST; tipo dal contenuto, SVG vietato, limiti di pixel e peso, nome casuale, percorsi solo da chiave valida; `.htaccess`; pagine degli allegati 404; `post_content` mai stampato (rende innocui `unfiltered_html`, Custom HTML, editor di codice).
- **Privacy:** nessun GPS/IPTC/modello in nessun file; nessun nome originale; `og:image` solo con foto registrata; credito nello Storico solo come «presente»; master nel backup (guida fase 7).
- **Prestazioni:** `<picture>` WebP + JPEG, `srcset` 480–1600, `sizes`, `width`/`height`; prima immagine `fetchpriority=high`, altre `lazy`; query contate.

## 5. Riuso e aggiunte minime

- **Invariati:** dominio, `MediaService`, `ImageInspector`, `ImageProcessor`, `ApartmentGalleryService`, `ApartmentContent::attach`, `ContentText`, `PageAdminService`, `ConsistencyChecker`.
- **Piccole modifiche:** `MediaPaths` (cartella e URL di base impostabili), `ImageSet::pictureFromMedia`, `ApartmentContent::coverPath`; migrazione 0003 + `CHECKSUMS`.
- **Nuovo in `src/Wp`:** `Media/{Library,UploadGate,UploadsHtaccess}`, `Admin/Pages/{MediaPage,PagesOverviewPage}`, `Front/{BlockContent,BlockRules,EditorSettings,PageMetaBox}`, `ContentConvertCommand`.
- **Tema:** `_photo.php` con la foto, galleria e copertina, foto nelle sezioni.

## 6. Test

- **Ambiente:** `wordpress-test` e `wptests` montano `./wordpress/.dev-test-uploads` su `wp-content/uploads` (svuotata da `prepare.sh`); `WATCHED` con `media` e `apartment_photos`; limiti di caricamento nel container (domanda 4).
- **Da portare:** `Http/MediaAdminTest` (41–385) → A; `Http/ApartmentContentHttpTest` 103, 136, 155, 168, 295, 425, 452, 463, 479, 647 → B; `Http/PageContentHttpTest` 555, 583, 597 e quelli riscritti sul salvataggio REST (106–648) → C; `Http/ContentImportHttpTest` 126, 141, 146 → C; `MediaServiceTest` 397, 411 rifatti con un file al posto della cartella (falliscono anche da root) → A.
- **Esclusi:** `MediaAdminTest` 252 (limite 1 MB, rischio accettato in fase 2); `PageContentHttpTest` 188, 424 (id di sezione), 270, 407 (due schede: rischio accettato); `OptimizeImagesCommandTest`; `ContentImportTest` 6.
- **Nuovi:** `ExifStrippingHttpTest`, `UploadEntrancesTest`, `UploadsHtaccessTest`, `AttachmentDeletionTest`, `AttachmentLockTest`, `BlockContentValidationTest`, `ContentParityTest`, `EditorSettingsTest`, conteggio query, contrasto, peso HTML, `ConsistencyChecker` sugli allegati.
- **Pulizia EXIF senza foto vere:** `ImageFixtures::jpegWithGps()` (immagine GD + APP1 TIFF con `Model` e `GPSInfo` fittizi scritto byte per byte, XMP con GPS, APP13 IPTC), `pngWithExif()`, `webpWithExif()`; ogni test verifica prima che `exif_read_data` trovi il GPS nel file di prova; tutto in cartelle temporanee o `.dev-test-uploads`, **mai** la `uploads` del sito 8081.

## 7. Blocchi per `wp-builder`

- **A — Libreria foto e cartella `uploads`:** montaggio `.dev-test-uploads` (e limiti se approvati), 0003, `MediaPaths` su `uploads/lavolta`, `.htaccess`, `UploadGate`, `Library`, «Sito › Foto», `doctor`, fixture GPS, correzione dei 2 test da root. *Verifica:* `MediaServiceTest` verde anche da root, `MediaAdminTest`, i nuovi test foto, suite fasi 2–5 verdi, `debug.log` pulito.
- **B — Gallerie e foto sul sito:** galleria in `ApartmentsPage`, conteggio, `_photo.php`, galleria e copertina nel tema, `og:image` e `image` nel JSON-LD. *Verifica:* test B, `PublicSeoTest` con `og:image`, query, contrasto, peso, prova a mano.
- **C — Contenuti nell'editor:** schema, blocchi ammessi, impostazioni dell'editor, meta box, riassunto, immagine in evidenza, `BlockContent`, `ViewData::page()`, `_sections.php`, regole sul salvataggio, Storico, «Sito › Pagine», conversione e comando, controllo del vecchio DB, via l'avviso di `Pages.php:253`; documenti (`WORDPRESS_FASE6_TEST.md`, `DECISIONS`, `SESSION_STATE`, `TODO`, `MISSING_DATA`, §11). *Verifica:* `ContentParityTest`, test C, tutte le suite normale e casuale, prova a mano nell'editor.

## 8. Trappole

1. Il sideload ha il suo prefiltro (REST raw body, `wp media import`).
2. La pipeline di WordPress (`big_image_size_threshold`, `wp_image_maybe_exif_rotate`) terrebbe l'originale con l'EXIF: chiudere ogni ingresso.
3. `wp_read_image_metadata` copia titolo e didascalia IPTC.
4. Volume `wp_core` condiviso: senza montaggio separato i test scrivono nella `uploads` di sviluppo.
5. `MediaPaths.php:40,89` oggi producono immagini che non si vedono.
6. Niente hook WordPress dentro la transazione: allegato dopo il commit, con compensazione.
7. L'uso nei blocchi non ha chiavi esterne: controllarlo prima di `delete`.
8. `pre_delete_attachment`: un valore non nullo interrompe; errore generico nella libreria.
9. `unfiltered_html`, editor di codice, Custom HTML innocui solo se `post_content` non si stampa mai.
10. `blockVisibility`: nascosto solo se `false`; rifiutare le varianti per schermo (da verificare su WP 7.2).
11. `contentOnly` e il pulsante «Modifica» dello schema: verificare sulla versione installata.
12. `post_title` «Home» cambierebbe `h1` e `<title>`.
13. L'alt scritto nel blocco immagine è ignorato: dirlo nell'editor.
14. Una galleria da 20 `<picture>` supera 20 KB di HTML.
15. Oltre `post_max_size` nonce assente → 403 fuorviante.
16. `wp media regenerate` creerebbe file fuori quota.
17. Nginx/LiteSpeed possono ignorare `.htaccess`: prova in fase 7.
18. Hosting senza GD: caricamento rifiutato.
19. Conversione mai sopra un `post_content` non vuoto; revisioni e autosalvataggi non la fanno ripartire.
20. Una CDN per `uploads` romperebbe `img-src 'self'`.
21. `uninstall.php` non tocca allegati né file senza la costante.

## 9. Decisioni proposte

| Data | Decisione | Alternative | Motivo | Impatto/file |
|---|---|---|---|---|
| 2026-12-28 | Editor a blocchi con schema bloccato `lavolta/section`; blocchi letti come dati, resa con `e()` | `the_content` con kses; pagina «Pagine» del plugin | SPEC §2 e domanda 2; nessun HTML del titolare al pubblico | `Front/BlockContent`, `ViewData::page()` |
| 2026-12-28 | Schema nel plugin | `patterns/` del tema | contratto con il lettore; regge al cambio di tema | `src/Wp/Front` |
| 2026-12-28 | Titolo, testi per Google, bozza, introduzione, foto principale con campi nativi e meta box | campi nei blocchi; barra laterale JS | nativo, niente build | `PageMetaBox` |
| 2026-12-28 | Regole sul salvataggio in `rest_pre_insert_page` | solo avvisi | stesse regole di `PageAdminService` | `BlockRules` |
| 2026-12-28 | Conversione idempotente all'aggiornamento + comando | solo a mano | l'hosting può non avere SSH | `Plugin::upgrade` |
| 2026-12-28 | Caricamento solo da «Sito › Foto» | pipeline WP con foto «da completare» | descrizione e provenienza obbligatorie | `UploadGate`, `MediaPage` |
| 2026-12-28 | Pipeline `MediaService` invariata; allegato WP come specchio dopo il commit | miniature WP | WebP + JPEG, tutto o niente | `Wp/Media/Library` |
| 2026-12-28 | Master privato; varianti in `uploads/lavolta/<aa>` | master in `uploads` | il master non è mai pubblico | `MediaPaths` |
| 2026-12-28 | `media.attachment_id` UNIQUE (0003) | meta `_lavolta_media_id` | 1:1 garantito dal database | `0003_media_attachment.sql` |
| 2026-12-28 | Modifica e ritaglio dalla libreria spenti | sincronizzare | una sola fonte | `map_meta_cap` |
| 2026-12-28 | `uploads` separata per i test e fixture GPS generate | `uploads` condivisa | regola del repository | `docker-compose.yml`, `ImageFixtures` |
| 2026-12-28 | Foto del vecchio sito non importate; testi solo dopo controllo in sola lettura | importare tutto | provenienza non verificata | — |
| 2026-12-28 | I 2 test dei permessi rifatti con un file al posto della cartella | saltati da root | provano davvero anche da root | `MediaServiceTest` |

## 10. Domande per il titolare o l'utente

1. Modifica delle pagine: (a) editor a blocchi, blocchi come dati (consigliata; costi: niente grassetto né link nel testo, regola EN cambiata, script in linea nell'admin); (b) pagina «Sito › Pagine» del plugin (meno lavoro; richiede di cambiare SPEC §2 e la decisione 2 = A).
2. Caricamento: (a) solo da «Sito › Foto» (consigliata); (b) anche dall'editor, foto «da completare».
3. Master: (a) privato (consigliata); (b) in `uploads`.
4. Docker di sviluppo: (a) `uploads.ini` nei container WordPress (12M/13M/128M) e montaggio `.dev-test-uploads` (consigliata); (b) solo il montaggio.
5. Vecchio database locale: (a) controllo in sola lettura di `pages*` e `site_settings` (consigliata); (b) ripartire dal seed.
6. Inglese: (a) la pagina EN mostra le sue sezioni, «in preparazione» se mancano (consigliata); (b) sezioni accoppiate per ordine.
7. Peso HTML con le foto: (a) 20 KB + 1 KB per foto (consigliata); (b) 20 KB fissi.
8. [titolare], non bloccano la fase: foto con provenienza, foto principale, descrizioni IT/EN, testi di agriturismo e dintorni, privacy e cookie definitivi; hosting con GD e WebP.

### Risposte dell'utente (2026-12-28)

1. **Pagine: editor di WordPress** con lo schema bloccato `lavolta/section` (a).
2. **Caricamento: solo da «Sito › Foto»** (a); ingressi di WordPress chiusi.
3. **Master privato** (a).
4. **Ambiente: sì, tutto** (a): `uploads.ini` 12M/13M/128M nei container WordPress, montaggio `.dev-test-uploads` per il sito di prova, controllo in sola lettura di `pages*` e `site_settings` nel vecchio database locale (§3).
5. **Vecchio database:** controllo in sola lettura (a), compreso nella risposta 4.
6. **Inglese: pagina EN indipendente** (a), «in preparazione» se mancano le sezioni.
7. **Peso HTML: 20 KB + 1 KB per foto mostrata** (a).

## 11. Contraddizioni tra documenti (da sistemare nel blocco C)

1. `WORDPRESS_ARCHITETTURA.md` §6 (controlli in `wp_handle_upload_prefilter`, master in `uploads`) ↔ ingressi chiusi, master privato, CMS_DESIGN D5.
2. `WORDPRESS_ARCHITETTURA.md` §2 e SPEC §30 «foto = allegati» ↔ tabella `media` come registro, allegato come specchio (la SPEC si cambia solo con il consenso dell'utente).
3. `WORDPRESS_ARCHITETTURA.md` §2 «[DA VERIFICARE] nascoste da `render_block`» ↔ lettore proprio e `blockVisibility`.
4. `WORDPRESS_ARCHITETTURA.md` §1 `patterns/` nel tema ↔ schema nel plugin.
5. `CMS_DESIGN.md` §5.3 e §7 ↔ pagine EN separate e ARCHITETTURA §10.4.
6. `CMS_DESIGN.md` §9 `public/media/` ↔ `uploads/lavolta/`.
7. `DECISIONS.md:310` ↔ `DECISIONS.md:490` (limite di 1 MB).
8. `MISSING_DATA.md:57` superata dai prompt 19–20.
9. `TODO.md:63` «prossima migrazione 0010» ↔ nel plugin 0003.
10. `MediaPaths.php:14` e `Pages.php:253` dicono «fase 6».
11. `SESSION_STATE.md`: lo snapshot dice la fase 5 non committata (lo è, `ea9ad38`); «Prossimo passo» fermo alla fase 4.
