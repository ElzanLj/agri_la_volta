# Installazione su hosting condiviso (WordPress)

Guida per mettere il sito su un normale hosting Linux con WordPress, **anche senza SSH**. Non fa nessun deploy e non contatta nessun provider: sono passi da eseguire a mano, con l'autorizzazione del titolare.

> **Cosa è stato verificato.** La prova in Docker (PHP 8.2, Apache, MariaDB 10.11) è descritta in `docs/WORDPRESS_FASE7_TEST.md`, con l'elenco dei passi eseguiti e di quelli no. **Nessun hosting reale è stato provato**; le regole Nginx **non sono state provate**.

## 1. Requisiti

| Cosa | Richiesto | Note |
|---|---|---|
| PHP | 8.2 o superiore, sia dal web sia da riga di comando | il cron usa il PHP da riga di comando (non quello CGI) |
| Estensioni PHP | `pdo_mysql`, `gd`, `fileinfo`, `zip`, `openssl`, `mbstring` | `gd` con JPEG; il supporto WebP è consigliato (senza, le foto restano solo JPEG) |
| Database | MariaDB 10.6+ oppure MySQL 8.0.16+, un database dedicato | le versioni di MySQL precedenti ignorano i controlli sui dati; `max_user_connections` almeno 10 (il sito apre due connessioni per richiesta) |
| Web server | Apache o LiteSpeed con `.htaccess` abilitati, direttiva `Options` ammessa (`AllowOverride` che la consenta); oppure Nginx con le regole del §7 | se `Options` non è ammessa, tutte le foto rispondono con errore 500 |
| Cron | un'esecuzione ogni 5 minuti | obbligatorio |
| HTTPS | certificato valido | indispensabile prima di pubblicare |
| Limiti | `upload_max_filesize` 12M, `post_max_size` 13M, `memory_limit` 128M | |
| Posta | un account SMTP con TLS (587) o SSL (465) | senza, le email restano in coda e le richieste si salvano comunque |

## 2. Preparare i due pacchetti (sul proprio computer)

Dalla cartella del repository, con la versione da installare già salvata in un commit:

```bash
git archive --format=zip --prefix=lavolta-core/ -o lavolta-core.zip HEAD:wordpress/wp-content/plugins/lavolta-core
git archive --format=zip --prefix=lavolta/ -o lavolta.zip HEAD:wordpress/wp-content/themes/lavolta
```

Il pacchetto del plugin lascia fuori da sé `tests/`, `storage/` e i file di PHPUnit (`.gitattributes` del plugin). Non serve Composer e non c'è nessuna cartella `vendor/` da caricare.

## 3. Installazione

1. **WordPress** dal pannello dell'hosting. Scegliere un prefisso delle tabelle e **annotarlo**: un ripristino deve usare lo stesso. Lingua del sito: lasciare quella predefinita (inglese); il pannello diventa italiano per il solo utente, vedi il punto 10. Fuso orario: Europe/Rome (*Impostazioni > Generali*).
2. **Costanti.** Copiare le righe di `wordpress/wp-config-lavolta.example.php` in `wp-config.php`, sopra la riga «That's all, stop editing!», e compilare i segnaposto. Il file compilato contiene password: non va nel repository né per email. Permessi 600 o 640.
3. **Plugin:** *Plugin > Aggiungi nuovo > Carica plugin*, scegliere `lavolta-core.zip`, *Installa*, *Attiva*. L'attivazione crea le tabelle, le cartelle private, i file `.htaccess` e le 14 pagine con i loro testi.
4. **Tema:** *Aspetto > Temi > Aggiungi > Carica tema*, scegliere `lavolta.zip`, attivarlo.
5. **Permalink:** *Impostazioni > Permalink*, scegliere «Nome articolo» e *Salva*.
6. **Pagine di cortesia** (via FTP o gestore file del pannello): copiare in `wp-content/` i due file `wp-content/plugins/lavolta-core/dropins/db-error.php` e `maintenance.php`. Vanno ricopiati quando cambiano (Salute del sito lo dice).
7. **Primo accesso al pannello** (menu *Gestione*), poi *Strumenti > Salute del sito*: le voci «La Volta» dicono che cosa manca. Con HTTPS e SMTP a posto non devono restare voci critiche. Se le pagine risultano incomplete: *Sito > Pagine > Ripara le pagine*.
8. **Amministratore:** un solo account, con nome utente diverso da «admin», password di almeno 12 caratteri, email di recupero del titolare e, in *Utenti > Profilo*, un «Nome da mostrare pubblicamente» **diverso** dal nome utente.
9. **Cron** (pannello dell'hosting, «Processi Cron»): due righe, ogni 5 minuti, con il percorso del PHP da riga di comando.

   ```cron
   */5 * * * * /usr/bin/php /percorso/del/sito/wp-cron.php
   */5 * * * * /usr/bin/php /percorso/del/sito/wp-content/plugins/lavolta-core/bin/send-queued-mail.php
   ```

   La prima riga serve perché `DISABLE_WP_CRON` è attivo: senza, non partono gli aggiornamenti automatici, la conservazione dei dati e la cancellazione dei file di esportazione dei dati personali (che contengono dati personali).
10. **Lingua del pannello** (decisione D2 della fase WP 9): la traduzione italiana di WordPress, impostata **solo per l'utente del titolare**, così editor, Profilo e Media sono in italiano. Da SSH, nella cartella del sito:

   ```sh
   wp language core install it_IT          # scarica il pacchetto da wordpress.org (2-3 MB)
   wp user list --fields=ID,user_login     # trova l'ID del titolare
   wp user update ID --locale=it_IT        # solo per quell'utente
   ```

   Senza SSH: *Impostazioni > Generali > Lingua del sito* scarica il pacchetto, ma cambia anche la lingua del sito; meglio rimetterla com'era e scegliere «Italiano» in *Profilo > Lingua*. Non usare `wp site switch-language`. Le pagine dell'agriturismo sono comunque in italiano; *Sistema > WordPress* dice se la traduzione è installata.

   In sviluppo (Docker) gli stessi comandi sono `MSYS_NO_PATHCONV=1 docker compose --profile tools run --rm -T wpcli wp language core install it_IT` e `… wpcli wp user update ID --locale=it_IT`. Il pacchetto finisce nel volume `wp_core`, condiviso con il sito di prova (`wordpress-test`), che però resta in inglese: lì nessun utente ha la lingua impostata.

### Permessi

File 644, cartelle 755, `wp-config.php` 600 o 640. Devono essere scrivibili da PHP solo `wp-content/uploads` e `wp-content/lavolta-storage`. `lavolta-storage` non deve mai essere raggiungibile dal web.

## 4. Prova di fumo

Sostituire `https://ESEMPIO` con l'indirizzo del sito.

```bash
S=https://ESEMPIO
for p in / /en /appartamenti; do curl -s -o /dev/null -w "$p %{http_code}\n" "$S$p"; done          # 200
curl -sI "$S/richiedi-disponibilita/appartamenti" | grep -i -E "^(HTTP|cache-control)"             # no-store
curl -s -o /dev/null -w "%{http_code}\n" "$S/wp-content/lavolta-storage/logs/"                     # 403 o 404
curl -s -o /dev/null -w "%{http_code}\n" "$S/wp-content/plugins/lavolta-core/src/App.php"          # 403 o 404
curl -s -o /dev/null -w "%{http_code}\n" "$S/wp-content/uploads/lavolta/x.php"                     # 403 o 404
curl -s -o /dev/null -w "%{http_code}\n" "$S/wp-json/wp/v2/users"                                  # 401
curl -s "$S/xmlrpc.php" -H 'Content-Type: text/xml' \
  -d '<methodCall><methodName>wp.getUsersBlogs</methodName><params><param><value>x</value></param><param><value>x</value></param></params></methodCall>'   # rifiutato
```

Poi, dal browser: caricare una foto da *Sito > Foto* e aprire una sua versione `.jpg` (200); fare una richiesta di prova fino alla ricevuta; controllare in *Sistema > Email* che l'email parta (la consegna si verifica nella casella).

## 5. Cache e proxy

- **Cache dell'hosting** (LiteSpeed, nginx, Varnish): i passi della richiesta non devono mai essere messi in cache. Il sito invia `Cache-Control: no-store`, `X-Accel-Expires: 0` e `X-LiteSpeed-Cache-Control: no-cache`; escludere comunque `/richiedi-disponibilita*` e `/en/request-availability*`. **Prova:** due caricamenti del passo 3 (dati) devono dare due valori diversi del campo nascosto `_form` e nessuna intestazione che dica `HIT`.
- **Proxy davanti al server** (CDN, bilanciatore): se Salute del sito segnala «Indirizzo del visitatore», chiedere all'hosting di attivare `mod_remoteip` (o l'equivalente): altrimenti i limiti di accesso e del modulo valgono per tutti i visitatori insieme. Con TLS terminato dal proxy, WordPress deve sapere che la richiesta è in HTTPS.
- **Cloudflare e simili:** la Content Security Policy del sito blocca gli script iniettati dalla CDN e le immagini da altri domini; non mettere in cache tutto l'HTML.
- **HSTS** (`LAVOLTA_HSTS_MAX_AGE`): solo quando HTTPS funziona su tutto il dominio, con e senza `www`. Una volta inviato non si può ritirare prima della scadenza. È una decisione del titolare.

## 6. Accelerazioni facoltative (`.htaccess` della radice)

```apache
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE text/html text/css image/svg+xml
</IfModule>
<IfModule mod_expires.c>
    <If "%{REQUEST_URI} =~ m#^/wp-content/themes/lavolta/assets/#">
        ExpiresActive On
        ExpiresDefault "access plus 1 year"
    </If>
    <If "%{REQUEST_URI} =~ m#^/wp-content/uploads/lavolta/#">
        ExpiresActive On
        ExpiresDefault "access plus 30 days"
    </If>
</IfModule>
```

Non usare `immutable` sulle foto: «Rigenera le versioni» riusa gli stessi nomi.

## 7. Nginx (non provato)

Nginx ignora i file `.htaccess`: senza queste regole `lavolta-storage` e le cartelle del plugin restano raggiungibili. Vanno nel blocco `server`, prima della regola generica per i file PHP; adattare all'hosting e poi eseguire la prova di fumo.

```nginx
location ^~ /wp-content/lavolta-storage/ { return 404; }
location ~ ^/wp-content/plugins/lavolta-core/(bin|content|dropins|migrations|src|storage|templates|tests)/ { return 404; }
location = /wp-content/debug.log { return 404; }
location ~* ^/wp-content/uploads/.*\.(php\d?|phtml|pht|phps|phar|cgi|pl|py|sh|js|html?|xhtml|svgz?)(\.|$) { return 404; }
location = /xmlrpc.php { return 403; }
location / { try_files $uri $uri/ /index.php?$args; }
```

## 8. Che cosa non mettere sul server

Il database di sviluppo, le cartelle `tests/`, `docs/`, `docker/`, il file `.env`, `wordpress/.dev-*`, la configurazione del sito di prova di `docker-compose.yml`.

Uso di tutti i giorni, backup, ripristino e aggiornamenti: `docs/WORDPRESS_OPERAZIONI.md`.
