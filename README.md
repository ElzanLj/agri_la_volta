# Agriturismo La Volta — sito con richieste di disponibilità

Sito di un agriturismo con sei appartamenti, in **WordPress** con un plugin su misura (`lavolta-core`) e un tema (`lavolta`), pensato per un normale **hosting Linux condiviso**. I visitatori consultano gli appartamenti (italiano e inglese) e inviano una **richiesta di disponibilità**; il gestore la conferma o la rifiuta dal pannello di WordPress. **Non ci sono pagamenti online né account per gli ospiti.**

> Stato: migrazione a WordPress completata per la parte automatizzabile, **non pubblicata**. Mancano dati del titolare, l'hosting e le prove manuali: vedi [Stato e limiti](#stato-e-limiti).

## Cosa fa

- **Sito pubblico** IT/EN: home, agriturismo, appartamenti, dintorni, contatti, privacy, cookie; testi modificabili nell'editor, a sezioni bloccate.
- **Richiesta di disponibilità** a passi, senza JavaScript, con prezzo calcolato dal server. Una richiesta non è una prenotazione.
- **Gestione** (menu del pannello): richieste, prenotazioni (anche da altri canali), blocchi, calendario, listino, simulatore, appartamenti, servizi, pagine, foto, email, storico, CSV.
- **Disponibilità senza sovrapposizioni**, verificata con processi concorrenti reali.
- **Email** SMTP con coda (un errore di invio non perde mai una richiesta) e link WhatsApp.
- **Sicurezza e privacy**: accesso protetto, nonce e permessi su ogni azione, nessun cookie ai visitatori, foto senza dati EXIF, esportazione e anonimizzazione con gli strumenti di WordPress.
- **Controlli** in *Strumenti > Salute del sito*.

## Installazione e uso

| Documento | Contenuto |
|---|---|
| [`docs/WORDPRESS_INSTALLAZIONE.md`](docs/WORDPRESS_INSTALLAZIONE.md) | requisiti, pacchetti, installazione anche senza SSH, cron, prova di fumo, Nginx |
| [`docs/WORDPRESS_OPERAZIONI.md`](docs/WORDPRESS_OPERAZIONI.md) | backup, ripristino, aggiornamenti, dati personali, problemi frequenti |
| [`wordpress/wp-config-lavolta.example.php`](wordpress/wp-config-lavolta.example.php) | le costanti da mettere in `wp-config.php` (solo segnaposto) |
| [`docs/ACCEPTANCE_MATRIX.md`](docs/ACCEPTANCE_MATRIX.md) | criteri di accettazione con evidenza |
| [`docs/MANUAL_CHECKLIST.md`](docs/MANUAL_CHECKLIST.md) | prove manuali (non eseguite) |
| [`docs/DELIVERY_CHECKLIST.md`](docs/DELIVERY_CHECKLIST.md) | checklist di consegna |
| [`docs/WORDPRESS_FASE7_TEST.md`](docs/WORDPRESS_FASE7_TEST.md) | ultimi test eseguiti |
| [`docs/MISSING_DATA.md`](docs/MISSING_DATA.md) | dati e decisioni che mancano |
| [`docs/DECISIONS.md`](docs/DECISIONS.md), [`docs/SPEC.md`](docs/SPEC.md) | decisioni e specifica |

## Sviluppo in locale (Docker)

Il sito di sviluppo è su <http://127.0.0.1:8081> (servizio `wordpress`); avvio, creazione del database e comandi in [`docs/COMMANDS.md`](docs/COMMANDS.md). `composer.json` e `vendor/` della radice servono solo a PHPUnit: il plugin non ha dipendenze.

```bash
docker compose up -d db wordpress web
docker compose exec web composer install                       # solo strumenti di test
sh docker/wordpress-test/run.sh                                 # suite HTTP (circa 40 minuti)
docker compose exec -T web sh -c 'cd /var/www/html/wordpress/wp-content/plugins/lavolta-core && php tests/prepare-db.php && /var/www/html/vendor/bin/phpunit'
```

## Struttura

```text
wordpress/wp-content/plugins/lavolta-core/   regole di prezzo e prenotazione, pannello, flusso pubblico, test
wordpress/wp-content/themes/lavolta/         tema del sito pubblico
docker/  docker-compose.yml                  solo sviluppo e prove
app/ templates/ public/ content/ bin/ migrations/ tests/   vecchio sito PHP (vedi sotto)
docs/                                        documentazione
```

## Vecchio sito PHP

La prima versione (PHP senza WordPress, cartelle `app/`, `public/`, …) è ancora nel repository come riferimento e **non va pubblicata**. La sua archiviazione è una decisione aperta. I documenti che la riguardano (`INSTALL_SHARED_HOSTING.md`, `OPERATIONS.md`, `ARCHITECTURE.md`, …) lo dicono in testa.

## Stato e limiti

- **Test:** vedi `docs/WORDPRESS_FASE7_TEST.md`.
- **Non eseguito (NOT RUN):** prove manuali (tastiera, telefono, lettore di schermo, zoom, Lighthouse), consegna email reale, hosting e HTTPS reali, regole Nginx, MySQL 8.
- **Mancano dati del titolare** (nessuno è stato inventato): listino, recapiti, testi, foto con provenienza, testi legali, SMTP, periodo di conservazione, hosting, backup. Elenco in `docs/MISSING_DATA.md`.
- **Fuori ambito:** pagamenti online, account ospiti, integrazioni automatiche con i portali.

## Licenza e sviluppo

Codice proprietario del committente. Sviluppo per fasi con assistenza AI; regole in [`AGENTS.md`](AGENTS.md).
