# Prove manuali del sito WordPress (a cura del titolare)

Stato di **tutte** le voci: **NOT RUN**. Servono un browser reale, dispositivi, tastiera e, per alcune, un lettore di schermo o servizi esterni. I test automatici non le sostituiscono (SPEC §26 e §36).

Come usarla: in locale (http://127.0.0.1:8081) o sull'hosting; per ogni riga `OK`, `KO` o `N/A` e, se `KO`, che cosa si è visto. Solo dati inventati («Prova Test», `prova@example.com`). Il listino di prova va inserito solo in locale.

## 1. Preparazione

| # | Passo | Esito | Note |
|---|---|---|---|
| 1.1 | *Sito > Appartamenti*: capienza, descrizione e servizi di almeno un appartamento | | |
| 1.2 | *Listino*: una tariffa di prova per le date usate | | |
| 1.3 | *Sito > Foto*: una foto, poi aggiunta alla galleria dell'appartamento | | |

## 2. Solo tastiera

| # | Controllo | Esito | Note |
|---|---|---|---|
| 2.1 | Primo Tab: «Salta al contenuto» | | |
| 2.2 | Home, pagina di un appartamento, passi 1–4, errori e ricevuta si usano senza mouse | | |
| 2.3 | Il focus è sempre visibile e non resta intrappolato | | |
| 2.4 | Pagina 404 | | |
| 2.5 | Pannello: richieste, conferma, cancellazione, calendario, *Sito > Foto*, editor di una pagina | | |

## 3. Telefono, zoom, lettore di schermo

| # | Controllo | Esito | Note |
|---|---|---|---|
| 3.1 | 320 px, verticale e orizzontale: nessuno scorrimento orizzontale | | |
| 3.2 | Flusso completo dal telefono; al passo 2 la copertina non copre testo e prezzo | | |
| 3.3 | Telefono e WhatsApp (se compilati) aprono l'app giusta | | |
| 3.4 | Zoom 200 % e 400 % | | |
| 3.5 | NVDA, TalkBack o VoiceOver: titolo, lingua, etichette, errori, tabella del prezzo | | |

## 4. Italiano e inglese

| # | Controllo | Esito | Note |
|---|---|---|---|
| 4.1 | Il cambio lingua porta alla pagina equivalente, anche nei passi | | |
| 4.2 | Nessun testo nella lingua sbagliata; revisione dell'inglese | | |

## 5. Misure

| # | Controllo | Esito | Note |
|---|---|---|---|
| 5.1 | Lighthouse (mobile) su home, appartamento, passo 2: LCP, CLS, peso, accessibilità | | |
| 5.2 | Tempo di risposta con `curl` sull'hosting | | |

## 6. Hosting reale (quando scelto)

| # | Controllo | Esito | Note |
|---|---|---|---|
| 6.1 | Installazione secondo `WORDPRESS_INSTALLAZIONE.md` e prova di fumo | | |
| 6.2 | *Salute del sito*: nessuna voce critica | | |
| 6.3 | Una richiesta di prova arriva al gestore; conferma e rifiuto arrivano al cliente (anche nello spam) | | |
| 6.4 | HTTPS; solo dopo, eventualmente, HSTS | | |
| 6.5 | Cache dell'hosting: due `_form` diversi al passo 3 | | |
| 6.6 | Il cron passa (Salute del sito) | | |
| 6.7 | Un ripristino di prova dal backup scelto | | |

## 7. Contenuti (decisioni del titolare)

| # | Controllo | Esito | Note |
|---|---|---|---|
| 7.1 | Ogni foto ha provenienza dichiarata | | |
| 7.2 | Recapiti e WhatsApp ufficiali | | |
| 7.3 | Testi delle pagine e delle schede | | |
| 7.4 | Privacy e cookie verificati dal titolare o dal consulente | | |
| 7.5 | Listino reale controllato con il simulatore | | |

Data: ____________ · Browser e dispositivi: ______________________ · Eseguita da: ____________
