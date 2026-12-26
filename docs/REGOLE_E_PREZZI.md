# Regole degli appartamenti e prezzi — come funzionano oggi

Spiegazione del 2026-10-07, aggiornata il 2026-10-11 con le regole del prompt 23 (minimo di persone, preavviso, soggiorno minimo più alto, avvisi e strumenti).

**Minimo di persone (prompt 23):** per ogni appartamento una casella «regola attiva» e un numero. Conta adulti + bambini (come la capienza; i neonati contano) e resta «almeno 1 adulto». Spenta, vale solo «almeno 1 adulto» e il numero resta salvato. Parte **accesa con 2** su tutti gli appartamenti (richiesta dell'utente, 2026-10-07). Chi chiede per meno persone vede il motivo e non può inviare; le prenotazioni manuali dell'admin ricevono solo un avviso.

File principali: `app/Domain/PriceCalculator.php`, `app/Domain/ChargeRule.php`, `app/Domain/RatePeriod.php`, `app/Service/PricingConfigService.php`, `app/Service/BookingService.php`, `app/Service/ApartmentAdminService.php`, `migrations/0001` e `0003`.

## 1. Regole degli appartamenti

"Regole" nel progetto significa due cose diverse.

### 1.1 Testo "Regole della casa"

- Campo di testo libero in italiano e in inglese (`apartment_translations.rules`).
- Si compila da Admin > Appartamenti.
- Compare nella pagina pubblica dell'appartamento solo se compilato.
- Il sistema non lo interpreta: è solo informazione per l'ospite.

### 1.2 Regole applicate dal sistema

Campi dell'appartamento, modificabili da Admin > Appartamenti:

- **Attivo / non attivo**: se non attivo, l'appartamento sparisce dal sito e la sua pagina dà 404.
- **Accetta richieste online**: se spento, la pagina resta visibile ma invita a contattare direttamente (es. appartamento gestito da Novasol).
- **Capienza massima** (`max_guests`): conta adulti + bambini insieme.
- **Minimo di persone** (`min_guests_enabled`, `min_guests`): vedi sopra; non può superare la capienza.
- **Massimo bambini** (`max_children`).
- **Massimo animali** (`max_pets`): `0` = animali non ammessi; vuoto = nessun limite.
- **Orari di arrivo e partenza**: solo informativi (pagina ed email), non bloccano nulla.

Limiti tecnici uguali per tutti, nel codice:

- massimo 60 notti per una richiesta online (`StayDates::MAX_NIGHTS_STAY`);
- arrivo entro 2 anni (`MAX_ADVANCE_YEARS`);
- massimo 20 persone e 10 animali (`GuestCounts`).

Dove vengono controllate:

- sul server, in un unico punto: `BookingService::prepareRequest`;
- richiamato a ogni passo del modulo pubblico e di nuovo all'invio finale, quindi il browser non può aggirarle;
- al passo 2 gli appartamenti non adatti sono mostrati con il motivo (es. "In questo appartamento gli animali non sono ammessi") e senza pulsante;
- per le prenotazioni manuali dell'admin la capienza è un limite, il minimo di persone solo un avviso (con la casella «salva comunque»);
- l'arrivo deve rispettare il **preavviso** (Impostazioni, predefinito 1 giorno: da domani) e non può essere passato né oltre 2 anni; il preavviso si conta in giorni di calendario da «oggi» in Italia; l'admin non ha preavviso.

## 2. Prezzi

Si gestiscono da Admin > Listino. Nessun prezzo è nel codice o nelle migrazioni: oggi il listino è vuoto e lo inserisce il titolare.

### 2.1 Tariffe stagionali (`seasonal_rates`)

Prezzo base per appartamento e per notte in un periodo. Ogni tariffa ha:

- etichetta IT/EN (es. "Alta stagione");
- data di inizio e fine (la fine è esclusa, come per i soggiorni);
- tariffa a notte;
- soggiorno minimo facoltativo;
- attiva / non attiva.

Due periodi attivi dello stesso appartamento non possono sovrapporsi: l'admin rifiuta il salvataggio (controllo sotto lock).

### 2.2 Regole aggiuntive (`pricing_rules`)

Supplementi che si sommano alla tariffa base. Vocabolario chiuso, non un motore di regole generico. Ogni regola indica:

- **a chi si applica**: adulti, bambini, animali, oppure soggiorno (supplemento fisso);
- **unità gratuite**: es. "2 adulti inclusi" = si paga dal terzo;
- **base di calcolo**: per notte oppure una volta per soggiorno;
- **importo**;
- **finestra di validità facoltativa**: una regola per notte conta solo le notti dentro la finestra; una regola per soggiorno si applica se la data di arrivo è nella finestra;
- **ambito**: un appartamento oppure tutti;
- ordine di visualizzazione ed etichette IT/EN.

### 2.3 Come si calcola un soggiorno (`PriceCalculator`)

Il calcolo non legge database né orologio: a parità di dati, stesso risultato.

1. **Tariffa base notte per notte**: ogni notte usa il periodo che la contiene. Un soggiorno a cavallo di due stagioni produce due righe.
2. **Soggiorno minimo**: vale il **più alto** tra i minimi dei periodi che il soggiorno attraversa (prompt 23, D6; prima contava solo il periodo dell'arrivo). Se non è rispettato la richiesta è bloccata ("Per queste date il soggiorno minimo è di N notti").
3. **Supplementi**: per ogni regola attiva, unità da pagare (oltre quelle gratuite) × importo × notti valide, oppure una volta sola se per soggiorno.
4. **Totale**: somma delle righe, in centesimi interi (nessun errore di arrotondamento).

### 2.4 Esempio (cifre inventate solo per illustrare)

Listino:

- Bassa stagione 80 € fino al 30 giugno;
- Alta stagione 110 € dal 1° luglio, minimo 3 notti;
- 2 adulti inclusi, 15 €/notte per ogni adulto in più;
- 1 bambino gratis, 10 €/notte per gli altri;
- 5 €/notte per animale;
- pulizia finale 30 € per soggiorno.

Soggiorno dal 29 giugno al 3 luglio (4 notti), 3 adulti, 2 bambini, 1 cane:

| Riga | Calcolo | Importo |
|---|---|---|
| Bassa stagione | 2 notti × 80 € | 160 € |
| Alta stagione | 2 notti × 110 € | 220 € |
| Adulto in più | 1 × 15 € × 4 notti | 60 € |
| Bambino oltre il gratuito | 1 × 10 € × 4 notti | 40 € |
| Animale | 1 × 5 € × 4 notti | 20 € |
| Pulizia finale | una volta | 30 € |
| **Totale** | | **530 €** |

Il minimo di 3 notti dell'alta stagione non scatta: la notte di arrivo (29 giugno) è in bassa stagione. Il totale vale solo se le 5 persone rientrano nella capienza e il cane è ammesso.

### 2.5 Se manca qualcosa

- Se anche una sola notte non ha tariffa, il sistema non inventa un prezzo: la richiesta si può inviare, ma il cliente vede "il gestore ti indicherà il prezzo nella risposta".
- L'admin elenca le date ancora scoperte (`PricingConfigService::coverageGaps`).

### 2.6 Quando il prezzo viene fissato

- Il prezzo mostrato al cliente è calcolato sempre dal server; importi inviati dal browser sono ignorati.
- All'invio la richiesta salva totale e dettaglio (`quoted_total_cents`, `price_breakdown`).
- Alla conferma il sistema ricontrolla la disponibilità ma **non ricalcola il prezzo**: la prenotazione prende il totale preventivato. Se il listino cambia nel frattempo, vale ciò che il cliente ha visto; la pagina della richiesta **avvisa** («preventivato X, oggi Y»).
- Nelle prenotazioni manuali il totale lo scrive l'admin (facoltativo); il pulsante «Calcola il totale dal listino» lo suggerisce.
- Il prezzo indicativo dell'appartamento ("Da X a notte") è solo per la vetrina, mai usato nei calcoli; l'admin è avvisato se è più basso della tariffa attiva più bassa.

### 2.7 Avvisi sul listino (prompt 23)

- **Regole che si sommano:** due regole attive con la stessa voce e lo stesso modo di pagamento, per lo stesso appartamento (o «tutti») e con date in comune si sommano: il cliente paga entrambe. Non è un errore: dopo il salvataggio c'è un avviso e il listino ne mostra l'elenco.
- **Importi anomali:** 0 € o sopra 1.000 € chiedono la casella «Ho controllato, salva comunque».
- **Due schede aperte:** chi salva per secondo una tariffa, una regola, un appartamento o una prenotazione è avvisato e non cancella il lavoro dell'altro.

### 2.8 Strumenti (prompt 23)

- **Simulatore** (Admin > Simulatore): date e persone → per ogni appartamento se si potrebbe chiedere dal sito e il prezzo voce per voce.
- **Date alternative** al passo 2 del sito: stesse notti, arrivo spostato fino a 3 giorni, solo se funzionano.
- **Copia dei periodi** su altri appartamenti o all'anno successivo, mai sopra un periodo attivo.
- **Blocco su tutti gli appartamenti** in un'azione (tutto o niente).
- **Modifica di una prenotazione** (date, ospiti, totale, note) e **ripristino** di una cancellata per errore, se le date sono libere; nessuna email parte da sola.
- **Richieste scadute:** con arrivo passato non si confermano, si rifiutano.
- **Condizioni e tassa di soggiorno:** testi scritti in Impostazioni, mostrati nel riepilogo e nell'email di conferma (mai coordinate bancarie).

## 3. Cosa non è gestito (escluso di proposito, vedi `docs/MISSING_DATA.md`)

- sconti in percentuale (servono regole di arrotondamento);
- prezzi per età dei bambini (il modulo non chiede l'età);
- supplementi opzionali scelti dal cliente (lettino, letto aggiunto, pulizia infrasettimanale): rinviati dall'utente;
- sconti per soggiorni lunghi: rinviati dall'utente;
- giorni di arrivo vincolati (per esempio agosto solo sabato): rinviati; giorno di pulizia obbligatorio tra due soggiorni: no;
- calcolo della tassa di soggiorno (dipende dalle regole del Comune): c'è solo una frase di testo.
