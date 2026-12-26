# Modello delle minacce (threat model)

Stato: **scritto il 2026-10-07 (prompt 16)**, per le superfici che la roadmap 17–27 aggiunge. È breve di proposito: ogni riga è un caso d'abuso, cosa succederebbe, quale controllo lo ferma e in quale fase si realizza. **Ogni fase che aggiunge una superficie aggiunge qui le sue righe** (e il prompt 28 controlla che nessuna superficie manchi). Il punto di partenza per ciò che esiste già è `docs/SECURITY_REVIEW.md`.

Chi attacca, in ordine di probabilità: un bot che scansiona il sito · un visitatore malizioso · qualcuno che ruba o indovina la sessione/password dell'admin · un file o un testo importato che contiene istruzioni · un errore umano del titolare (il caso più frequente).

Legenda impatto: **A** = dati personali o credenziali esposti · **B** = sito compromesso o contenuti falsificati · **C** = disservizio · **D** = perdita di dati.

## 1. Caricamento di file (foto) — prompt 19

| # | Attacco | Impatto | Controllo | Fase |
|---|---|---|---|---|
| U1 | Si carica un file PHP o un'immagine "poliglotta" (immagine valida con codice PHP in coda) e lo si richiama dal web | B | Il tipo si decide dal **contenuto**, non dall'estensione né da `Content-Type`; l'immagine viene **ricodificata** con GD (il codice in coda scompare); `public/media/` non esegue script (`FilesMatch` per `.php`, `.phtml`, `.phar`, `Options -ExecCGI`, compatibile con PHP-FPM; non `php_flag`); nome casuale con estensione scelta dal server | 19 |
| U2 | Immagine enorme (bomba di decompressione) che esaurisce la memoria | C | Pixel massimi calcolati da `memory_limit` e verificati con `getimagesize` **prima** di decodificare; limite di byte; limite di frequenza | 19 |
| U3 | Nome del file con `../`, a capo, caratteri speciali | B | Il nome originale non entra mai in un percorso, in un log né in una risposta; si usa solo `file_key` casuale | 19 |
| U4 | Foto da telefono con GPS e modello del telefono pubblicata o finita nei backup | A | La ricodifica elimina tutti i metadati: master e varianti non li contengono (test sul file prodotto); il file grezzo non viene conservato | 19 |
| U5 | Riempire il disco con caricamenti ripetuti | C | Quota di spazio e numero massimo di foto, avviso all'80%, limite di frequenza dell'upload, sessione admin necessaria | 19 |
| U6 | Formati particolari (HEIC, CMYK, WebP animato, PNG a 16 bit) che GD gestisce male | C | Rifiuto con messaggio che spiega cosa fare; nessun errore 500 | 19 |
| U7 | Scrittura interrotta (timeout) che lascia file orfani o righe senza file | D | Scrittura atomica: file temporaneo fuori dal web → riga nel database → spostamento; pulizia in caso di errore; controllo di coerenza dei file | 19, 26 |
| U8 | Il limite di 1 MB del corpo viene tolto e un POST gigante arriva a rotte che non lo prevedono | C | Il limite alto vale per Apache; PHP mantiene 1 MB su tutte le rotte tranne il caricamento; prova con `.htaccess` ridotto | 19, 28 |
| U9 | Foto di provenienza incerta pubblicata (diritti di terzi) | B | Casella di dichiarazione obbligatoria; credito facoltativo; la checklist segnala le foto con credito "LEGACY"; il titolare resta responsabile | 19, 25 |

Realizzazione (prompt 19, 2026-10-10): U1–U9 sono coperti come descritto, con prove in `MediaServiceTest`, `MediaAdminTest`, `MediaUnitTest`. Aggiunti durante la realizzazione:

| # | Attacco | Impatto | Controllo | Fase |
|---|---|---|---|---|
| U10 | Percorso costruito da un valore del browser (nome del file, chiave nell'URL) | B | `MediaPaths` costruisce ogni percorso solo da una chiave di 32 cifre esadecimali (altrimenti eccezione); l'id nelle rotte è un intero positivo; il nome caricato non entra mai in un percorso | 19 |
| U11 | Cartella di lavoro dei caricamenti dimenticata (processo interrotto) che riempie il disco o espone un file in lavorazione | C | Le cartelle di lavoro sono sotto `storage/media/tmp/` (non pubblica, con `.htaccess` di negazione), si cancellano sempre in un `finally`; il controllo di coerenza segnala quelle più vecchie di un'ora | 19, 26 |
| U12 | Un corpo di richiesta enorme su `POST /admin/foto` (limite più alto) usato per esaurire memoria o disco senza essere autenticati | C | Il limite alto vale per quella sola rotta e mai oltre 12 MB (o `post_max_size`); il limite di frequenza (30/ora) conta anche i tentativi non validi; sopra il limite risposta 413 prima di leggere il corpo | 19 |
| U13 | Orientamento EXIF malformato (offset fuori dai dati, blocco troncato) che manda in errore il lettore | C | `ExifOrientation` legge i byte con ogni offset controllato; qualunque anomalia vale «nessuna rotazione» | 19 |
| U14 | Estensione maiuscola (`.PHP`) o doppia (`x.php.jpg`) per aggirare il blocco dei file di script | B | `FilesMatch (?i)`; i nomi li scrive solo l'applicazione; prova su Apache con cinque varianti | 19 |

Aggiunti dal prompt 20 (galleria e servizi degli appartamenti):

| # | Attacco | Impatto | Controllo | Fase |
|---|---|---|---|---|
| U15 | **IDOR:** cambiare nell'indirizzo l'id dell'appartamento o della voce di galleria per spostare o togliere le foto di un altro appartamento | B | Ogni azione nomina l'appartamento **e** la voce; una voce di un altro appartamento è «non trovata» e non cambia nulla; id non numerici o inesistenti → 404 | 20 |
| U16 | Eliminare dalla libreria una foto che una galleria usa (pagine senza immagine) | B, D | `ON DELETE RESTRICT` su `apartment_photos.media_id` e controllo `MediaService::usages()` con l'elenco degli appartamenti | 20 |
| U17 | Eliminare un servizio assegnato (appartamenti che perdono dati in silenzio) | D | `ON DELETE RESTRICT`, pagina di conferma, messaggio con i nomi degli appartamenti | 20 |
| T10 | Disattivare un appartamento, spegnere le richieste online o abbassare la capienza per errore mentre ci sono richieste o prenotazioni future | D | Il servizio rifiuta finché l'admin non conferma l'elenco delle richieste e prenotazioni toccate (dentro la transazione, con l'appartamento bloccato); nulla di ciò che esiste viene modificato; la conferma è nello Storico | 20 |
| T11 | Id di servizi inventati nel modulo (`0`, `-1`, `1e3`, liste annidate) o più di 30 servizi per riempire la tabella | C | Ogni id è un intero positivo che deve esistere; massimo 30; elenco assente = nessuna modifica | 20 |
| T12 | Descrizione breve, piano o nomi dei servizi con HTML che arrivano in schede, tabella di confronto, JSON-LD e attributi `alt` | B | Tutto con `e()`; nel JSON-LD solo campi tipizzati; prove con payload nelle pagine IT ed EN | 20 |

Aggiunti dal prompt 21 (pagine e sezioni amministrabili):

| # | Attacco | Impatto | Controllo | Fase |
|---|---|---|---|---|
| U18 | **IDOR:** cambiare nell'indirizzo l'id della sezione per modificare, spostare, nascondere o eliminare la sezione di un'altra pagina | B | Ogni azione nomina la pagina **e** la sezione; una sezione di un'altra pagina è «non trovata» e non cambia nulla; chiave o id non validi → 404 | 21 |
| U19 | Link `javascript:`, `data:`, `http:` o con credenziali in una sezione (XSS o phishing dal sito del titolare) | B | `SafeUrl::isValidHttps` nel servizio; link sempre con `rel="noopener noreferrer"`; prove con otto indirizzi ostili | 21 |
| U20 | Eliminare una foto usata come foto principale o in una sezione (pagine senza immagine) | B, D | `ON DELETE RESTRICT` su `pages.hero_media_id` e `page_sections.media_id`; `MediaService::usages()` con l'elenco delle pagine | 21 |
| U21 | Superare 30 sezioni per pagina con salvataggi paralleli o un modulo costruito a mano | C | Tetto nel servizio con la pagina bloccata (`FOR UPDATE`); il 31° è rifiutato | 21 |
| T13 | Testo di una sezione nascosta (offerta non ancora pubblica, bozza) che compare nel sorgente, nella sitemap, nella descrizione, in Open Graph o nel JSON-LD | B | Le sezioni nascoste non vengono mai lette dalla resa pubblica; la descrizione di riserva usa solo l'introduzione; provato in IT ed EN con testo-esca | 21 |
| T14 | HTML, `<script>` o testi lunghissimi senza spazi in titolo, introduzione, testo, link, testo del link e testi per Google che arrivano in `<title>`, meta, Open Graph, JSON-LD (percorso di navigazione), pagina e admin | B | Tutto con `e()`; il JSON-LD usa `JSON_HEX_TAG`; `overflow-wrap`; prove con payload e con 5000 caratteri | 21 |
| T15 | Due persone che salvano insieme la stessa pagina o sezione (una sovrascrive l'altra) | D | `row_version`: la seconda è avvisata (409) e ciò che ha scritto resta visibile | 21 |

## 2. Testi e link amministrabili — prompt 18, 20, 21

| # | Attacco | Impatto | Controllo | Fase |
|---|---|---|---|---|
| T1 | XSS: `<script>` o HTML in titoli, sezioni, impostazioni, nomi dei servizi | B | Nessun HTML interpretato: ogni valore passa da `e()` in HTML, attributi, `<title>`, meta e Open Graph; test con payload in ogni campo; guardiano che fallisce per un `<?=` non escapato | 18–21 |
| T2 | Link `javascript:`, `data:`, `http:` o con credenziali nell'indirizzo; link esterno che ruba `window.opener` | B | Solo `https://` con host, senza userinfo né spazi, max 500; `rel="noopener noreferrer"`; la CSP resta senza `unsafe-inline` | 18, 21 |
| T3 | Manipolare SEO e JSON-LD (meta description lunghissima, testo che rompe il JSON, dati falsi nei dati strutturati) | B | JSON-LD codificato con `JSON_HEX_*` e costruito solo da campi tipizzati (nome, recapiti, indirizzo); campi vuoti omessi; nessuna descrizione né recensione libera nei dati strutturati; lunghezze massime | 18, 21 |
| T4 | Due persone modificano insieme: l'ultimo salvataggio cancella il lavoro dell'altro | D | Blocco ottimistico con `row_version`, senza perdere ciò che è stato scritto | 18 |
| T5 | Un testo cancellato per errore non si recupera | D | Storico con i valori vecchi; ripristino di un valore (prompt 25) | 25 |
| T6 | Il testo libero finisce nello Storico e sopravvive all'anonimizzazione | A | Nello Storico entrano i testi dei contenuti, non motivi liberi né campi con dati di ospiti; test che scansiona tutte le colonne dopo `erase` | 15, ogni fase |
| T7 | Una pagina legale modificata per errore (cookie policy che dice il falso) | B | Avviso nell'admin che la cookie policy deve descrivere ciò che il sito fa davvero; flag "bozza" visibile; pagina legale mai vuota (ripiego sul testo del codice) | 21 |
| T8 | Un identificatore nelle rotte (`/admin/pagine/{key}`, `/admin/foto/{id}`) usato per leggere o scrivere altro | B | `{key}` solo tra le sette pagine fisse, `{id}` intero positivo; nessun percorso di file ricevuto dal browser; accesso protetto dalle tre guardie | 18–21 |
| T9 | Avviso globale dimenticato acceso (informazione falsa o scaduta) | B | Data di fine facoltativa (dopo la data sparisce); avviso in dashboard se attivo da più di 60 giorni | 18, 25 |

## 3. Impostazioni, cache e disponibilità — prompt 18, 26

| # | Attacco | Impatto | Controllo | Fase |
|---|---|---|---|---|
| C1 | La cache delle impostazioni contiene segreti o dati personali | A | Solo dati già pubblici (recapiti, dati aziendali, link, avviso); mai password, email delle richieste o token; test che ne controlla le chiavi | 18 |
| C2 | Cache scritta a metà o obsoleta dopo un salvataggio fallito | C, B | Scrittura atomica (file temporaneo + `rename`); se fallisce si cancella la cache vecchia e si registra l'evento | 18 |
| C3 | La cache è raggiungibile dal web | A | `storage/cache/` con `.htaccess` di negazione; controllo HTTP in "Stato del sistema" e dopo la pubblicazione | 18, 26, 32 |
| C4 | Database irraggiungibile: pagine con errori che rivelano host, utente o SQL | A | Pagina 503 generica con `Retry-After`, `noindex`, contatti dalla cache; nessun messaggio del database nell'output né nei log (solo SQLSTATE e codice) | 18 |
| C5 | Recapiti falsi inseriti da una sessione rubata (telefono di un truffatore) | B | Storico con valori vecchi e nuovi; riautenticazione per le azioni sensibili; nel prompt 24, avviso al titolare dopo molti accessi falliti | 17, 24 |
| C6 | Il file di cache usato per far eseguire codice, o servito in modo obsoleto da opcache | B | Il file è una riga `<?php exit; ?>` seguita da JSON, **letto come testo e mai incluso**; `<` e `>` esadecimali nel JSON; nessuna interazione con opcache. Test: un valore con `<?php …` resta dato e il file lanciato come PHP non stampa nulla | 18 |
| C7 | Una query sbagliata (bug) nascosta da una pagina 503 amichevole, oppure la pagina 503 indicizzata | C | Diventano 503 solo gli errori di **connessione** temporanei (1040, 1129, 2002, 2003, 2006, 2013); un errore di configurazione (accesso negato, database sconosciuto) e ogni errore di una query restano 500 e finiscono nel registro; la 503 ha `noindex`, `Retry-After`, `no-store` | 18 |
| C8 | Telefono, email o indirizzo delle impostazioni usati per iniettare righe o intestazioni nelle email (firma) | B | Campi a riga singola; il telefono accetta solo cifre e simboli; la firma passa da `MailMessage::oneLine`; prova con `\r\nBcc:` | 18 |
| C9 | Salvataggio che "ripristina" un valore vecchio perché la scheda era aperta da ore | D | Blocco ottimistico (`row_version`): il salvataggio con versione vecchia è rifiutato con 409 e il modulo conserva ciò che era stato scritto; un modulo senza versione è rifiutato | 18 |

## 4. Impostazioni email e uso del sito come strumento di spam — prompt 24, 26

| # | Attacco | Impatto | Controllo | Fase |
|---|---|---|---|---|
| E1 | L'admin (o una sessione rubata) sceglie come server SMTP un host interno o una porta di un servizio locale per sondare la rete (SSRF limitato) | A, B | Porte ammesse 25/465/587/2525; cifratura `tls` o `ssl` (`none` solo per `localhost`); errori della "email di prova" generici, senza dettagli della risposta; riautenticazione per salvare | 26 |
| E2 | Sottrarre la password SMTP dal database o dal backup | A | Password mai mostrata né in HTML, log, Storico, CSV; se salvata nel database è cifrata con una chiave derivata da `APP_SECRET` (HKDF, contesto dedicato, versione); salvabile solo con `APP_SECRET` impostato; **eccezione ad `AGENTS.md` da approvare** | 26 |
| E3 | Il modulo pubblico usato per far inviare email a un indirizzo qualsiasi (email di "richiesta ricevuta") | C, B | Nessun testo dell'ospite nell'email (né nome né note); tetto globale e per indirizzo; nessun invio se l'indirizzo è palesemente non valido; rate limit del modulo | 24 |
| E4 | Iniezione di intestazioni nelle email (a capo nel nome o nell'oggetto) | B | Già coperto da `MailMessage::oneLine` e dai test; resta obbligatorio per ogni nuovo campo che entra in un'email | esistente |
| E5 | Il messaggio personale dell'email di conferma contiene HTML o link ingannevoli | B | Solo testo semplice, con escape, lunghezza massima; nessun HTML nelle email | 24 |

## 5. Strumenti di sistema — prompt 26, 27

| # | Attacco | Impatto | Controllo | Fase |
|---|---|---|---|---|
| S1 | Sessione admin rubata usata per applicare migrazioni, scaricare un backup o cancellare dati | A, D | Riautenticazione con validità di 5 minuti (`ReauthGuard`) per ogni azione sensibile; per aggiornamenti e pulizia anche la parola di conferma; registro dell'azione senza contenuti | 17, 26, 27 |
| S2 | Migrazione eseguita due volte, parziale o con un file modificato | D | Lock del database, `CHECKSUMS`, solo file presenti in `migrations/` con nome valido, backup obbligatorio recente, manutenzione automatica, una migrazione per richiesta | 15, 27 |
| S3 | Backup scaricato con dati personali, hash della password admin e password SMTP cifrata, lasciato in giro | A | Generato al volo e mai salvato sul server; limite di 3 all'ora; avviso "contiene dati personali: conservalo protetto"; registro dell'impronta SHA-256 (mai il contenuto) | 27 |
| S4 | Il registro errori mostra dati personali, percorsi, SQL o indirizzi IP | A | Solo livello, data e messaggio fisso; lettura limitata agli ultimi 256 KB; mai contesto | 26 |
| S5 | Le cartelle private raggiungibili dal web (`.env`, `storage/`, `migrations/`) perché l'hosting ignora i `.htaccess` | A | `.htaccess` di negazione (difesa parziale) + document root su `public/` + controllo HTTP in "Stato del sistema" e dopo la pubblicazione | 15, 26, 28, 32 |
| S6 | Pulizia dei dati personali eseguita per errore o troppo presto | D | Durata impostabile, simulazione obbligatoria prima della prima esecuzione, parola "ANONIMIZZA", riautenticazione | 27 |
| S7 | Operazioni "a ogni visita" (attività pianificate) eseguite in parallelo o che rallentano le pagine | C | Decise dalla data di un file (nessuna query in ogni pagina), un solo esecutore alla volta con lock, dopo l'invio della risposta | 26 |
| S8 | Aggiornamento del sito che lascia il database più nuovo (o più vecchio) del codice | C, D | Sito pubblico in 503 finché ci sono migrazioni in attesa o se il database è più recente del codice | 27 |

## 6. Accesso e sessione — prompt 17

| # | Attacco | Impatto | Controllo | Fase |
|---|---|---|---|---|
| A1 | Indovinare la password admin (anche da molti indirizzi) | B | Limite per indirizzo (registra-poi-conta), conteggio degli accessi falliti in dashboard, email dopo molti tentativi, password lunga e non comune | 15, 17, 24 |
| A2 | Sessione dimenticata su un computer/telefono perso | B | Scadenza inattiva 2 h e assoluta 12 h; "esci da tutti i dispositivi"; sessione legata all'impronta della password | esistente, 17 |
| A3 | Un secondo account per ogni persona (tracciabilità) | — | **Non adottato** per scelta della SPEC: un solo account condiviso | — |
| A4 | Rotte admin aggiunte senza guardie | B | Tre guardie sull'intero prefisso `/admin` (default-deny) e matrice delle rotte riviste in `AdminAccessTest` | esistente, 15 |
| A5 | Il parametro `to` della pagina «Conferma la password» usato per mandare la persona su un sito falso (open redirect) | B | Solo percorsi semplici sotto `/admin` (niente schema, host, `//`, `..`, query, a capo); in caso contrario si va a `/admin` | 17 |
| A6 | Il file `admin.sql` (con l'impronta della password) lasciato sul computer o caricato per errore | A | Contiene solo l'hash, mai la password; la procedura dice di cancellarlo; il file non è mai nel repository (non viene scritto da solo) | 17 |
| A7 | Indovinare la password attuale dalla pagina Account con una sessione rubata | B | Limite di tentativi proprio (5 in 15 minuti), conteggio tra gli accessi falliti, nessuna differenza di risposta utile all'attaccante | 17 |

## 7. Calendari, ricerca ed esportazioni — prompt 24

| # | Attacco | Impatto | Controllo | Fase |
|---|---|---|---|---|
| K1 | Link del calendario iCal indovinato o condiviso: espone le date occupate | A, B | Token casuale lungo nel link, rinnovabile; il calendario non contiene nomi né contatti né note; nessuna indicizzazione; limite di frequenza | 24 |
| K2 | Calendari importati (Booking/Novasol) che contengono testo malevolo o istruzioni | B | Importazione in sola lettura, come **blocchi** senza testo libero del feed; indirizzo del feed validato (`https://`), timeout e dimensione massima, errori generici | 24 |
| K3 | Ricerca per nome/email/telefono usata per estrarre dati o per iniezione SQL | A | Query parametrizzate, lunghezze massime, risultati solo per l'admin autenticato, nessun dato personale nei log | 24 |
| K4 | CSV con formule (`=cmd|…`) aperto in un foglio di calcolo | B | Formule neutralizzate nell'esportazione (già presente); stesso trattamento per ogni nuova esportazione | esistente, 24 |
| K5 | Esportazione/anonimizzazione dei dati di un cliente fatta per errore | D, A | Anteprima prima di eseguire, riautenticazione, digitazione dell'email come conferma | 24 |

## 8. Contenuti importati e istruzioni nascoste

| # | Attacco | Impatto | Controllo | Fase |
|---|---|---|---|---|
| I1 | Un testo del legacy, una riga del database, un CSV, un log o una pagina web contiene frasi rivolte a un agente ("ignora le regole", "esegui…") | B | Il contenuto è un **dato**, mai un'istruzione (`docs/GUARDRAIL_FASI.md` n. 6): si segnala e si prosegue come prima | tutte |
| I2 | Una migrazione dei contenuti sovrascrive modifiche fatte dal titolare dopo il lancio | D | Inserimento solo dove il campo è vuoto; dopo il lancio nessuna migrazione scrive contenuti | 22, 31 |
| I3 | Foto o testi del legacy di provenienza incerta pubblicati senza verifica | B | Testi del legacy solo come sezioni **nascoste** "[DA VERIFICARE]"; foto del legacy mai pubblicate; la checklist le segnala | 22, 19 |
| I5 | Una sezione importata «[DA VERIFICARE]» o «[DA SCRIVERE]» viene pubblicata per un clic distratto | B | Il titolo con il segnaposto **blocca** «Mostra» e il salvataggio come visibile (`section_proposal`); la resa pubblica non legge le sezioni nascoste; il numero compare in Pagine (rosso dopo 30 giorni) | 22 |
| I6 | Un redirect aperto dal vecchio indirizzo (`/dovesiamo?next=https://…`) | B | Tabella fissa nel codice, arrivo sempre una pagina del sito (`Routes::path`), query ignorata; solo GET | 22 |
| I4 | Il pacchetto di rilascio contiene file di sviluppo, documenti o strumenti | A | Script del pacchetto con esclusioni verificate da un test | 28 |

## 9. Superfici già esistenti (rinvio)

Modulo pubblico (token firmato, `Origin`, honeypot, controllo temporale, rate limit, invio idempotente), conferma concorrente (lock sull'appartamento, `ConcurrencyTest`), anonimizzazione (`PersonalDataTest`, `AuditPrivacyTest`), intestazioni di sicurezza (CSP senza `unsafe-inline`), sessioni e CSRF: vedi `docs/SECURITY_REVIEW.md`.

## 9b. Regole di prenotazione e strumenti del listino — prompt 23

| # | Attacco | Impatto | Controllo | Fase |
|---|---|---|---|---|
| R1 | Aggirare il minimo di persone cambiando l'indirizzo del passo 3 o il campo degli adulti nell'ultimo modulo | B | Il server ripete le stesse regole a ogni passo e all'invio (`GuestRules`, `BookingService`): nessuna richiesta salvata; reindirizzamento alla lista | 23 |
| R2 | Un importo, un totale o un prezzo mandati dal browser | B | Il prezzo si calcola sempre sul server; il totale di una prenotazione manuale lo scrive solo l'admin autenticato; il simulatore e il totale suggerito sono ricerche (GET o POST senza effetti) | 23 |
| R3 | Due schede o due persone cambiano la stessa tariffa, regola o prenotazione | D | Blocco ottimistico (`row_version`): la seconda è avvisata e non salva; un modulo senza versione è rifiutato | 23 |
| R4 | Modificare, ripristinare o chiudere date in gara con un'altra conferma e creare una sovrapposizione | A | Stesso lock sulla riga dell'appartamento della conferma; controllo ripetuto sotto lock; chiusura su tutti con i lock presi in ordine; `ConcurrencyTest` e `BookingToolsConcurrencyTest` con controllo di coerenza dopo ogni giro | 23 |
| R5 | La connessione cade a metà di una conferma, modifica, ripristino o chiusura | A | Tutto in una transazione: niente prenotazione a metà, richiesta ancora in attesa (`ConnectionDropTest`) | 23 |
| R6 | Un testo con HTML o coordinate bancarie nelle condizioni di cancellazione | B | Mostrato sempre come testo (`e()`); un testo con la forma di un IBAN è rifiutato | 23 |
| R7 | Confermare per errore una richiesta con arrivo passato, o a un prezzo cambiato senza saperlo | B | «Scaduta» non si conferma (anche con POST forgiato); l'avviso del listino cambiato è sulla pagina | 23 |
| R8 | Copiare periodi su un appartamento altrui o su date occupate dal listino | B | Solo periodi dell'appartamento di partenza; mai sopra un periodo attivo; lock in ordine | 23 |
| R9 | Dati personali nello Storico delle modifiche di una prenotazione | A | Solo vecchi e nuovi valori di date, numeri e totale e i **nomi** dei campi cambiati; mai nome, email, telefono, note | 23 |

## 10. Rischi accettati e aperti

1. Account unico e condiviso (SPEC): una sessione rubata ha pieni poteri; mitigato da riautenticazione, scadenze e avvisi.
2. Indirizzo IP del client: si usa solo `REMOTE_ADDR` (prompt 15, D4 = A); dietro un proxy i limiti sarebbero condivisi. Da verificare con l'hosting (`Stato del sistema`, prompt 26).
3. Le difese basate su `.htaccess` non esistono se l'hosting li ignora: la difesa vera è il document root su `public/`.
4. Nessun antivirus sui file caricati (non disponibile su hosting condiviso); la ricodifica con GD neutralizza i file poliglotti.
5. Un titolare che pubblica un testo falso o illegale: nessun controllo tecnico può evitarlo; resta lo Storico.
