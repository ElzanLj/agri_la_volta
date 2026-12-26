# Fase WP 2 — test portati, nuovi ed esclusi

## Blocco A (accesso, sicurezza, menu, cornice)

### Come si eseguono

Suite HTTP: `sh docker/wordpress-test/run.sh` (vedi `docs/COMMANDS.md`). Unit, Integration e Concurrency del plugin: il comando di `docs/WORDPRESS_FASE1_TEST.md`.

### Risultati

Eseguiti il 2026-12-26.

| Esecuzione | Test | Fallimenti |
|---|---|---|
| HTTP, ordine normale | 79 (790 asserzioni) | 0 |
| HTTP, `--order-by=random` (seed 1798287998) | 79 (790 asserzioni) | 0 |
| Unit, Integration, Concurrency, ordine normale | 1373 (16522 asserzioni) | 2 |
| Unit, Integration, Concurrency, `--order-by=random` (seed 1798288120) | 1373 (16530 asserzioni) | 2 |

I 2 fallimenti sono quelli già noti di `MediaServiceTest` (vedi `docs/WORDPRESS_FASE1_TEST.md`). 1373 = 1246 della baseline + 127 casi nuovi o portati.

### File del plugin

| File | Metodi | Origine |
|---|---|---|
| `tests/Http/AdminAccessTest.php` | 19 | `tests/Http/AdminAccessTest.php` della radice, più test nuovi |
| `tests/Http/AdminCsrfTest.php` | 8 | `tests/Http/AdminCsrfTest.php` |
| `tests/Http/AdminSessionTest.php` | 12 | `tests/Http/AdminSessionTest.php`, più heartbeat, 12 ore, «Ricordami» |
| `tests/Http/AccountTest.php` | 20 | `tests/Http/AccountTest.php`, più profilo, REST e «Termina le altre sessioni» di WordPress |
| `tests/Http/HardeningTest.php` | 5 | nuovo: XML-RPC, REST utenti, `?author=`, application password |
| `tests/Http/PasswordRecoveryTest.php` | 5 | nuovo: recupero della password |
| `tests/Integration/ReauthGuardTest.php` | 11 | `tests/Integration/ReauthGuardTest.php` |
| `tests/Unit/AdminStyleTest.php` | 8 | `tests/Unit/AdminStyleTest.php` |
| `tests/Integration/LoginThrottleTest.php`, `tests/Unit/{SessionPolicy,OriginCheck}Test.php` | 6 | nuovi |
| `tests/Unit/InvisibleCharsTest.php` | 3 | `tests/Unit/HardeningUnitTest.php` |

Ogni test HTTP fallisce se durante la sua esecuzione `debug.log` riceve un avviso o un errore PHP. Unica eccezione: l'avviso di WordPress perché non raggiunge wordpress.org, dato che il sito di test blocca ogni richiesta in uscita.

### Aspettative cambiate rispetto al vecchio sito

| Vecchio sito | Plugin | Perché |
|---|---|---|
| POST anonimo: 401 | 302 verso `wp-login.php` | lo fa WordPress |
| Pagine `/admin/...` | `/wp-admin/admin.php?page=lavolta-*`; `/admin` reindirizza a `/wp-admin/` | admin di WordPress |
| Login e recupero oltre il limite: 429 | 200 con il messaggio | `wp-login.php` ridisegna il modulo con 200 |
| Token CSRF | nonce legato a utente e sessione, letto solo dal POST, più controllo dell'origine | decisione di fase 2 |

### Test esclusi o assorbiti

`AdminAccessTest`:

- `testAnonymousPostWithAValidCsrfTokenOfAnonymousSessionIsStill401`: WordPress non crea sessioni agli anonimi, quindi quel token non esiste. Il POST anonimo è coperto.
- `testLoginWithoutCsrfTokenIsRefused` e la parte «modulo con token» di `testLoginPageIsReachableAndHasAFormWithAToken`: il modulo di accesso di WordPress non ha un token CSRF (solo il cookie di prova). **Protezione che il vecchio sito aveva e il nuovo no: da approvare.**
- `testOversizedRequestsAreRefusedBeforeAnythingElse`: il limite sulla dimensione delle richieste era del front controller; in WordPress dipende da server e PHP. **Da approvare**, e da verificare sull'hosting.

`AdminCsrfTest`:

- `testActionUrlsCannotBeTriggeredWithGet`, `testMethodOverrideTricksDoNotWork`: assorbiti in `testGetAndOtherMethodsNeverChangeTheDatabase`.
- `testLoginIsAlsoCsrfProtectedAndTheTokenRotatesAtLogin`: resta solo la rotazione (`testTheNonceRotatesWithANewLogin`), per il motivo sopra.
- `testTokenCannotBeReusedByAnotherClientSession`: variante «nonce of another session».

`AdminSessionTest`:

- `testASessionOfADifferentAdminRowDoesNotSurviveAnIdSwap`: il cookie di WordPress è firmato con HMAC sull'utente e su un frammento dell'hash della password; non c'è un file di sessione con un id da scambiare.
- `testSessionCookieIsSecureWhenTheSiteRunsOverHttps`: il sito di test è in HTTP. Il flag `Secure` lo mette WordPress: **da verificare sull'hosting**.
- `testUnknownSessionIdsAreNotAdopted`: assorbito in `testAnIdPlantedBeforeLoginIsNotAuthenticated`.

`AccountTest`:

- `testTheAccountPageIsForTheLoggedInAdminOnly`, `testPostsWithoutATokenOrFromAnotherSiteAreRefusedAndChangeNothing`, `testTheMenuHasTheAccountEntry`: coperti da `AdminAccessTest` e `AdminCsrfTest`.
- Messaggio di successo, sessione aperta dopo la chiusura, durata di 5 minuti, altra sessione, conferma cancellata: uniti ai test vicini.

`AdminStyleTest`: tolte le coppie di contrasto e i componenti del vecchio menu verde, della cornice e del link «salta al contenuto» (ora è il menu di WordPress), e il controllo sul foglio di stile pubblico. Aggiunto: ogni regola sta sotto `.lavolta-admin`.

`InvisibleChars`: `testRequestInputIsCleanedButPasswordsAreNot` prova la classe `Request`, che non c'è più. La pulizia di `Wp\Admin\Input` va provata nel blocco B, con il primo modulo a testo libero.

### Fuori dal blocco A

`AdminActionsTest`, `BookingToolsHttpTest`, `AdminMailTest`, `AdminExportTest` e le parti sull'admin di `SecurityTest` sono dei blocchi B e C.

## Blocco B (richieste, prenotazioni, email delle decisioni)

### Risultati

Eseguiti il 2026-12-26, una suite alla volta.

| Esecuzione | Test | Fallimenti |
|---|---|---|
| HTTP, ordine normale | 140 (1717 asserzioni) | 0 |
| HTTP, `--order-by=random` (seed 1798292873) | 140 (1717 asserzioni) | 0 |
| Unit, Integration, Concurrency, ordine normale | 1373 (16567 asserzioni) | 2 (gli stessi di `MediaServiceTest`) |

### File del plugin

| File | Metodi | Origine |
|---|---|---|
| `tests/Support/Http/BookingHttpTestCase.php` | - | base comune: dati creati dal servizio, moduli letti dalle pagine |
| `tests/Http/RequestsPageTest.php` | 14 | parti sulle richieste di `AdminActionsTest` |
| `tests/Http/BookingsPageTest.php` | 26 | parti sulle prenotazioni di `AdminActionsTest` e `BookingToolsHttpTest`, più nuovi |
| `tests/Http/BookingsSecurityTest.php` | 3 | nuovo: nonce di un altro record o azione, origine esterna, anonimo, editor 403 |
| `tests/Http/AdminMailTest.php` | 17 | `tests/Http/AdminMailTest.php`, più link all'admin e hook `shutdown` |

Nuovi rispetto al vecchio sito: slash e caratteri invisibili nei campi (`O'Brien`), testo con `&amp;` invariato dopo modifica e salvataggio, database occupato (409 con i valori), richiesta scaduta, record sparito fra apertura e invio (404), link all'admin nell'email al titolare, invio subito dopo la decisione senza cron.

Cambiati per il blocco B: `AdminAccessTest` (pagine nuove nell'elenco controllato; le cifre del riepilogo ora sono link), `HttpTestCase::PLUGIN_PAGES`, `OutboxFlowTest` e `MailTestHelpers` (il link all'admin arriva da un generatore, non da `APP_URL`), `LAVOLTA_SMTP_TIMEOUT=2` sul sito di test.

### Aspettative cambiate rispetto al vecchio sito

| Vecchio sito | Plugin | Perché |
|---|---|---|
| Database occupato: 503 | 409 con il messaggio e i valori scritti | piano di fase 2 |
| POST su un record sconosciuto: 404 | 403 senza un nonce valido; 404 se il record è sparito dopo l'apertura del modulo | il nonce è legato all'id e si controlla per primo |
| Rifiuto senza conferma: ritorno alla pagina di conferma | uguale, con redirect 303 | - |
| `/admin/.../modifica` di una prenotazione cancellata | redirect con messaggio | - |
| Link nell'email al titolare: `APP_URL/admin/richieste/N` | `wp-admin/admin.php?page=lavolta-richieste&id=N` | admin di WordPress |

### Test esclusi

| Test | Motivo |
|---|---|
| `BookingToolsHttpTest`: i 3 del simulatore | pagina di un blocco successivo |
| `BookingToolsHttpTest`: chiusura stagionale (2), copia periodi (4) | pagine Blocchi e Listino, blocco C o fase 3 |
| `AdminActionsTest`: blocchi (3), appartamenti (4), listino (3), registro, riepilogo, calendario | stesse pagine non ancora portate (il riepilogo è coperto da `AdminAccessTest`) |
| `AdminActionsTest`: `testAdminPagesHaveTheNavigationAndNoScripts` | il menu è di WordPress; niente script nei template è coperto da `AdminStyleTest` |
| `AdminActionsTest`: parte «metodo non ammesso» di `testNotFoundAndMethodErrors...` | non ci sono rotte; GET non modifica nulla è coperto |
| `AdminMailTest`: nuovo invio manuale, pagina Email, script della coda, protezione delle pagine Email | blocco C |
| `AdminMailTest`: `testNoAcknowledgementIsEverSentToTheGuestOnSubmission` | modulo pubblico (fase 3) |
| `AdminMailTest`: `testTheDraftEscapesGuestSuppliedText` | assorbito in `testGuestSuppliedTextIsEscapedOnEveryScreen` |

### Non provato

- Invio rinviato con PHP-FPM o LiteSpeed: il sito di test usa mod_php, dove l'email parte durante la richiesta. L'hook `shutdown` è provato con WP-CLI. Da verificare sull'hosting.
- Il pulsante «Riprova invio» compare con la pagina `lavolta-email` (provato nel blocco C).
- Aspetto a schermo delle pagine nuove: nessuna verifica visiva.

## Blocco C (blocchi, calendario, storico, CSV, coda email, cron, SMTP) e chiusura della fase 2

### Risultati

Eseguiti il 2026-12-26, una suite alla volta.

| Esecuzione | Test | Fallimenti |
|---|---|---|
| HTTP, ordine normale | 172 (2358 asserzioni) | 0 |
| HTTP, `--order-by=random` (seed 1798295886) | 172 (2358 asserzioni) | 0 |
| Unit, Integration, Concurrency, ordine normale | 1373 (16585 asserzioni) | 2 (gli stessi di `MediaServiceTest`) |

`php -l` su tutti i file PHP del plugin: 264 file, nessun errore. Nessun avviso PHP in `debug.log` durante la suite HTTP (ogni test fallisce se ne compare uno).

### File

| File | Metodi | Origine |
|---|---|---|
| `tests/Http/OperationsPagesTest.php` | 11 | blocchi, calendario, storico, Home di `AdminActionsTest`; chiusura su tutti di `BookingToolsHttpTest`; paginazione, filtri, escaping |
| `tests/Http/AdminExportTest.php` | 9 | `tests/Http/AdminExportTest.php`, più richiesta della password e GET che non scarica |
| `tests/Http/OperationsSecurityTest.php` | 3 | nuovo: nonce mancante, errato o nell'indirizzo, origine esterna, editor 403, anonimo, `bin/` 403 |
| `tests/Http/AdminMailTest.php` | +8 | pagina Email, riprova a server spento e poi acceso, `wp lavolta mail:send`, script del cron, invio senza cron, registri senza dati personali (da `SecurityTest`) |
| `tests/Http/PasswordRecoveryTest.php` | +1 | email di WordPress: guasto e nuovo invio con autenticazione, attraverso il PHPMailer di WordPress |

Cambiati: `AdminAccessTest` e `HttpTestCase::PLUGIN_PAGES` (pagine nuove), `ArchitectureGuardTest` e `ScopeTest` (controllano anche `bin/`), `docker-compose.yml` (utente e password SMTP fittizi sul sito di test).

### Aspettative cambiate rispetto al vecchio sito

| Vecchio sito | Plugin | Perché |
|---|---|---|
| Export: GET su `/admin/export/*.csv` | POST con nonce dalla pagina Export, password chiesta di nuovo | decisione di fase 2; nonce su ogni azione |
| Export anonimo: 303 verso il login | 302 verso `wp-login.php` | lo fa WordPress |
| Blocco con database occupato: 503 | 409 (creazione); messaggio e redirect (rimozione) | piano di fase 2 |
| Riprova di un'email inesistente: 404 | 404 se sparita dopo l'apertura della pagina, 403 senza nonce valido | nonce legato all'id |

### Esclusi

| Test | Motivo |
|---|---|
| `BookingToolsHttpTest`: simulatore (3) | fase 3 |
| `BookingToolsHttpTest`: copia periodi (4) | pagina Listino, fase 3 |
| `AdminActionsTest`: appartamenti (4), listino (3) | pagine non ancora portate, fasi successive |
| `AdminActionsTest`: `testAdminPagesHaveTheNavigationAndNoScripts`, parte «metodo non ammesso» | il menu è di WordPress; niente script coperto da `AdminStyleTest`; non ci sono rotte |
| `AdminMailTest`: `testNoAcknowledgementIsEverSentToTheGuestOnSubmission` | modulo pubblico, fase 3 |
| `SecurityTest`: intestazioni di tutte le risposte, HSTS, errori 500, input ostile nel sito pubblico | front controller o sito pubblico (fase 3) e hosting; le intestazioni delle pagine admin sono in `AdminAccessTest` |
| `SecurityTest`: `testRequestBodiesAboveTheLimitAreRefused` | protezione non portata, accettata dall'utente |

### Non provato

- Il rifiuto dal web di `bin/send-queued-mail.php` da parte dello script stesso (controllo `PHP_SAPI`): il `.htaccess` risponde 403 prima.
- Cron di sistema, WP-CLI, server SMTP vero, TLS e STARTTLS con le email di WordPress: da verificare sull'hosting.
- Aspetto a schermo delle pagine nuove: nessuna verifica visiva.

## Correzioni della revisione di sicurezza

### Risultati

Eseguiti il 2026-12-26, una suite alla volta.

| Esecuzione | Test | Fallimenti |
|---|---|---|
| HTTP, ordine normale | 185 (2513 asserzioni) | 0 |
| HTTP, `--order-by=random` (seed 1798300861) | 185 (2513 asserzioni) | 0 |
| Unit, Integration, Concurrency, ordine normale | 1373 (16587 asserzioni) | 2 (gli stessi di `MediaServiceTest`) |

`php -l` su 270 file del plugin: nessun errore.

### Test nuovi

| File | Cosa prova |
|---|---|
| `AccountTest` | `user_id` vuoto, `0` o di un altro utente nel corpo: nessun cambio di password o email senza conferma |
| `LoginLimitFallbackTest` (5) | connessione del plugin rifiutata: il limite resta (accesso e recupero password), un accesso riuscito azzera il conteggio; limite aperto solo se manca la tabella; altro errore del database: accesso rifiutato |
| `AdminSessionTest` | una richiesta REST non sposta `lavolta_seen`; un messaggio scritto mentre «Esci da tutti» chiude la sessione non la fa rivivere (`tests/Support/Http/late-flash.php`) |
| `HardeningTest` | RSS, Atom e RDF senza nome utente |
| `AdminMailTest` | `bin/send-queued-mail.php` con `php-cgi`: come richiesta web non fa nulla; senza richiesta esce con errore |
| `OperationsPagesTest` | database occupato sulla pagina Blocchi: 409 con i valori in creazione, messaggio e redirect in rimozione |

Controllati rimettendo il comportamento di prima: falliscono i test su `user_id`, sessione chiusa, REST e feed.

La connessione rifiutata si simula con l'opzione `lavolta_test_refuse_db`, letta solo se l'ambiente è `testing`.

### Test cambiati

`HttpTestCase`: i dati del plugin di una sessione si leggono e si modificano nella user meta `lavolta_sess_*` (i test sulle scadenze non cambiano); l'esecutore di `wp` è nella classe base. `prepare.sh`: nome pubblico e `user_nicename` dell'amministratore diversi dal nome utente.

### Rischio accettato

**Tempo di risposta del recupero password:** per un utente inesistente la risposta è immediata, per l'account vero arriva dopo la generazione della chiave e l'invio dell'email. Misurando il tempo si può capire se un nome utente o un indirizzo esiste. Danno limitato: un solo account, limite di frequenza presente (5 richieste in 15 minuti per indirizzo IP), messaggio identico.

### Non provato

- La pulizia delle meta orfane con un gestore di sessioni diverso da quello di WordPress (in quel caso non cancella nulla).
- Cron con `php-cgi` sull'hosting vero.
