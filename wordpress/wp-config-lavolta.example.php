<?php
/**
 * Esempio delle righe che La Volta richiede in wp-config.php, sull'hosting.
 *
 * NON è un wp-config.php completo: copiare queste righe in quello creato da WordPress, PRIMA della riga
 * "That's all, stop editing!". Se wp-config.php definisce già una di queste costanti, sostituire la riga:
 * non definirla due volte. Tutti i valori tra < > sono segnaposto da compilare; il file compilato non va mai
 * nel repository, né inviato per email.
 */

// === Plugin La Volta ========================================================

define('LAVOLTA_ENV', 'production');
// Stringa casuale di almeno 32 caratteri, diversa dalle chiavi di WordPress.
define('LAVOLTA_SECRET', '<stringa casuale di almeno 32 caratteri>');
define('LAVOLTA_TIMEZONE', 'Europe/Rome');

// Email: le credenziali del server di posta stanno solo qui, mai nel database.
define('LAVOLTA_MAIL_TRANSPORT', 'smtp');
define('LAVOLTA_SMTP_HOST', '<server SMTP>');
define('LAVOLTA_SMTP_PORT', '587');        // 587 con 'tls', 465 con 'ssl'
define('LAVOLTA_SMTP_ENCRYPTION', 'tls');  // 'tls' oppure 'ssl'
define('LAVOLTA_SMTP_USERNAME', '<utente SMTP>');
define('LAVOLTA_SMTP_PASSWORD', '<password SMTP>');
define('LAVOLTA_MAIL_FROM_ADDRESS', '<mittente@dominio>');
define('LAVOLTA_MAIL_FROM_NAME', '<nome del mittente>');
define('LAVOLTA_MAIL_ADMIN_ADDRESS', '<indirizzo che riceve le richieste>');

// Facoltative.
// Conservazione dei dati personali, in mesi dalla fine del soggiorno. Senza questa riga non si anonimizza nulla
// in automatico: il periodo è una decisione del titolare.
// define('LAVOLTA_DATA_RETENTION_MONTHS', '<mesi>');
// HSTS, in secondi. Solo quando https funziona su tutto il dominio, con e senza www: non si ritira.
// define('LAVOLTA_HSTS_MAX_AGE', '<secondi>');

// === WordPress in produzione ================================================

define('WP_ENVIRONMENT_TYPE', 'production');
define('DISALLOW_FILE_EDIT', true);
define('FORCE_SSL_ADMIN', true);

// Nessun errore a video.
define('WP_DEBUG', false);
define('WP_DEBUG_DISPLAY', false);
@ini_set('display_errors', '0');

// Gli errori di PHP vanno in un file della cartella privata, mai in wp-content/debug.log (leggibile dal web).
// La cartella la crea il plugin all'attivazione.
@ini_set('log_errors', '1');
@ini_set('error_log', __DIR__ . '/wp-content/lavolta-storage/logs/php-errors.log');

// Le attività programmate di WordPress partono dal cron dell'hosting, non dalle visite. Servono ENTRAMBE le
// righe di cron, ogni 5 minuti, con il PHP da riga di comando:
//   */5 * * * * <php-cli> <cartella del sito>/wp-cron.php
//   */5 * * * * <php-cli> <cartella del sito>/wp-content/plugins/lavolta-core/bin/send-queued-mail.php
define('DISABLE_WP_CRON', true);
