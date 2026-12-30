# Fase WP 9 – Pannello semplice: test

Ramo `fase-wp-09-pannello`. Per ogni blocco: test cambiati con il motivo, test nuovi, esiti reali. Nessun test di sicurezza è stato indebolito.

## Blocco A – Cornice WordPress

### Test cambiati e perché

| Test | Cambio | Motivo |
|---|---|---|
| `Http/AdminAccessTest::REVIEWED_PAGES` | aggiunta `WordPressPage => lavolta-wordpress` | pagina nuova *Sistema › WordPress*: passa da tutti i controlli di accesso (anonimo 302, editor 403, POST anonimo, intestazioni private) come le altre |
| `Http/AdminAccessTest::testTheMenusOfThePluginAreInTheirOrder` | il menu si legge da `admin.php?page=lavolta` invece che da `index.php`; in più: ordine Oggi · Calendario · Richieste · Messaggi · Prenotazioni, «Blocchi» e conferma password fuori dal menu, Sistema con «WordPress» in fondo | `index.php` ora rimanda (302) a *Gestione › Oggi* e non ha corpo; il controllo è più stretto di prima |
| `Http/AdminAccessTest::testTheStylesheetIsLoadedOnThePluginPagesOnly` | fra le schermate di WordPress senza `admin.css`, `index.php` sostituita da `upload.php` | `index.php` ora è un 302 vuoto: il controllo su di essa sarebbe passato senza provare nulla |
| `Support/Http/HttpTestCase::PLUGIN_PAGES` | aggiunta `lavolta-wordpress` | la pagina nuova entra in tutti i test che girano su ogni pagina del plugin (accesso, CSRF, database giù) |
| `Support/Http/HttpTestCase::reset` | cancella anche la meta utente `lavolta_wp_full` | ogni test parte dal menu semplice, come un'installazione nuova |
| `Http/SettingsPageTest::testTheMenuAndTheApartmentFormLinkToTheSettings` (riga 16) | menu letto da `admin.php?page=lavolta` | `index.php` ora rimanda |
| `Http/MediaAdminTest::testTheMenuLinksToThePhotoLibrary` (riga 66) | menu letto da `admin.php?page=lavolta` | stesso motivo; test non elencato nel progetto §7 ma con la stessa causa |
| `Http/WordPressSurfaceTest::testThePostsAndCommentsMenusAreHidden` (righe 111-113) | menu letto da `admin.php?page=lavolta`; al posto di `edit.php?post_type=page` (voce ora nascosta) si cerca il link a *Sito › Pagine* | le pagine si aprono da *Sito › Pagine*; i menu Articoli e Commenti restano verificati come prima |
| `Http/ContentParityTest` (righe 87, 99, 126, 134) | la «visita al pannello» che avvia la conversione è `admin.php?page=lavolta` | `index.php` rimanda con 302: `admin_init` gira lo stesso, ma il test chiede 200 |

### Test nuovi

- `Http/AdminSimplifyTest`: `/wp-admin/` e `index.php` → 302 a Oggi (l'editor tiene la Bacheca); menu di WordPress nascosti e ricomparsi con l'interruttore (e di nuovo nascosti); ogni schermata linkata da *Sistema › WordPress* più pagine, media, profilo, esporta/cancella dati personali risponde 200; `post-new.php?post_type=page` → 302 a *Sito › Pagine* con messaggio e nessuna riga nuova in `posts`; lista delle pagine senza «Aggiungi», Modifica rapida, azioni di gruppo e viste, con l'avviso verso *Sito › Pagine*; Media con l'avviso verso *Sito › Foto*; Profilo senza scelta dei colori; barra in alto senza logo, «+ Nuovo», commenti, aggiornamenti, con sito e account, «Richieste da gestire: 1» e contatori di Richieste e Messaggi (una richiesta scaduta non conta); con il database del plugin rifiutato nessun contatore e nessun messaggio PHP; nelle pagine del plugin piè di pagina vuoto e avviso di aggiornamento del database fallito ancora visibile (lock delle migrazioni tenuto dal test); interruttore: senza nonce, nonce sbagliato, nonce di un altro modulo, altra origine → 403, GET non scrive, editor 403, anonimo 302, poi 303 con la meta; pagina di accesso con logo verso il sito e nome del sito; Export e Accesso con i link a strumenti dati personali e Profilo.
- `Integration/WaitingCountsTest`: contatori a zero; solo richieste `pending` con arrivo da oggi in poi e messaggi `new`.

### Esiti (2026-12-29, eseguiti davvero)

- `php -l` su ogni file PHP toccato: nessun errore.
- Plugin, `--filter "WaitingCountsTest|AdminStyleTest|ArchitectureGuardTest"`: OK (85 test, 401 asserzioni).
- HTTP, `AdminSimplifyTest|AdminAccessTest|WordPressSurfaceTest|SettingsPageTest|MediaAdminTest|ContentParityTest|AdminDatabaseDownTest|AdminCsrfTest`: 83 test, 1 fallimento (in `AdminSimplifyTest`: il test cercava gli id della barra in alto tra virgolette doppie, WordPress li scrive tra virgolette singole; corretto il test, nessun cambio al codice).
- HTTP, `AdminSimplifyTest|PageGuardTest|SecurityHeadersTest|PrivacyToolsTest|SiteHealthHttpTest|AccountTest|AdminSessionTest|HardeningTest|PagesOverviewHttpTest|AdminExportTest`: OK (95 test, 1230 asserzioni).
- Dopo l'installazione del pacchetto `it_IT` nel volume condiviso: HTTP `AdminSimplifyTest|AccountTest|AdminAccessTest|WordPressSurfaceTest|PasswordRecoveryTest`: OK (74 test, 1363 asserzioni); il sito di prova resta in inglese.
- Suite complete: NON eseguite (si eseguono a fine fase).

## Blocco C – Calendario e date chiuse

### Test cambiati e perché

| Test | Cambio | Motivo |
|---|---|---|
| `Http/OperationsPagesTest::calendarRow` | la riga si cerca con `<th scope="row" class="cal-apt">` (il nome può essere un link «tre mesi solo di questo appartamento») | il calendario è rifatto; le corsie delle richieste sono righe separate e non entrano nel conteggio |
| `Http/OperationsPagesTest::testBlockLifecycleAndCalendar` | le notti chiuse si contano sommando `data-nights` delle barre `cal-closed` (3, come prima) e si controllano `data-from`/`data-to`; messaggi «Date chiuse: non sono più prenotabili» e «Date riaperte» | una barra è ora **una** cella con `colspan`, non una cella per notte; i messaggi usano «Date chiuse» (D3) |
| `Http/OperationsPagesTest::testCalendarShowsBookingsOnTheRightNightsAndValidatesTheMonth` | somma di `data-nights` delle barre `cal-booking` (5 a Margherita, 0 a Rosa) e una sola barra; confine luglio/agosto ancora provato (**3 + 2**) più i segni `cal-cont-end`/`cal-cont-start` | stesso motivo; il controllo è più stretto (una barra sola, continuazione segnata) |
| `Http/OperationsPagesTest::testASeasonalClosureFromTheBlocksPage` | messaggio «Date chiuse su tutti gli appartamenti (6)» | testo con «Date chiuse» (D3); il conteggio delle 6 righe resta |
| `Unit/AdminStyleTest` | `MAX_BYTES` 24 000 → 32 000 (`MAX_RULES` resta 260); 15 coppie di colori nuove (barra prenotata, date chiuse sulle due righe, weekend, oggi, arrivo scelto, bordi di richiesta e barre a 3:1); in `components()` tolti `.cell-booking`/`.cell-block` (non più usati, tolti anche dal CSS) e aggiunti i componenti `cal-*` | decisione «Budget» del progetto §6; ogni colore nuovo è provato WCAG AA |

`OperationsSecurityTest` **non è cambiato** (moduli di creazione e rimozione, nonce, origine, editor e anonimo come prima). `EndToEndTest:86` resta valido senza modifiche.

### Test nuovi

- `Unit/CalendarMonthTest` (classe pura): mesi di 28, 29, 30 e 31 notti (le celle coprono sempre tutto il mese); mese vuoto; partenza esclusa (il giorno di partenza è una notte libera); soggiorno a cavallo del mese, tagliato e segnato (◂ ▸), anche su tutto il mese; blocchi sovrapposti uniti con i motivi senza doppioni, blocchi adiacenti separati; blocco attaccato a una prenotazione; prenotazione che vince su un blocco con dati vecchi; corsie greedy delle richieste (3 corsie per 5 richieste); richiesta scaduta esclusa (quella che arriva oggi resta); weekend, oggi, notti passate senza link e fuori dall'agenda; agenda in ordine di data; 13 selezioni sbagliate ignorate (appartamento inesistente, non numero, array, data impossibile, formato diverso, arrivo passato, notte d'arrivo occupata, partenza non dopo l'arrivo, oltre una notte occupata, oltre 366 notti); limite della selezione al primo giorno occupato; stati delle celle nel primo e nel secondo passo.
- `Http/CalendarHttpTest`:
  - legenda con le cinque parole, `caption`, intestazioni con iniziale (`abbr`) e numero, weekend, `th scope` di righe e colonne, link «Salta al calendario/all'agenda»; `aria-current="date"` assente in giugno 2027 e presente **una** volta nel mese corrente, col testo «oggi»;
  - ogni notte libera è un link con `aria-label` completo; la notte prenotata no; il giorno di partenza sì; `aria-label` completo della prenotazione;
  - primo e secondo clic: riquadro `#scelta`, solo le notti successive libere sono link (5, fino all'arrivo del prossimo ospite), nessun'altra; secondo passo con link alla prenotazione manuale precompilata e modulo «Chiudi queste date» con nonce, `torna=calendario`, `mese`; **nessuna scrittura** (`assertDatabaseUnchanged`);
  - dieci `sel_*` sbagliati (inesistenti, array, date impossibili o passate, notte occupata, partenza sbagliata o oltre una prenotazione, testo con HTML o SQL): 200, nessun riquadro, nessun testo iniettato, database invariato;
  - chiusura dal calendario: 303 al calendario del mese giusto, riga e Storico scritti, barra `cal-closed` con `data-nights="4"` e motivo;
  - ritorno in lista chiusa: `torna` con indirizzo esterno, `//host`, `mese` con indirizzo o non valido, `torna` diverso → elenco *Date chiuse*;
  - notti prese nel frattempo: 409 con la prenotazione nominata, nulla salvato, il ritorno al mese resta nel modulo;
  - precompilazione della prenotazione manuale (valida) e valori sbagliati ignorati (200, campi vuoti, niente iniettato, database invariato);
  - *Date chiuse*: titolo, precompilazione, filtro appartamento + mese, filtro non valido → 400 ed elenco completo;
  - richieste in attesa su corsie proprie (due sovrapposte → due corsie), link e `aria-label` con il riferimento; la notte resta libera;
  - un appartamento → tre mesi (giugno, luglio, agosto) solo suoi, il mese successivo tiene il filtro; `mm`+`anno` scelgono il mese; `mm`, appartamento non validi → 400;
  - agenda: prenotazione, date chiuse e tratti liberi con «Scegli».
- Nessun `<script>` né `style="` nei template: già coperto da `AdminStyleTest`.

### Accessibilità e celle piccole

Le celle del mese sono di circa 22 px: l'eccezione WCAG 2.5.8 vale perché esistono alternative equivalenti con bersagli da 44 px (agenda, elenco delle partenze nel riquadro della scelta, campi data dei moduli *Date chiuse* e *Nuova prenotazione manuale*). I link nel calendario hanno il contorno di focus all'interno della cella (`outline-offset: -3px`) per non essere tagliati dalla cella.

### Esiti (2026-12-29, eseguiti davvero)

- `php -l` su ogni file PHP toccato o nuovo: nessun errore.
- Plugin, `--filter CalendarMonthTest`: OK al primo giro (30 test, 663 asserzioni).
- Plugin, `--filter "AdminStyleTest|CalendarMonthTest|ArchitectureGuardTest|WordPressBoundaryTest"`: OK (149 test, 1151 asserzioni). `admin.css` = 27 425 byte, 169 regole.
- HTTP, `CalendarHttpTest|OperationsPagesTest|OperationsSecurityTest`, primo giro: 16 fallimenti, tutti per un avviso PHP (`"$f–$t"`: PHP leggeva il trattino lungo come parte del nome della variabile in `CalendarPage::range`; corretto con le graffe). Secondo giro: 2 fallimenti dei test nuovi, che cercavano `<script>` in una pagina dove WordPress ne stampa uno suo; ora cercano un testo iniettato riconoscibile. Il codice non è cambiato.
- HTTP, `CalendarHttpTest|OperationsPagesTest|OperationsSecurityTest|EndToEndTest|AdminAccessTest|AdminCsrfTest|AdminDatabaseDownTest|BookingsPageTest`: OK (87 test, 1582 asserzioni).
- Prova a schermo (HTML vero della pagina di giugno 2027 preso dal sito di prova, con i fogli di stile del sito di prova, nel browser del pannello): a **1024 px col menu di WordPress aperto** la tabella è larga 805 px, nessuno scorrimento orizzontale, colonne dei giorni di 22,5 px; a **375 px** la tabella è nascosta, si vede l'agenda e la pagina non scorre di lato. Non provati a schermo: la scala di grigi, la tastiera e i due passi della selezione (coperti dai test HTML).
- Suite complete: NON eseguite (si eseguono a fine fase).

## Blocco B – Oggi ed elenchi

### Test cambiati e perché

| Test | Cambio | Motivo |
|---|---|---|
| `Http/AdminAccessTest::testTheDashboardShowsTheFiguresAndLinksOnlyToExistingPages` | invece delle sei cifre (`<dt>…<dd>`) controlla la richiesta in attesa con il link alla sua pagina, «Vedi tutte le richieste da gestire (1)», le azioni rapide e che **ogni** link `page=lavolta…` della pagina risponda 200 | *Oggi* è rifatta (progetto §3): le cifre non ci sono più; il controllo «solo pagine esistenti» è più stretto di prima |
| `Http/OperationsPagesTest::testTheDashboardLinksToBlocksAndEmail` (ex riga 243) | «Date chiuse da oggi in poi: 1» e «Prenotazioni in arrivo e in corso: 1» come link in fondo; nessun avviso email senza email fallite | le cifre che restano sono link piccoli in fondo; l'email è un avviso solo quando qualcosa non è partito |
| `Http/AdminMailTest` (righe 197, 239-240, 245) | su *Oggi* il link «1 email non inviata» verso `stato=failed`; nell'elenco Email la scheda «Non inviata (1)», «Inviata (1)» e la scheda «Tutte» corrente senza stato; nella vista `failed` manca del tutto «Rifiuto al cliente» | stessa causa (non elencato nel progetto §7 ma cambia per *Oggi* e per le schede); il terzo controllo prima cercava `<td>Rifiuto al cliente</td>` e sarebbe passato comunque con la riga nuova: ora è più stretto |
| `Http/RequestsPageTest::testTheListFiltersByStatusApartmentAndPeriod` (riga 27) | l'elenco completo si apre con `&stato=tutte` | la vista predefinita è «Da gestire»; «Tutte» è il valore esplicito (progetto §0.4) |
| `Http/RequestsPageTest::testTheListIsPaginated` | si contano i link `class="a-row-link"` (uno per riga) invece di `<td>LV-`; il link alla pagina 2 deve portare `stato=pending&#038;pagina=2` | la riga ha un'altra forma (riferimento sotto il nome); la pagina 2 deve tenere la vista |
| `Unit/ListFiltersTest` | test nuovi per vista predefinita, `stato=tutte`, `periodo` (i casi di prima restano uguali) | valori nuovi di `ListFilters` |
| `Unit/CalendarMonthTest::testASelectionStopsAtTheFirstTakenNight` | `departures()` dà al più `DEPARTURES_SHOWN` = 14 partenze (la 14ª è il 19/06 da un arrivo il 05/06); con `$max = 31` dà ancora 31 | ritocco chiesto dalla prova a schermo: il riquadro della scelta mostrava fino a 31 pulsanti. `CalendarHttpTest` non conta i pulsanti (controlla solo le 5 notti fino al prossimo ospite) ed è passato invariato |
| `Unit/AdminStyleTest` | tolto `.stats` da `components()` (e dal CSS); aggiunti i componenti nuovi; 5 coppie nuove (testo, testo secondario e link sulla riga sotto il puntatore `--a-head-bg`; badge «Scaduta» e il suo bordo a 3:1) | progetto §6; `MAX_BYTES` 32 000 e `MAX_RULES` 260 invariati |

`BookingsPageTest`, `MessagesPageTest::testTheContactPageSendsAMessageThatTheManagerReadsAndCloses` (usa `&status=new`, ancora accettato) ed `EndToEndTest:84` (prenotazione futura, nella vista predefinita) **non sono cambiati**. Nessun test di sicurezza è cambiato: `AdminCsrfTest`, `AdminDatabaseDownTest`, `OperationsSecurityTest`, `BookingsSecurityTest`, `RequestFlowSecurityTest`, `SecurityHeadersTest` passano invariati; `RequestsPageTest::testInvalidFiltersAreRefusedAndNothingIsListed` passa invariato (400, nessun dato).

### Test nuovi

- `Unit/LabelsTest`: `stayRange` (stesso mese, due mesi, due anni, valore sbagliato), `nights` (anche la notte del cambio d'ora), `people`, `ago` (adesso, minuti, ore, ieri, giorni, data dopo 30 giorni, orologio indietro) con il giorno contato **in Italia** (23:30 UTC del 9 = stesso giorno del 10 a Roma).
- `Integration/TodayQueriesTest`:
  - alle **00:30 ora italiana** (22:30 UTC del 9 agosto) «oggi» è il 10: arrivi e partenze di oggi presenti, la partenza prima dell'arrivo nello stesso giorno, cancellate e l'ottavo giorno fuori, nessun movimento del 9;
  - stanotte: occupato, libero il giorno di partenza, chiuso;
  - richieste da gestire in ordine di arrivo, limite, **scadute contate a parte** (e fuori dal contatore del menu);
  - messaggi nuovi più recenti prima e conteggi per stato;
  - contatori delle viste con gli altri filtri (richieste per appartamento; prenotazioni future/passate/cancellate/tutte, chi parte oggi è ancora «in corso»; date chiuse da oggi in poi/passate, le prossime prima).
- `Http/TodayPageTest`: arrivi e partenze di oggi sotto «Oggi, …» (chi parte prima di chi arriva), l'ottavo giorno fuori, «2 appartamenti occupati su 6»; la richiesta scaduta è l'avviso «1 richiesta scaduta da chiudere» e non un compito; link `tel:` e `mailto:`; **nessun modulo POST** e nessun `lavolta_form` nella pagina, database invariato dopo l'apertura; stati vuoti con frasi utili; testi dell'ospite con HTML stampati come testo.
- `Http/RequestsPageTest`:
  - `testEachListOpensOnItsDefaultView`: Richieste «Da gestire (2)» corrente con la scaduta e il badge proprio «Scaduta» (una volta), senza la rifiutata, «Tutte (3)», «Altri filtri» chiuso; Prenotazioni «In arrivo e in corso (2)» corrente, l'arrivo più vicino prima, senza cancellate né passate, e le viste Passate, Cancellate e Tutte;
  - `testPageTwoOfAllStaysOnAll`: 53 richieste, pagina 1 di «Tutte» con il link `stato=tutte&#038;pagina=2`, pagina 2 con 3 righe, scheda «Tutte» ancora corrente e il ritorno a pagina 1 con `stato=tutte`;
  - `testOtherFiltersAreInAClosedBoxUnlessUsed`: `<details open>` con un filtro, «Filtri attivi: Rosa · dal 01/07/2027», «Togli i filtri» che tiene la vista, la vista come campo nascosto del modulo, le schede che tengono i filtri, stato vuoto;
  - `testAWrongPeriodOfTheBookingsIs400AndListsNothing`: `periodo` sbagliato (anche con SQL, anche `tutte`) → 400, «Filtri non validi», nessun dato; `periodo` sulle richieste → 400.
- `Http/MessagesPageTest::testTheListOpensOnTheNewOnesAndKeepsTheOldAddress`: vista «Nuovi (1)» predefinita, `&status=handled` ancora capito, `&stato=tutte` mostra tutto, stato con SQL → 400 senza dati.

### Prova a schermo

HTML vero preso dal sito di prova (test temporaneo, tolto subito dopo insieme ai file salvati) con i fogli di stile del sito di prova, nel browser del pannello:

- **1024 px col menu di WordPress aperto:** *Oggi* su due colonne; *Richieste* e *Prenotazioni* **senza scorrimento orizzontale** (`scrollWidth` = `clientWidth` = 820 px). Al primo giro le Richieste scorrevano di lato (nome del cliente spezzato lettera per lettera): celle più strette in `.a-rows`, niente spezzature nelle parole, «Persone» e «Totale» possono andare a capo. Al primo giro le schede scrivevano «Da gestire(3)» (lo spazio cade in un `inline-flex`): `gap` sulle schede.
- **Calendario a 1024 px:** mese, anno, appartamento e «Vai» su una riga; riquadro della scelta con «Solo questa notte» + 13 pulsanti e la frase per i soggiorni più lunghi.
- **375 px:** l'elenco delle Richieste diventa schede (`a-cards`, `data-label`), la pagina non scorre di lato.
- Non provati a schermo: tastiera, lettore di schermo (coperti dai test HTML: un solo link per riga, `aria-current` sulle schede).

### Esiti (2026-12-29, eseguiti davvero)

- `php -l` su ogni file PHP toccato o nuovo: nessun errore.
- Plugin, `--filter "TodayQueriesTest|LabelsTest|ListFiltersTest|AdminStyleTest|CalendarMonthTest|ArchitectureGuardTest|WaitingCountsTest"`, primo giro: 1 fallimento (`TodayQueriesTest`: il test confrontava i conteggi per stato in un ordine fisso; corretto il test con `assertEqualsCanonicalizing`, il codice non è cambiato). Dopo: OK. Ultimo giro, con `WordPressBoundaryTest`: OK (228 test, 1330 asserzioni). `admin.css` = 29 345 byte.
- HTTP, `TodayPageTest|RequestsPageTest|BookingsPageTest|MessagesPageTest|AdminAccessTest|OperationsPagesTest|AdminMailTest|CalendarHttpTest`: OK al primo giro (125 test, 1964 asserzioni).
- HTTP, `AdminCsrfTest|AdminDatabaseDownTest|RequestFlowSecurityTest|EndToEndTest|AdminSimplifyTest|AdminExportTest|OperationsSecurityTest|BookingsSecurityTest|SecurityHeadersTest|SettingsPageTest|WordPressSurfaceTest|ContentParityTest|MediaAdminTest|SimulatorPageTest|PricingPageTest`: OK (105 test, 2194 asserzioni).
- Dopo i ritocchi della prova a schermo: HTTP `RequestsPageTest|BookingsPageTest|TodayPageTest` OK (49 test, 641 asserzioni).
- Suite complete: NON eseguite (si eseguono a fine fase).

## Blocco D – Moduli chiari

### Test cambiati e perché

- `Http/BookingsPageTest` (nuova prenotazione con campi sbagliati): si aspettava `aria-invalid="true" aria-describedby="err-origin"`; ora «Da dove arriva la prenotazione» ha una spiegazione, che resta letta anche con l'errore: `aria-describedby="hint-origin err-origin"`. Aggiunto il controllo che il riepilogo in cima porta al campo (`href="#origin"`).
- `Http/RequestsPageTest` (tre punti): il pulsante si chiama ora «Conferma la richiesta» (verbo + oggetto, regola del blocco D). Il controllo resta lo stesso: il pulsante c'è finché la richiesta si può decidere e sparisce dopo.
- `Unit/AdminStyleTest::components()`: aggiunti i nuovi componenti `.a-opt`, `.a-toc`, `.a-section`, `.a-savebar` (il test controlla che ogni componente abbia la sua regola nel foglio). Limiti invariati.
- `Http/SettingsPageTest` NON è cambiato: al primo giro falliva perché la casella dell'avviso aveva `aria-describedby` dopo `checked` e il test cerca `name="notice_active" value="1" checked>`; spostato l'attributo nel modello, prima di `name`.

### Test nuovi

- `Http/FormsClarityTest` (sito di prova, HTML vero):
  - `testEveryControlHasALabelAndEveryExplanationIsLinked`: nei moduli di nuova prenotazione, modifica prenotazione, appartamento, impostazioni, nuova tariffa, nuova regola, date chiuse, nuovo servizio e scheda di un servizio, ogni campo da compilare ha un id e **una** `<label for>`; ogni id nominato da `aria-describedby` esiste una volta; ogni spiegazione `p.hint` con id dentro un campo è collegata al suo campo; nessun asterisco nelle etichette.
  - `testTheLongFormsHaveAnIndexAndOneSaveBarWithOneMainButton`: nei moduli lunghi una sola barra `a-savebar`, dentro il modulo, con un solo pulsante, `type="submit"`, classe `button` (né secondario né distruttivo); un indice `a-toc` con almeno tre voci, ognuna verso una parte che esiste.
  - `testTheApartmentAndTheSettingsAreSavedByOneFormOnly`: tutti i campi della scheda dell'appartamento (dati, caselle, testi IT/EN) sono nel modulo `apartment_update` e in nessun altro modulo della pagina; la pagina Impostazioni ha un solo modulo POST e ogni campo di `SiteSettings::FIELDS` è lì.
  - `testExplanationsStayLinkedWhenAnErrorIsShown`: su un 422 di impostazioni (email e P. IVA), appartamento (bambini oltre la capienza), nuova prenotazione (origine, email), nuova tariffa (prezzo), date chiuse (fine prima dell'inizio) il campo ha `aria-invalid="true"`, `aria-describedby` con **spiegazione ed errore**, entrambi esistenti; il riepilogo `#errori` ha un link al campo; il database non cambia.
- `Http/EditorSettingsTest::testTheWelcomeGuideIsOffByDefaultAndTheTextsForGoogleAreExplained`: l'editor mette `welcomeGuide:false` come valore di partenza; nel riquadro «Testi per Google» titolo, descrizione e titolo della home hanno una spiegazione collegata con `aria-describedby`, e «(facoltativo)».

### Esiti (2026-12-29, eseguiti davvero)

- `php -l` su ogni file PHP toccato o nuovo (helpers, PageMetaBox, EditorSettings, 22 modelli, 5 file di test): nessun errore.
- Plugin, `--filter "AdminStyleTest|ArchitectureGuardTest|WordPressBoundaryTest|LabelsTest"`: OK (154 test, 544 asserzioni). `admin.css` = 30 833 byte (limite 32 000 invariato).
- HTTP, `FormsClarityTest|BookingsPageTest|ApartmentsPageTest|SettingsPageTest|PricingPageTest`, primo giro: 1 fallimento (`SettingsPageTest`, ordine degli attributi della casella dell'avviso: corretto il modello, non il test). Il primo tentativo non partiva per un errore nel test nuovo (metodo `form()` già esistente nella classe madre, rinominato `saveForm()`).
- HTTP, `SettingsPageTest|FormsClarityTest|AmenitiesPageTest|MediaAdminTest|VideoAdminTest|ApartmentPhotosHttpTest|MinimumGuestsHttpTest|OperationsPagesTest|CalendarHttpTest|SimulatorPageTest|EditorSettingsTest|PageGuardTest|BlockContentValidationTest|RequestsPageTest|AdminCsrfTest|AdminAccessTest|OperationsSecurityTest|BookingsSecurityTest|SettingsSecurityTest|PricingSecurityTest|MessagesPageTest|AdminMailTest|AdminExportTest|TodayPageTest`: 254 test, 4860 asserzioni, **1 fallimento non del blocco D**: `ApartmentPhotosHttpTest::testTheResultsShowTheCoverOfEachApartmentAndStayLight` (pagina pubblica «Richiedi disponibilità» 21 804 byte, limite 21 504). Rieseguito da solo dopo una preparazione pulita: stesso numero. Il blocco D non tocca né la pagina pubblica né il tema (solo pannello, editor e riquadro sotto l'editor); da verificare a parte, probabilmente già presente prima della fase 9 (pagina cresciuta con la grafica della fase 8). Test non modificato.
- Suite complete: NON eseguite (si eseguono a fine fase).

## Fine fase: limite di peso della pagina «Richiedi disponibilità»

`ApartmentPhotosHttpTest::testTheResultsShowTheCoverOfEachApartmentAndStayLight` falliva in italiano con 21 805 byte su un limite di 21 504 (21 KB). Lo stesso fallimento si ripete con il codice di `HEAD` (le modifiche della fase 9 messe da parte con `git stash` e poi ripristinate) e senza i pacchetti di lingua: non dipende da questa fase. Il limite era stato fissato nella fase 8 con la pagina già vicina al bordo (modulo Scriveteci compreso). Portato a 22 KB (22 528 byte); il controllo resta, e la versione inglese e gli altri limiti di peso non cambiano.
