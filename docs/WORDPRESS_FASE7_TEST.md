# Fase WP 7 «Rifinitura e consegna» — test (2026-12-28 / 29)

Ramo `fase-wp-07-consegna` (da `b815931`), modifiche nel working tree, non committate. Ambiente: Docker, MariaDB 10.11.19, Apache; sito di prova PHP 8.2.37, suite del plugin PHP 8.2.34.

## Suite finali

| # | Che cosa | Esito |
|---|---|---|
| 1 | Suite HTTP, ordine normale | prima esecuzione: 607 test, **4 fallimenti** in `UploadEntrancesTest` (un test nuovo, `PrivacyToolsTest`, lasciava in `uploads` la cartella di esportazione di WordPress). Corretto il `tearDown`; `PrivacyToolsTest` + `UploadEntrancesTest` 12/12; rilanciata: **PASS, 607 test, 16364 asserzioni** (33 min 58 s) |
| 2 | Suite HTTP, ordine casuale, seme 1798501093 | **PASS, 607 test, 16363 asserzioni** (33 min 25 s) |
| 3 | Suite del plugin da root, ordine casuale, seme 1798503113 | **PASS, 1476 test, 17933 asserzioni** (4 min 50 s) |
| 4 | `php -l` su 39 file PHP modificati o nuovi | 0 errori |
| 5 | `debug.log` (8081 e 8082) | vuoti; nessun `debug.log` pubblico su 8082 |
| 6 | `wp lavolta doctor` su 8081 | «Nessuna incoerenza trovata» |

## Salute del sito su 8081 (sviluppo, blocco A)

Nessuna voce critica. «Consigliate», attese in sviluppo: ambiente, segreto, SMTP, indirizzi email, cron delle email, WP-Cron, fuso orario, HTTPS, HSTS, `maintenance.php` non copiato.

## Prova di ripristino

Dump di `agriturismo_wp_http_test` in una cartella temporanea del container del database, mai aperto né stampato; import in `agriturismo_wp_restore_test`; `CHECKSUM TABLE` sulle 20 tabelle `wph_lavolta_*`: **nessuna differenza** (86 righe); 32 tabelle da entrambe le parti, stessi vincoli (41 CHECK, 18 chiavi esterne, 32 primarie, 11 univoche). Dump e database di prova cancellati. **Non coperti:** file delle foto, `wp-config.php`, ripristino da pannello o phpMyAdmin.

## Prova di installazione (servizio `wordpress-install`, 127.0.0.1:8083)

WordPress vuoto (7.2), stessa immagine di sviluppo, database e volume propri, nessun download. ZIP costruiti con `git archive` da un repository temporaneo con i file del working tree (nel progetto non c'è ancora il commit). Guidata via HTTP, come dal browser.

**Eseguito, con esito positivo:** installazione di WordPress; caricamento e attivazione di plugin e tema dagli ZIP; fuso orario; permalink; copia dei due drop-in (come via FTP); Salute del sito; `wp-cron.php` e `bin/send-queued-mail.php`; capienza, tariffa di prova e foto dal pannello; prova di fumo (200 su `/`, `/en`, `/appartamenti` e su una variante `.jpg`; 403 su registri, `src`, `bin`, `migrations`, `uploads/lavolta/x.php`; 401 su `wp/v2/users`; 303 con `no-store` sul passo 2 senza date; due `_form` diversi al passo 3); richiesta fino alla ricevuta, visibile in Richieste, con email in coda e nuovo tentativo (SMTP inesistente); pagine di esempio di WordPress 404.

Voci La Volta di Salute del sito a fine prova: critica solo HTTPS (prova in http); consigliate HSTS e aggiornamenti automatici (spenti apposta nella prova); tutte le altre a posto.

**Differenze dalla guida e cose non eseguite:** le costanti sono state date con la configurazione del container, non copiando a mano le righe in `wp-config.php`; senza `WP_ENVIRONMENT_TYPE` e `FORCE_SSL_ADMIN` (richiede HTTPS); WordPress in inglese (il pacchetto italiano sarebbe un download); amministratore creato dall'installazione di WordPress senza le verifiche del passo 8; il rifiuto di XML-RPC non è stato verificato in modo conclusivo (risposta vuota); il pannello di un hosting, il cron del pannello, HTTPS e la consegna delle email: **NOT RUN**. Servizio, volume e database della prova sono stati rimossi dopo.

## Revisione di sicurezza statica (`src/Wp`, template)

- Ogni pagina del pannello controlla `lavolta_manage`; ogni POST passa da `verifyPost` (capability, nonce letto dal corpo, origine). Il riquadro delle pagine nell'editor controlla nonce e origine. Nessuna rotta REST del plugin.
- `$_GET`/`$_POST` passano da `Input`/`PublicInput` o sono letti con `wp_unslash` e controllo del tipo.
- `$wpdb` solo con `prepare` (limite di frequenza, controlli WP-CLI) o `update` (conversione dei testi); nessuna scrittura sull'occupazione.
- Nei template le uscite senza `e()` sono funzioni che restituiscono HTML già protetto, numeri, stringhe fisse.
- Nessun problema nuovo trovato. È una lettura mirata con ricerche, non un audit esterno. Restano a guardia `ArchitectureGuardTest` e `WordPressBoundaryTest`.

## Non eseguito (NOT RUN)

Prove manuali (`MANUAL_CHECKLIST.md`), «Esporta dati personali» a mano su 8081 (provata via `admin-ajax` sul sito di test), Lighthouse, hosting reale, HTTPS, consegna email, cache di un hosting, Nginx, LiteSpeed, MySQL 8, `import legacy --apply` (non eseguito per scelta).
