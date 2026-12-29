# Fase WP 8 «Sito finale del mockup» — test (2026-12-29)

Ramo `fase-wp-08-grafica`, modifiche nel working tree, non committate. Ambiente: Docker; sito di prova PHP 8.2.37 (127.0.0.1:8082), sito di sviluppo su 8081.

## Suite finali

| # | Che cosa | Esito |
|---|---|---|
| 1 | Suite HTTP, ordine normale | 616 test, 17349 asserzioni, **3 fallimenti**, tutti nei test (due pagine confrontate byte per byte con il token a tempo del modulo «Scriveteci»; un controllo sugli script che non ammetteva `site.js`). Corretti; `ContentParityTest` + `PublicAdditionsTest`: 7 test, 163 asserzioni, superati. La suite in ordine normale non è stata rilanciata per intero: i test corretti rientrano nella riga 2 |
| 2 | Suite HTTP, ordine casuale | seme 1798539455: **PASS, 616 test, 17382 asserzioni** (39 min 18 s) |
| 3 | Suite del plugin da root, ordine casuale | seme 1798541834: **PASS, 1509 test, 18595 asserzioni** (4 min 54 s) |
| 4 | `php -l` su 475 file PHP (plugin e tema) | 0 errori |
| 5 | `node --check` su `editor-blocks.js` e `site.js` | 0 errori |
| 6 | `debug.log` | 8082 vuoto; 8081 nessun file (nessun messaggio scritto) |
| 7 | `wp lavolta doctor` su 8081 | un solo avviso, atteso: foto e video «da verificare» sul sito pubblico |

## Prove su 8081

- `wp lavolta migrate`: applicate 0004, 0005, 0006.
- `wp lavolta content mockup`: scritte le pagine Appartamenti e Contatti (IT), tutte le pagine EN e le descrizioni brevi degli appartamenti. **Home, Agriturismo e Dintorni in italiano non sono state sovrascritte**: contengono già contenuti (conversione dal vecchio sito) e il comando le lascia come sono.
- `wp lavolta dev load-mockup`: 42 foto su 42 e 2 video, tutti «da verificare». Alla prima esecuzione 5 foto erano state rifiutate per memoria del processo WP-CLI; il comando di sviluppo ora alza il limite di memoria.
- Impostazioni: inseriti i recapiti e i dati legali del mockup; capienza 4 per Mimosa e Viola. Nessun prezzo caricato.
- 286 file pubblicati controllati: nessun blocco EXIF e nessuna posizione nei video.
- Senza JavaScript (richieste HTTP): home, richiesta con date, contatti, dintorni, agriturismo e scheda appartamento rispondono 200; nessuno stile in linea.
- Browser: home EN e pagina di richiesta con calendario, desktop e 375 px; nessun errore in console, nessuno scorrimento orizzontale.

## NOT RUN

- Editor a blocchi in un browser vero (richiede l'accesso al pannello). Coperto solo da test HTTP sul salvataggio e sugli schemi bloccati e da una prova di `editor-blocks.js` con WordPress simulato.
- Tastiera, lettore di schermo, telefono vero, zoom al 200%.
- Consegna reale delle email; hosting reale.
- Revisione del testo inglese e approvazione dei testi nuovi.

## Verifica finale (2026-12-29, dopo il rapporto del costruttore)

- Suite HTTP in ordine normale rilanciata per intero: **OK, 616 test, 17381 asserzioni**.
- Prove nel browser su 8081: modifica di un testo nell'editor a blocchi (home inglese), visibile sul sito e poi rimessa com'era; invio di un messaggio «Scriveteci» con dati finti (`prova-f8@example.test`), arrivato in «Gestione › Messaggi» (MS-282ARELS); mail al gestore in coda con `not_configured`, atteso in sviluppo; home a 375 px.
- Corretti due difetti trovati nelle prove:
  - il modulo diceva «ospita al massimo 4 persone» anche se solo Mimosa e Viola hanno la capienza: ora la frase compare solo quando tutti gli appartamenti hanno una capienza (test `testTheFormStatesTheLargestCapacityOnlyWhenEveryApartmentHasOne`);
  - un titolo della home con una parola lunga usciva dallo schermo a 375 px: ora va a capo dentro lo schermo (`.stage-text`).
- Test mirati dopo le correzioni: OK, 29 test.

## Sostituzione dei testi italiani (2026-12-29)

- Su richiesta dell'utente, su 8081: `wp lavolta dev load-mockup --from=/mockup --replace=home|it,farm|it,around|it,home|en` (prima in prova con `--dry-run`). Scritte le quattro pagine; i testi di prima restano come revisioni (pagine 6, 8, 12).
- Home italiana a 375 px e a 1024 px uguale al mockup («AGRITURISMO» sopra, «La Volta» grande), niente scorrimento orizzontale; /agriturismo e /dintorni rispondono 200 con le sezioni del mockup.
- Nuovo test `testOnlyAPageNamedWithReplaceIsWrittenOverAndItsTextStaysAsARevision`; test mirati (ContentSeeder, PageContent, PageGuard): OK, 35 test.
