# Operazioni (WordPress): controlli, backup, ripristino, aggiornamenti, dati personali

Guida per chi gestisce il sito dopo l'installazione (`docs/WORDPRESS_INSTALLAZIONE.md`). Che cosa è stato provato, e come, è in `docs/WORDPRESS_FASE7_TEST.md`; nessun hosting reale è stato provato.

## 1. Senza WP-CLI

| Operazione | Con WP-CLI | Senza |
|---|---|---|
| Tabelle dopo un aggiornamento | `wp lavolta migrate` | basta aprire il pannello da amministratore |
| Pagine del sito | `wp lavolta pages install` | attivazione, apertura del pannello, o *Sito > Pagine > Ripara le pagine* |
| Indirizzi | `wp rewrite flush` | *Impostazioni > Permalink > Salva* |
| Email in coda | `wp lavolta mail:send` | cron di `bin/send-queued-mail.php`, o il pulsante in *Sistema > Email* |
| Controllo generale | `wp lavolta doctor` | *Strumenti > Salute del sito* |
| Dati personali | `wp lavolta privacy …` | *Strumenti > Esporta / Cancella dati personali* |
| Attività programmate | `wp cron event run --due-now` | cron di `wp-cron.php` |
| Password | `wp user update` | *Utenti > Profilo* |

## 2. Controlli periodici

*Strumenti > Salute del sito* raccoglie le voci «La Volta»: pagine, tema, cartella delle foto, drop-in, configurazione di produzione (PHP, database, errori a video, registro di debug, segreto, SMTP, coda e cron, fuso orario, HTTPS, aggiornamenti, proxy) e coerenza dei dati (sovrapposizioni, email bloccate, file di foto mancanti). Nessuna voce mostra valori di impostazioni o dati dei clienti.

Cron: Salute del sito avvisa se la coda è ferma da oltre 30 minuti o se il cron delle email non passa da oltre un'ora.

Errori: `wp-content/lavolta-storage/logs/` (un file al giorno del plugin, più `php-errors.log` con le righe dell'esempio di configurazione).

## 3. Email

Le costanti sono `LAVOLTA_MAIL_TRANSPORT`, `LAVOLTA_SMTP_HOST`, `LAVOLTA_SMTP_PORT`, `LAVOLTA_SMTP_ENCRYPTION`, `LAVOLTA_SMTP_USERNAME`, `LAVOLTA_SMTP_PASSWORD`, `LAVOLTA_SMTP_TIMEOUT`, `LAVOLTA_MAIL_FROM_ADDRESS`, `LAVOLTA_MAIL_FROM_NAME`, `LAVOLTA_MAIL_ADMIN_ADDRESS`. Le richieste si salvano anche se la posta non funziona; le email restano in coda. MX, SPF, DKIM e DMARC non vanno modificati senza il consenso del titolare del dominio.

## 4. Backup

| Cosa | Perché |
|---|---|
| Il **database** completo | richieste, prenotazioni, listino, testi, pagine, account |
| `wp-content/lavolta-storage/media/` | le foto originali: **non si ricostruiscono** |
| `wp-content/uploads/lavolta/` | le versioni pubblicate (si rigenerano da *Sito > Foto*, ma si risparmia tempo) |
| `wp-config.php`, a parte e cifrato | contiene le password e il segreto; annotare anche il **prefisso** delle tabelle |

Senza SSH: il backup del pannello dell'hosting, oppure *phpMyAdmin > Esporta* (SQL) più FTP per le cartelle. Controllare che un eventuale plugin o servizio di backup non salti `lavolta-storage`. Frequenza e conservazione: decisione del titolare. I file contengono dati personali: cifrati, fuori dall'hosting, cancellati quando non servono.

Con SSH:

```bash
mysqldump --single-transaction --routines --default-character-set=utf8mb4 -h HOST -u UTENTE -p NOME_DATABASE > backup-AAAAMMGG.sql
```

## 5. Ripristino

1. Database vuoto, `utf8mb4` con collazione `utf8mb4_unicode_ci`.
2. Importare il dump. Il prefisso deve essere **lo stesso** di prima: nomi delle tabelle e vincoli lo contengono.
3. Copiare i file (WordPress, plugin, tema, `lavolta-storage`, `uploads`), poi `wp-config.php` con i dati del database.
4. Entrare nel pannello, poi *Salute del sito* e *Sito > Foto > Rigenera le versioni* se segnala file mancanti.

Con MySQL 8 i nomi dei vincoli `chk_…` sono unici per database: non importare una seconda copia nello stesso database.

## 6. Aggiornamenti

- **WordPress, versioni minori:** automatiche (lasciarle attive).
- **Versioni maggiori:** a mano, una volta al mese al massimo, dopo una prova in Docker: possono cambiare il comportamento dell'editor a sezioni bloccate.
- **Plugin di terzi** (se ce ne sono, nessuno è necessario): aggiornamento automatico scelto uno per uno.
- **`lavolta-core` e il tema:** dallo ZIP (*Plugin > Aggiungi nuovo > Carica plugin > Sostituisci la versione attuale*, lo stesso per il tema) o via FTP. Poi aprire il pannello (aggiorna le tabelle) e ricopiare i drop-in se Salute del sito lo chiede.
- **Ogni mese:** backup, aggiornamenti, Salute del sito, coda email, registri.

## 7. Dati personali (SPEC §32)

- **Esportare:** *Strumenti > Esporta dati personali*, con l'email della persona. WordPress manda un'email di conferma alla persona (serve l'SMTP e l'estensione `zip`), oppure si può scaricare il file.
- **Cancellare:** *Strumenti > Cancella dati personali*. Il plugin **anonimizza**: restano appartamento, date e numero di persone; spariscono nome, email, telefono, note e testi delle email. Le richieste in attesa di risposta e i soggiorni non ancora finiti restano, e il messaggio dice quali: ripetere dopo.
- **Da riga di comando:** `wp lavolta privacy export <email>`, `wp lavolta privacy anonymize <email>`, `wp lavolta privacy purge --months=N`. Senza `--apply` sono simulazioni.
- **Conservazione automatica:** solo se `wp-config.php` definisce `LAVOLTA_DATA_RETENTION_MONTHS`. Un evento giornaliero anonimizza i soggiorni finiti da più di quel numero di mesi. Il periodo è una decisione del titolare: finché non c'è, non si anonimizza nulla da solo.
- I backup già fatti non vengono modificati.

## 8. Problemi frequenti

| Sintomo | Cosa fare |
|---|---|
| Il pannello dice «Il database non risponde» | attendere; se continua, chiedere all'hosting (limite di connessioni) |
| Le email restano in coda | *Sistema > Email* (motivo), costanti SMTP, cron |
| Le foto danno errore 500 | il server non ammette `Options` nei `.htaccess`: chiedere all'hosting |
| Tutti i visitatori raggiungono insieme il limite | proxy davanti al sito: `mod_remoteip` |
| La pagina di cortesia senza database risponde 200 | errori a video accesi: spegnere `WP_DEBUG_DISPLAY` e `display_errors` |
| Password dimenticata | «Password dimenticata?» nella pagina di accesso (serve l'SMTP) |
