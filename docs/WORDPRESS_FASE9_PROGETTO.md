# Fase WP 9 – Pannello semplice: progetto

Data: 2026-12-29

**Decisioni prese con l'utente (2026-12-29):** D1 = a, D2 = a (permesso di scaricare il pacchetto `it_IT` dato in chat, lingua del solo utente amministratore), D3 = a (§9). Ordine dei blocchi: A → C → B → D.

Ho letto: `AGENTS.md`, `docs/WORDPRESS_ARCHITETTURA.md`, `docs/DECISIONS.md` (22b, WP 2–8), `docs/SPEC.md` §14, poi `Menu.php`, `Page.php`, `RecordPage.php`, `View.php`, `helpers.php`, `CalendarPage`, `BlocksPage`, `HomePage`, `RequestsPage`, `BookingsPage`, `MessagesPage`, `SettingsPage`, `ApartmentsPage`, `Front/Surface.php`, `Auth/SessionGuard.php`, `Media/UploadGate.php`, `Front/PageMetaBox.php`, i template `templates/admin/*`, `assets/admin.css`, `AdminStyleTest` e i test HTTP che toccano queste schermate. Non ho modificato file.

**`docs/SPEC.md` non va cambiata.** Il §14 chiede quattro menu (Gestione, Listino, Sito, Sistema), un calendario semplice e la possibilità di creare e togliere blocchi: tutto resta vero.

---

## 0. Cose emerse dal codice che vincolano il progetto

1. **Il titolare È l'amministratore** (decisione «Account» B). Se nascondiamo Plugin, Aggiornamenti e Impostazioni, li nascondiamo all'unica persona che può usarli. Per questo serve una via d'accesso esplicita (pagina «Sistema › WordPress») e un interruttore per persona.
   - `remove_menu_page` toglie solo la voce del menu: la schermata resta raggiungibile con il suo indirizzo.
2. **CSP dell'admin.** È solo `frame-ancestors 'self'` (`Page::sendHeaders`), quindi uno script caricato da file sarebbe tecnicamente permesso.
   - Però la decisione 22b dice «nessuno script nell'admin» e `AdminStyleTest` vieta `<script` e `style="` nei template.
   - Scelta: **fase 9 senza JavaScript.** Il calendario lavora a soli link GET e moduli POST.
   - Conseguenza: barre e posizioni del calendario si fanno con `colspan` della tabella, non con griglie CSS e posizioni in linea.
3. **Due moduli non si possono dividere in schede con moduli separati:**
   - `ApartmentsPage.php:176-187`: ogni campo assente vale `''`, ogni casella `'0'` e `amenity_ids` diventa vuoto. Salvare una sola «scheda» cancellerebbe i servizi e spegnerebbe le caselle.
   - `SettingsPage.php:63`: `notice_active` assente vale «spento». Salvare un'altra scheda spegnerebbe l'avviso.
   - Resta quindi **un solo modulo per pagina**, diviso in sezioni, con un indice di ancore e una barra di salvataggio fissa in basso.
4. **Insidia dell'impaginazione.** `ListFilters::queryParams()` (`ListFilters.php:115-125`) scarta lo stato vuoto.
   - Se la vista predefinita diventa «Da gestire» e «Tutte» corrisponde allo stato vuoto, la pagina 2 di «Tutte» tornerebbe a «Da gestire».
   - Rimedio: «Tutte» deve essere un valore esplicito (`stato=tutte`) che passa anche nei link di pagina.
5. **I blocchi possono sovrapporsi tra loro** (`BookingService.php:771`: «overlapping blocks are harmless»). Le prenotazioni confermate no. Le richieste in attesa possono sovrapporsi a tutto. Il calendario deve quindi:
   - unire i blocchi sovrapposti;
   - mettere le richieste su righe separate.
6. **Una pagina creata con «Aggiungi pagina» darebbe 404** (`Resolver`: passa solo l'elenco ammesso, decisione WP 4). Oggi l'ingresso è visibile: è una trappola da chiudere.
7. **Ogni nuova lettura va in `AdminQueryRepository`** (PDO, niente WordPress: lo verifica `ArchitectureGuardTest`). I calcoli dell'impaginazione del calendario vanno in una classe pura `src/Admin/`, provabile senza WordPress.
8. **Budget di `admin.css`:** 20 100 byte su un limite di 24 000; circa 121 regole su 260. Il calendario, «Oggi» e gli elenchi non ci stanno nei byte: vedi §6.

---

## 1. Schermate di WordPress: nascondere, semplificare o tenere

Le semplificazioni valgono solo per chi ha `lavolta_manage` **e** ha l'interruttore «Menu completo di WordPress» spento (meta utente `lavolta_wp_full`, spento di partenza). Un editor, o il tecnico con l'interruttore acceso, vede WordPress standard.

Non tolgo nessuna capability e non blocco nessuna schermata: cambiano solo menu, barra, avvisi e due reindirizzamenti.

| Schermata WP | Decisione | Perché / come |
|---|---|---|
| **Bacheca** (`index.php`) | **Nascondere + reindirizzare** a Gestione › Oggi (`load-index.php`, 302) | Pannello di benvenuto inglese, Salute del sito e Bozza veloce non servono. `landOnHome` porta già lì dopo il login; mancava il clic su «Dashboard». |
| **Aggiornamenti** (`update-core.php`) | Nascondere voce e badge; link in Sistema › WordPress | Aggiornamenti automatici (decisione 6A); il controllo mensile è del tecnico. |
| **Articoli, Commenti** | Già nascosti (`Surface::hideMenus`) | — |
| **Pagine › Tutte le pagine** (`edit.php?post_type=page`) | **Semplificare**, voce di menu nascosta | Doppione di Sito › Pagine, che è l'ingresso giusto (stato delle sezioni, riparazione). La schermata resta, perché il pulsante «indietro» dell'editor porta lì e perché `PageGuardTest` e `SecurityHeadersTest` la aprono. Si tolgono «Aggiungi pagina», Modifica rapida (`page_row_actions`), azioni di gruppo (`bulk_actions-edit-page`) e viste; in cima un avviso con link: «Le pagine del sito sono fisse: si aprono da Sito › Pagine». |
| **Aggiungi pagina** (`post-new.php?post_type=page`) | Nascondere + reindirizzare a Sito › Pagine con un messaggio | Una pagina nuova sarebbe 404 (punto 0.6). |
| **Editor a blocchi** delle 14 pagine | **Tenere**, con due ritocchi | Lo schema bloccato e le note esistono già (`EditorSettings`). Ritocchi: guida di benvenuto spenta di partenza; nel meta box «Testi per Google e bozza» stesso schema dei campi del §5 (etichetta breve, spiegazione, esempio). Niente di più: `EditorSettingsTest` e la trappola 11 della fase 6 consigliano prudenza. |
| **Media** (`upload.php`) | Nascondere la voce + avviso in cima alla schermata | Sito › Foto è l'unico punto con provenienza, diritti e testo alternativo IT/EN. La libreria resta dentro l'editor per *scegliere* le foto; i caricamenti sono già rifiutati con «Carica le foto da Sito › Foto». `media-new.php` resta (lo apre `UploadEntrancesTest`). |
| **Utenti** (`users.php`, `user-new.php`) | Nascondere | Account unico. |
| **Profilo** (`profile.php`) | **Tenere**, raggiungibile dal nome in alto a destra; togliere la scelta dei colori | Serve per email e nome. Riautenticazione già presente (`PasswordRules`). La password si cambia di preferenza da Sistema › Accesso, che lo dice. |
| **Impostazioni WP** (Generali, Lettura, Permalink, Privacy…) | Nascondere; link in Sistema › WordPress | Fuso, pagina iniziale e permalink sono bloccati o sorvegliati. Unica utilità per il titolare: la lingua (§1.3). |
| **Aspetto** (temi), **Plugin** | Nascondere; link in Sistema › WordPress | Un cambio di tema o un plugin sbagliato rompono il sito. Restano raggiungibili per gli ZIP (decisione WP 7). |
| **Strumenti** | Nascondere la voce; link mirati | «Esporta/Cancella dati personali» (decisione 13A) va in **Sistema › Export**, sezione «Un ospite chiede i suoi dati». «Salute del sito» va in Sistema › WordPress («Controlli del sito»). |
| **Barra in alto (admin)** | **Semplificare** (`admin_bar_menu`, priorità alta) | Si tolgono logo WP, «+ Nuovo», commenti e aggiornamenti. Restano «Vedi il sito» e il proprio nome (Profilo, Esci). Si aggiunge «Richieste da gestire: N» solo se N > 0. |
| **Avvisi** (`admin_notices`) | Solo nelle pagine del plugin, togliere i richiami del core (`update_nag`, `maintenance_nag`) | **Non** `remove_all_actions`: l'avviso di aggiornamento fallito del database (`Plugin.php:206`) deve restare. |
| **Piè di pagina WP** | Svuotare `admin_footer_text` e `update_footer` nelle pagine del plugin | Rumore. |
| **Opzioni schermo / Aiuto** | Niente da fare | Le pagine del plugin non le hanno. Sulle schermate WP ancora visibili non si tocca. |
| **Schermata di accesso** | **Semplificare** | Il logo porta a `home_url()` col nome del sito (`login_headerurl`, `login_headertext`); niente selettore di lingua (`login_display_language_dropdown` falso). «Ricordami» è già nascosta. |

### 1.1 Rapporto tra pagine del plugin e schermate WP

| Area | Pagina del plugin (da usare) | Doppione WP | Cosa succede |
|---|---|---|---|
| Testi delle pagine | Sito › Pagine → «Modifica» apre l'editor | Pagine › Tutte le pagine | Voce WP nascosta; la schermata semplificata rimanda a Sito › Pagine |
| Foto e video | Sito › Foto | Media | Voce nascosta, avviso sulla schermata, scelta nell'editor invariata |
| Password, uscita da tutti | Sistema › Accesso | Profilo | Profilo resta per email e nome; Accesso lo dice con un link |
| Marchio, contatti, CIN | Sito › Impostazioni | Impostazioni › Generali (titolo del sito) | Generali solo da Sistema › WordPress |
| Dati personali | Sistema › Export (sezione nuova con i due link) | Strumenti › Privacy | Link diretti |
| Controlli di produzione | Sistema › WordPress → Salute del sito | Strumenti › Salute | Link |

### 1.2 Nuova pagina «Sistema › WordPress» (`WordPressPage`, slug `lavolta-wordpress`)

- **Link diretti spiegati:** Aggiornamenti, Plugin, Temi, Utenti, Impostazioni generali, Salute del sito. Ognuno con una riga di spiegazione e la frase «Di solito non serve: lo fa il tecnico».
- **Interruttore «Mostra il menu completo di WordPress»:**
  - modulo POST, nonce `wp_full` legato all'id utente, `verifyPost`;
  - salva la meta utente e torna con PRG 303;
  - lo Storico non serve: è una preferenza, non un dato aziendale.
- **Lingua del pannello:** stato e istruzioni (§1.3).

### 1.3 Lingua italiana del pannello

- **Cosa serve:** i pacchetti di lingua del core per WordPress 7.2 `it_IT` (`it_IT.mo/.po/.l10n.php`, `admin-it_IT.*`, `admin-network-it_IT.*`, `continents-cities-it_IT.*`) in `wp-content/languages/`.
  - Si scaricano da `downloads.wordpress.org/translation/core/…` con `wp language core install it_IT`, oppure da Impostazioni › Generali › Lingua del sito.
  - **È un download esterno: serve il permesso dell'utente**, sia in sviluppo sia in produzione.
- **Proposta:** lingua **dell'utente**, non del sito: `wp user update <id> --locale=it_IT` oppure Profilo › Lingua.
  - Il sito pubblico non cambia: i testi IT/EN vengono da `content/*.php`, e `switch_to_locale('en_US')` resta per l'inglese.
  - Il servizio `wordpress-test` resta **inglese**, così i test che leggono testi di WordPress non cambiano.
  - Il passo va in `docs/WORDPRESS_INSTALLAZIONE.md`; le traduzioni si aggiornano poi con gli aggiornamenti automatici.
- **Ripiego senza permesso:** il pannello resta inglese solo nelle parti di WordPress rimaste visibili (barra in alto, Profilo, editor). Il resto è già italiano o nascosto.
  - Niente traduzioni fatte da noi con il filtro `gettext`: fragili e da mantenere a ogni versione.
  - Sistema › WordPress mostra «Lingua del pannello: inglese, pacchetto italiano non installato» con le istruzioni.

---

## 2. Navigazione del plugin

**Gestione:** Oggi · Calendario · Richieste (N) · Messaggi (N) · Prenotazioni.

- «Blocchi di disponibilità» **esce dal menu**: si raggiunge da Calendario («Date chiuse»), come oggi «Conferma la password».
  - La classe e lo slug `lavolta-blocchi` restano: test, `REVIEWED_PAGES` e `OperationsSecurityTest`.
  - Si nasconde con `remove_submenu_page` in `Menu::hidePages`, non su `admin_menu` (vedi DECISIONI WP 2, blocco A).
- «Home» diventa **«Oggi»**: lo slug `lavolta` resta.
- **Contatori nel menu** (`<span class="awaiting-mod">`) su Richieste (in attesa e non scadute) e Messaggi (nuovi):
  - una sola query di conteggio, calcolata una volta per richiesta, dentro `try/catch`: con PDO giù non compare nessun contatore, nessun errore;
  - costo: la connessione PDO si apre anche nelle schermate WP; si accetta perché la Bacheca non c'è più.

**Listino, Sito, Sistema** non cambiano ordine (`testTheMenusOfThePluginAreInTheirOrder`). In Sistema si aggiunge «WordPress» in fondo.

**Dentro le pagine:** intestazione con il titolo e al massimo un'azione principale a destra («Nuova prenotazione», «Chiudi date»), e un link «← Torna a …» sopra il titolo nelle schermate di dettaglio.

---

## 3. Gestione › Oggi (sostituisce le 6 cifre)

Ordine (le colonne vanno a capo sotto 782 px):

1. **Avvisi**, solo se ci sono, ognuno con link:
   - email non inviate (`failed`), coda ferma;
   - richieste **scadute** da chiudere («arrivo già passato: si possono solo rifiutare»);
   - ≥ 10 accessi falliti;
   - errore di aggiornamento del database: resta l'avviso esistente.
2. **Da fare: richieste in attesa** (le prime 5, arrivo più vicino per primo):
   - righe con nome, appartamento, soggiorno compatto («10–15 giu 2027 · 5 notti»), persone, totale preventivato e «ricevuta 2 giorni fa»;
   - riga intera cliccabile verso la richiesta;
   - link «Chiama» (`tel:`) ed «Email» (`mailto:`) se presenti;
   - «Vedi tutte (N)».
   - **Nessun Conferma/Rifiuta da qui:** la pagina della richiesta mostra il cambio di prezzo e lo stato «scaduta», e il rifiuto ha il passaggio con l'anteprima dell'email.
3. **Messaggi nuovi:** gli ultimi 3 (nome, inizio del testo, quando) e «Vedi tutti (N)».
4. **Arrivi e partenze**, oggi, domani e i prossimi 5 giorni, raggruppati per giorno («Oggi, lunedì 29 dicembre»): ospite, appartamento, persone, notti. Vuoto: «Nessun arrivo né partenza nei prossimi 7 giorni».
5. **Stanotte:** «4 appartamenti occupati su 6 · 1 chiuso», con i nomi e il link al calendario del mese.
6. **Azioni rapide:** «Nuova prenotazione manuale», «Chiudi delle date», «Apri il calendario», «Prova un prezzo» (Simulatore).
7. **In fondo, in piccolo:** le cifre di oggi che restano utili (prenotazioni future, blocchi futuri), sempre come link.

**Query nuove** in `AdminQueryRepository`, tutte con «oggi» = `BusinessDay::today()`:

- `pendingRequestsByArrival(today, limit)`;
- `expiredPendingCount(today)`;
- `movements(from, to)`: arrivi e partenze confermati;
- `occupancyOn(date)`;
- `recentMessages(limit)` in `ContactMessageRepository`.

Al massimo una decina di query, nessuna dipende dal numero di righe.

---

## 4. Calendario (rifatto)

### 4.1 Vista mese (≥ 783 px)

- **Tabella**, una riga per appartamento, una colonna per notte. «Notte del 10» = dal 10 all'11: la spiegazione sta in una riga sopra la tabella e nel `caption`.
- **Intestazione su due righe:** iniziale del giorno («lu ma me gi ve sa do») e numero.
  - Sabato e domenica con fondo `--a-weekend-bg`.
  - Oggi con `aria-current="date"`, bordo marcato e testo «oggi» per i lettori di schermo.
- **Si sta in 1024 px:** `table-layout: fixed`, colonna appartamento circa 8 rem, colonne dei giorni uguali (circa 22 px), carattere piccolo, nessuno scorrimento orizzontale. Lo scorrimento resta solo come ripiego sotto i 900 px, se il menu è aperto.
- **Prenotazione confermata** = una cella con `colspan` = notti nel mese:
  - fondo pieno verde (`--a-ok-*`), testo «Rossi · 5 n.» con troncamento (`text-overflow`);
  - `aria-label` e `title` completi: «Prenotazione n. 12, Mario Rossi, dal 10/06 al 15/06, 5 notti»;
  - link al dettaglio.
  - Se continua dal mese prima o in quello dopo: classe `cal-cont-start` o `cal-cont-end` (bordo spezzato) e «◂» o «▸» nel testo.
- **Date chiuse (blocchi)** = barre a righe oblique (le variabili `--a-hatch-*` esistono già):
  - testo «Chiuso» più il motivo;
  - blocchi sovrapposti **uniti** in una sola barra (l'etichetta elenca i motivi);
  - link a «Date chiuse» filtrato su appartamento e mese, dove si rimuovono.
- **Richieste in attesa (non scadute):** sotto la riga dell'appartamento, righe sottili «in attesa» (`th scope="row"` con testo «Richieste in attesa»), una per ogni «corsia».
  - Corsie riempite in modo greedy (avido) dal server, così due richieste sovrapposte non si coprono.
  - Barra a bordo tratteggiato con colori `--a-wait-*`, testo «? Bianchi», link alla richiesta.
  - Nessuna riga se il mese non ha richieste per quell'appartamento.
- **Non solo colore:** ogni barra ha testo e un motivo grafico diverso (pieno, righe, tratteggio).
  - Legenda in cima: `<ul class="cal-legend">` con campione e parola («Prenotata», «Chiusa», «Richiesta in attesa», «Libera», «Oggi»).
- **Notte libera** = link (vedi 4.3). Le notti passate sono libere ma senza link.

### 4.2 Strumenti sopra il calendario (tutto GET)

- «‹ novembre» · **dicembre 2026** · «gennaio ›» · «Oggi».
- Scelta del mese con due `select` (mese, anno) e un pulsante «Vai». Non `input type=month`: Firefox e Safari non lo hanno.
- **Filtro appartamento:** «Tutti» oppure uno. Con un appartamento solo, **tre mesi uno sotto l'altro** (stesso componente, una riga per mese).
- Link «Date chiuse (elenco)» e «Nuova prenotazione manuale».

### 4.3 Selezione delle notti libere senza JavaScript (due clic)

1. Clic su una notte libera: `?page=lavolta-calendario&mese=…&sel_apt=3&sel_da=2027-06-10#scelta`.
   - La pagina si riapre con la cella marcata «arrivo scelto» e un riquadro (`role="status"`, ancora `#scelta`): «Arrivo 10/06 in Appartamento Rosa. Ora scegli l'ultima notte, oppure:» [Solo questa notte] [Annulla].
   - Nella riga di Rosa le notti libere **consecutive** dopo il 10 (fino alla prima occupata) diventano link con `sel_al`. Le altre celle non sono link in questo stato.
2. Secondo clic: riquadro «Rosa, dal 10/06 al 14/06 (4 notti)» con:
   - **[Nuova prenotazione manuale]**: link a `prenotazioni&view=nuova&apartment_id=3&check_in=…&check_out=…`;
   - **modulo breve «Chiudi queste date»**: motivo facoltativo, POST a `lavolta-blocchi` con il nonce `block_create` esistente e `torna=calendario&mese=2027-06`;
   - [Annulla].
3. **Regole:**
   - `sel_*` si validano sul server (`StayDates::isValidDate`, appartamento esistente, «da» non passato, notti libere ricontrollate);
   - con un valore non valido la selezione si ignora in silenzio (200), non c'è errore;
   - i GET **non scrivono nulla**;
   - il ritorno dopo il blocco è una **lista chiusa** (solo `calendario` con `mese` valido), mai un URL ricevuto: nessun open redirect.
   - La disponibilità resta ricontrollata dal servizio sotto lock: una notte occupata nel frattempo dà il 409 di sempre.
4. **Precompilazione:** `BookingsPage::newForm` e `BlocksPage::index` accettano dalla query `apartment_id`, `check_in`/`check_out` (`start_date`/`end_date`), validati e ignorati se non validi. L'utente può comunque cambiarli prima di salvare.

### 4.4 Telefono (< 783 px)

- Stesso HTML, seconda rappresentazione: **agenda per appartamento**, un `<section>` per appartamento con elenco cronologico del mese: «10–15 giu · Rossi (5 notti) · Prenotata», «20–23 giu · Chiuso: lavori», «Richiesta in attesa: 25–28 giu, Bianchi», «Libero: 1–9, 16–19, 24–30».
- Le parti libere hanno il link «Scegli» (stesso flusso).
- La tabella è `display:none` sotto 783 px e l'agenda sopra: il lettore di schermo legge una sola versione.

### 4.5 Tastiera e lettori di schermo

- Link «Salta al calendario» e «Salta all'agenda». Ordine di tabulazione riga per riga. Focus visibile già nel foglio di stile.
- `th scope` su righe e colonne, `caption` con il mese.
- Ogni link ha un `aria-label` completo: «Notte del 10 giugno, Appartamento Rosa, libera: scegli come arrivo».

### 4.6 Classe pura `src/Admin/CalendarMonth.php`

Niente WordPress, in `LaVolta\Admin` come `Labels`.

- **Riceve:** mese, oggi, appartamenti, prenotazioni, blocchi, richieste.
- **Restituisce per appartamento:** segmenti `{type, startDay, nights, id(s), label, contBefore, contAfter}`, celle libere, corsie delle richieste, settimana e weekend dei giorni, e i dati dell'agenda.

Il template solo stampa. `CalendarPage` aggiunge `requestsInRange(start, end, today)` (solo `pending` con `check_in >= today`).

---

## 5. Elenchi e moduli

### 5.1 Elenchi (Richieste, Prenotazioni, Messaggi, Date chiuse, Email)

- **Viste come schede-link (`a-tabs`) con contatore**, al posto del riquadro filtri:
  - Richieste: **Da gestire (N)** [predefinita] · Confermate · Rifiutate · Cancellate · Tutte.
  - Prenotazioni: **In arrivo e in corso** [predefinita: confermate con `check_out >= oggi`, ordine `check_in ASC`] · Passate · Cancellate · Tutte.
  - Messaggi: **Nuovi** [predefinita] · Gestiti · Tutti.
  - Si implementano nella pagina:
    - parametro **assente** → vista predefinita;
    - `stato=tutte` → nessun filtro;
    - `queryParams()` e `_pagination` riportano sempre `stato` (punto 0.4).
  - Le Prenotazioni hanno bisogno di un parametro `periodo=future|past` in `ListFilters`, validato come gli altri, e dell'ordine che dipende dalla vista.
  - Messaggi passa da `status` a `stato` per coerenza; `status` resta accettato.
- **«Altri filtri»** (appartamento, periodo, origine) in un `<details>`, aperto se uno è impostato; mostra «Filtri attivi: Rosa · dal 01/07» con «Togli i filtri».
- **Righe:** poche colonne, senza scorrimento orizzontale a 1024 px. Esempio per le Richieste: Stato · Cliente (con riferimento sotto, in piccolo) · Appartamento · Soggiorno («10–15/06/2027 · 5 n.», `white-space:nowrap`) · Persone («2 + 1 bamb. · 1 anim.») · Totale · Ricevuta («2 giorni fa», data completa nel `title`).
  - Si aggiungono `Labels::stayRange()`, `nights()` e `ago()`.
- **Riga intera cliccabile senza JS:** il nome è il link `a-row-link`, con `::after` posizionato su tutta la riga (`tr{position:relative}`). Nessun altro elemento interattivo nella riga, così l'«Apri» separato sparisce.
- **Stati:** badge con testo; scaduta = badge proprio «Scaduta» e non un `tag` aggiunto.
- **Telefono:** `table.a-cards` + `data-label` su ogni cella (già previsti in 22b, mai usati).
- **Vuoto:** `a-empty` con una frase utile («Nessuna richiesta da gestire. Le nuove richieste arrivano anche per email.»).

### 5.2 Moduli: uno schema solo

- **Etichetta breve** (nome della cosa) + **«(facoltativo)»** sui campi facoltativi; niente asterischi.
- **Spiegazione** (`hint`) e **«Esempio:»** (`a-example`) sotto l'etichetta e prima del campo.
  - Il campo punta a entrambi con `aria-describedby="hint-x err-x"`.
  - Va cambiato `invalid_attrs`: oggi mette solo l'errore e sovrascriverebbe la spiegazione. Helper nuovo `field_attrs($errors, $field, $id, ?$hintId)`.
- **Errori:** riepilogo in cima con link ai campi (`#campo`), più l'errore sotto il campo (come oggi).
- **Sezioni** con `fieldset`/`legend` o `h2`. Nei moduli lunghi (Appartamento, Impostazioni, Regola di prezzo, Prenotazione manuale) un **indice di ancore** in cima (`a-toc`). Un solo `<form>` (punto 0.3).
- **Barra di salvataggio fissa** (`a-savebar`, `position:sticky; bottom:0`) dentro il modulo, con un solo pulsante principale. Le azioni distruttive stanno fuori dalla barra, in fondo, separate.
- **Prenotazione manuale** in tre sezioni: Soggiorno (appartamento, origine, date, persone) · Ospite · Prezzo (totale + «Calcola dal listino»).
- **Regole di scrittura** (`docs/COMMANDS.md`, «Componenti dell'admin»):
  - pulsanti = verbo + oggetto («Conferma la richiesta», «Chiudi le date», «Salva l'appartamento»);
  - date sempre gg/mm/aaaa, partenza esclusa detta una volta sola («l'ultimo giorno è quello di partenza: quella notte resta libera»);
  - «blocco» si chiama nell'interfaccia **«date chiuse»** (vedi D3);
  - niente sigle P/B.

---

## 6. Accessibilità, stile, limiti

- **Nuove variabili `--a-*`:** `weekend-bg`, `today`, `booking-bg/fg`, `request-border`; si riusano `wait-*`, `hatch-*`, `ok-*`.
  - Ogni coppia nuova entra in `testEveryPairMeetsWcagAa`: testo 4,5:1, bordo del tratteggio e segno di «oggi» 3:1.
- **Componenti nuovi:** `a-row-link`, `a-toc`, `a-savebar`, `cal-*` (legenda, barre, continuazione, corsia, agenda, selezione), `a-nowrap`, `a-today-list`.
  - `.stats`, `.cell-booking` e `.cell-block` restano finché qualcosa li usa; altrimenti si tolgono **insieme** alla lista `components()` di `AdminStyleTest`.
- **Budget:** stima +8 KB (calendario ~4, elenchi e Oggi ~2,5, moduli ~1,5, barra ~0,3). **`MAX_BYTES` da 24 000 a 32 000**, `MAX_RULES` resta 260 (stima ~190). Va registrato in DECISIONS: supera la riga «Budget» della 22b.
  - Scartato: un secondo foglio solo per il calendario. Più test e più caricamenti, per 4 KB.
- **Bersagli da 44 px** (`--a-target`) su schede, pulsanti e link «Scegli» dell'agenda.
  - Le celle del mese sono più piccole (circa 22 px): l'eccezione WCAG 2.5.8 vale perché esiste l'alternativa equivalente (agenda e campi data dei moduli). Va scritto nel test report.
- Movimento ridotto e nessun `outline:none`: già controllati.

---

## 7. Blocchi di lavoro

Ordine consigliato: **A → C → B → D** (il calendario è la richiesta più forte; B riusa i formati di C). Ognuno con baseline dei test prima e suite mirate durante il blocco.

### Blocco A – Cornice WordPress semplificata

**File:**
- nuovo `src/Wp/Admin/Simplify.php`: menu WP, barra, avvisi, piè di pagina, redirect di `index.php` e `post-new.php?post_type=page`, semplificazione di `edit.php?post_type=page` e `upload.php`, scelta dei colori del profilo;
- `src/Wp/Plugin.php` (registrazione);
- `src/Wp/Admin/Menu.php`: ordine Oggi · Calendario · Richieste · Messaggi · Prenotazioni, Blocchi nascosti, contatori, pagina WordPress;
- `src/Wp/Admin/Pages/WordPressPage.php` + `templates/admin/wordpress/index.php`;
- `src/Wp/Auth/SessionGuard.php` (schermata di accesso);
- `templates/admin/export/index.php` (link dati personali), `templates/admin/access.php` (rimando a Profilo);
- `docs/WORDPRESS_INSTALLAZIONE.md` (lingua).

**Test da aggiornare:**
- `AdminAccessTest`: `REVIEWED_PAGES` + `WordPressPage`; `testTheMenusOfThePluginAreInTheirOrder` legge `admin.php?page=lavolta` invece di `index.php`;
- `HttpTestCase::PLUGIN_PAGES` + `lavolta-wordpress`;
- `SettingsPageTest:16` (`index.php` → pagina del plugin);
- `WordPressSurfaceTest:111-113` (la voce Pagine ora è nascosta: si prova che manca per il gestore, che c'è con l'interruttore acceso e che la schermata risponde 200);
- `ContentParityTest:87,99,126,134` (`index.php` ora 302: usare `admin.php?page=lavolta`, dove `admin_init` gira lo stesso).

**Test nuovi (`AdminSimplifyTest`):**
- il gestore su `/wp-admin/` arriva a Oggi; l'editor no (`AdminAccessTest:97` invariato);
- menu WP assenti; con l'interruttore acceso presenti;
- `plugins.php`, `update-core.php`, `options-general.php`, `site-health.php` rispondono 200;
- `post-new.php?post_type=page` reindirizza e non crea nulla;
- su `edit.php?post_type=page` mancano «Modifica rapida» e «Aggiungi», restano i link di modifica (`PageGuardTest` invariato);
- interruttore: nonce e capability (403 senza), PRG;
- avviso di aggiornamento fallito ancora visibile sulle pagine del plugin;
- contatori assenti con PDO giù (estendere `AdminDatabaseDownTest`);
- logo di accesso verso `home_url`.

**Accettazione:**
- il gestore non vede voci WP inglesi nel menu; dal login arriva a Oggi;
- da Sistema › WordPress raggiunge aggiornamenti e plugin in due clic;
- nessun test di sicurezza cambia esito.

### Blocco C – Calendario e date chiuse

**File:**
- nuovo `src/Admin/CalendarMonth.php`;
- `src/Repository/AdminQueryRepository.php`: `requestsInRange`, `blocks()` con filtro per appartamento e periodo;
- `src/Wp/Admin/Pages/CalendarPage.php`: filtro, tre mesi, selezione;
- `templates/admin/calendar/index.php` + `_month.php` + `_agenda.php`;
- `BlocksPage.php` + `templates/admin/blocks/index.php`: titolo «Date chiuse», precompilazione, filtro, `torna` in lista chiusa;
- `BookingsPage::newForm` + `bookings/new.php`: precompilazione;
- `assets/admin.css`, `AdminStyleTest` (`MAX_BYTES`, coppie, componenti).

**Test da aggiornare:**
- `OperationsPagesTest:36-40,55,160-171`: contano `cell-booking`/`cell-block` per notte. Ogni barra porta `data-nights="N"`, `data-from`, `data-to`: si somma `data-nights`. Il confine luglio/agosto resta provato (3 + 2);
- `OperationsPagesTest:243` (Oggi, vedi B);
- `EndToEndTest:86` resta valido (il nome compare).

**Test nuovi:**
- Unit `CalendarMonthTest`: mesi di 28, 29, 30 e 31 giorni; soggiorno a cavallo del mese; partenza esclusa; blocchi sovrapposti uniti; blocco attaccato a una prenotazione; corsie di richieste sovrapposte; richiesta scaduta esclusa; weekend; oggi; mese senza nulla.
- HTTP:
  - legenda e intestazioni dei giorni presenti;
  - `aria-current="date"` solo nel mese corrente;
  - `sel_*` non validi ignorati (200, nessuna scrittura);
  - la selezione non scrive (`assertDatabaseUnchanged`);
  - il blocco dal calendario torna al mese giusto; `torna=https://evil` → elenco Date chiuse;
  - precompilazione della prenotazione manuale (valori non validi ignorati);
  - il POST resta protetto (`OperationsSecurityTest` invariato);
  - nessun `<script`/`style=` (già coperto).

**Accettazione:**
- a 1024 px il mese di 31 giorni sta senza scorrimento (prova a schermo);
- con tre clic si crea un blocco o si arriva alla prenotazione precompilata;
- legenda leggibile senza colori (prova in scala di grigi);
- tastiera completa; agenda su telefono a 375 px.

### Blocco B – Oggi ed elenchi

**File:**
- `HomePage.php`, `templates/admin/dashboard.php` (riscritta);
- `AdminQueryRepository` (query del §3), `ContactMessageRepository::recent`;
- `src/Repository/ListFilters.php` (`periodo`, `stato=tutte`, `queryParams`);
- `src/Admin/Labels.php` (`stayRange`, `nights`, `ago`);
- `templates/admin/_filters.php` (schede + `details`), `_pagination.php`;
- `requests/index.php`, `bookings/index.php`, `messages/index.php`, `email/index.php`, `blocks/index.php`;
- `MessagesPage.php`, `RequestsPage.php`, `BookingsPage.php` (viste predefinite);
- `admin.css`.

**Test da aggiornare:**
- `AdminAccessTest::testTheDashboardShowsTheFiguresAndLinksOnlyToExistingPages`, `OperationsPagesTest:243` (cifre → nuove sezioni);
- `RequestsPageTest:26-31` («tutte» = `&stato=tutte`);
- `RequestsPageTest:57-70`: conta `<td>LV-`; la riga cambia forma, quindi contare `data-ref=` o `class="a-row-link"`; `pagina=2` deve portarsi `stato`;
- `BookingsPageTest` e `MessagesPageTest` dove aprono l'elenco senza parametri e cercano righe passate o gestite;
- `ListFiltersTest` (valori nuovi).

**Test nuovi:**
- vista predefinita di ogni elenco;
- «Tutte», pagina 2, resta «Tutte»;
- `periodo` non valido dà 400 ed elenco vuoto, come gli altri filtri;
- Oggi con arrivi e partenze di oggi alle 00:30 ora italiana (fuso esplicito, come il test di fase 1);
- richieste scadute contate a parte;
- nessun pulsante POST su Oggi;
- elenchi senza scorrimento a 1024 px (prova a schermo) e a schede sotto 600 px.

**Accettazione:** il titolare apre il pannello e vede subito cosa deve fare oggi e chi arriva; ogni elenco si apre già sul sottoinsieme utile e si cambia con un clic.

### Blocco D – Moduli chiari

**File:**
- `src/Wp/Admin/helpers.php` (`field_attrs`, `field_hint`);
- template: `bookings/new.php`, `bookings/_fields.php`, `bookings/edit.php`, `apartments/edit.php`, `settings/index.php`, `pricing/rate_form.php`, `pricing/rule_form.php`, `amenities/edit.php`, `media/edit.php`, `blocks/index.php`;
- `src/Wp/Front/PageMetaBox.php` (stesso schema nel meta box);
- `src/Wp/Front/EditorSettings.php` (guida di benvenuto spenta);
- `admin.css` (`a-toc`, `a-savebar`), `docs/COMMANDS.md` (regole di scrittura).

**Nessun nome di campo e nessuna logica di salvataggio cambia.**

**Test da aggiornare:** quelli che cercano testi esatti di etichette (grep su `assertStringContainsString` dei moduli: `ApartmentsPageTest`, `SettingsPageTest`, `PricingPageTest`, `BookingsPageTest`). Nessun cambio atteso su POST e codici di stato.

**Test nuovi:**
- ogni `input` o `select` dei moduli ha un `label` collegato;
- ogni spiegazione è collegata con `aria-describedby`, anche con l'errore presente (prova su un 422);
- un solo `<form>` di salvataggio in Appartamento e Impostazioni (protegge dal punto 0.3);
- la barra di salvataggio contiene un solo pulsante principale.

**Accettazione:** su ogni campo il titolare legge a cosa serve e un esempio; i moduli lunghi hanno indice e salvataggio sempre visibile; nessun dato si perde salvando.

---

## 8. Rischi

1. **Test HTTP da cambiare** (elencati per blocco): ognuno va cambiato perché il comportamento cambia di proposito, mai indebolito; motivo scritto in `WORDPRESS_FASE9_TEST.md`. I test di sicurezza (CSRF, capability, editor 403, intestazioni) restano invariati.
2. **Connessione PDO su tutte le schermate admin** per i contatori: guasto silenzioso, ma una connessione in più sull'hosting condiviso (`max_user_connections`). Ripiego: contatori solo sulle pagine del plugin, se in produzione dà problemi.
3. **`tr{position:relative}`** per la riga cliccabile: supportato dai browser attuali; se un browser lo ignora, resta cliccabile il nome (nessuna perdita di funzione).
4. **Celle piccole del mese** (circa 22 px): accettabili solo con l'agenda e i moduli come alternativa equivalente (WCAG 2.5.8).
5. **Plugin futuri di terzi** possono aggiungere menu: con l'interruttore spento compaiono comunque (si nascondono solo le voci core elencate). È voluto: il titolare deve vedere ciò che installa.
6. **Lingua:** senza permesso di download l'editor e il Profilo restano in inglese.
7. **Budget CSS** alzato: il limite resta un controllo, non un obiettivo.

---

## 9. Decisioni per l'utente (consigliata in grassetto)

- **D1 – Schermate di WordPress per il titolare:**
  - **(a) nascoste come in §1, raggiungibili da Sistema › WordPress, con interruttore «menu completo»;**
  - (b) solo riordinate, tutte visibili;
  - (c) nascoste senza interruttore.
  - Motivo di (a): un solo account con pieni poteri; il tecnico riaccende tutto con un clic.
- **D2 – Pannello in italiano:**
  - **(a) permesso di scaricare il pacchetto di lingua `it_IT` di WordPress 7.2 da wordpress.org (sviluppo ora, produzione all'installazione) e di impostarlo come lingua del solo utente amministratore;**
  - (b) nessun download, il pannello resta inglese nelle parti WP rimaste.
- **D3 – Nome dei blocchi nell'interfaccia:**
  - **(a) «Date chiuse»** (nella spiegazione: «blocco di disponibilità»);
  - (b) «Blocchi» come oggi.
  - La SPEC parla di «blocchi di disponibilità» come funzione, non come etichetta: nessuna modifica alla SPEC.

Decisioni tecniche, senza bisogno dell'utente:
- niente JavaScript nell'admin (selezione a due clic);
- niente Conferma/Rifiuta da Oggi;
- un solo modulo per pagina;
- `MAX_BYTES` a 32 000;
- viste predefinite degli elenchi;
- Blocchi fuori dal menu.

Vanno in `docs/DECISIONS.md` come «Decisioni fase WP 9».
