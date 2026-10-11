-- 0013 Import of the texts that live in the code into the page tables (prompt 22, docs/CMS_DESIGN.md section 3.2).
--
-- THIS IS THE LAST MIGRATION ALLOWED TO WRITE CONTENT. After the site is published a migration changes the schema only: a
-- content migration could overwrite what the owner wrote in Admin > Pagine (docs/DECISIONS.md, prompt 22).
--
-- What it does, and nothing else:
--   1. page_translations: title, introduction (home) and search-engine description of the seven pages, in Italian and English,
--      exactly as they are in content/it.php and content/en.php. A row that already exists is NEVER touched.
--   2. The text of the privacy and cookie pages (still a draft: the flag stays ON) as VISIBLE sections, Italian and English,
--      so the owner can edit it in the admin. The public page does not change.
--   3. Text of the old React site (legacy) as HIDDEN sections titled "[DA VERIFICARE]" (Italian only, no photographs), and empty
--      places to fill as HIDDEN sections titled "[DA SCRIVERE]" with an outline of what to write. Nothing is visible, and the
--      admin refuses to show a section whose title still holds one of the two markers.
--
-- Idempotent: the page tables are filled only where they are empty. A page that already has sections gets none (the user
-- variable @has_<page> is 0 only then), so running the file twice, or after the owner has started to write, adds nothing and
-- changes nothing. Line breaks are written with CHAR(10) so that no editor or checkout can change them.
--
-- Needs migration 0012. The statements are plain INSERT ... SELECT: they also run when imported from phpMyAdmin.

INSERT INTO page_translations (page_key, locale, title, intro, meta_description)
SELECT v.page_key, v.locale, v.title, v.intro, v.meta_description FROM (
    SELECT 'home' AS page_key, 'it' AS locale, NULL AS title, 'Appartamenti per il vostro soggiorno in agriturismo.' AS intro, 'Agriturismo La Volta: appartamenti per il tuo soggiorno. Richiedi la disponibilità online.' AS meta_description
    UNION ALL SELECT 'home', 'en', NULL, 'Apartments for your stay at our agriturismo.', 'Agriturismo La Volta: apartments for your stay. Request availability online.'
    UNION ALL SELECT 'farm', 'it', 'L’agriturismo', NULL, 'L’agriturismo La Volta.'
    UNION ALL SELECT 'farm', 'en', 'The farm', NULL, 'The agriturismo La Volta.'
    UNION ALL SELECT 'apartments', 'it', 'Appartamenti', NULL, 'Gli appartamenti dell’agriturismo La Volta.'
    UNION ALL SELECT 'apartments', 'en', 'Apartments', NULL, 'The apartments of the agriturismo La Volta.'
    UNION ALL SELECT 'around', 'it', 'Dintorni', NULL, 'Cosa vedere nei dintorni dell’agriturismo La Volta.'
    UNION ALL SELECT 'around', 'en', 'Around us', NULL, 'What to see around the agriturismo La Volta.'
    UNION ALL SELECT 'contact', 'it', 'Contatti', NULL, 'Come contattare l’agriturismo La Volta.'
    UNION ALL SELECT 'contact', 'en', 'Contact', NULL, 'How to contact the agriturismo La Volta.'
    UNION ALL SELECT 'privacy', 'it', 'Informativa sulla privacy', NULL, 'Come trattiamo i dati inviati con la richiesta di disponibilità.'
    UNION ALL SELECT 'privacy', 'en', 'Privacy notice', NULL, 'How we handle the data sent with the availability request.'
    UNION ALL SELECT 'cookies', 'it', 'Cookie', NULL, 'I cookie usati dal sito.'
    UNION ALL SELECT 'cookies', 'en', 'Cookies', NULL, 'The cookies used by the site.'
) v
WHERE NOT EXISTS (SELECT 1 FROM page_translations t WHERE t.page_key = v.page_key AND t.locale = v.locale);

-- privacy
SET @has_privacy := (SELECT COUNT(*) FROM page_sections WHERE page_key = 'privacy');
INSERT INTO page_sections (page_key, sort_order, is_visible)
SELECT v.page_key, v.sort_order, v.is_visible FROM (
    SELECT 'privacy' AS page_key, 10 AS sort_order, 1 AS is_visible
    UNION ALL SELECT 'privacy', 20, 1
    UNION ALL SELECT 'privacy', 30, 1
    UNION ALL SELECT 'privacy', 40, 1
) v
WHERE @has_privacy = 0;
INSERT INTO page_section_translations (section_id, locale, title, body)
SELECT s.id, 'it', v.title, v.body FROM page_sections s JOIN (
    SELECT 10 AS sort_order, 'Quali dati raccogliamo' AS title, 'Con la richiesta di disponibilità raccogliamo nome, cognome, indirizzo email, numero di telefono, le eventuali note, le date e il numero di ospiti e animali, e la data in cui hai accettato questa informativa. Non chiediamo e non raccogliamo dati di pagamento.' AS body
    UNION ALL SELECT 20, 'Perché li usiamo', 'Usiamo i dati solo per rispondere alla tua richiesta e, se la richiesta viene confermata, per gestire il soggiorno.'
    UNION ALL SELECT 30, 'Misure tecniche', 'Per limitare gli abusi del modulo conserviamo per poco tempo un’impronta non reversibile dell’indirizzo di rete del dispositivo. Il sito pubblico non usa cookie né strumenti di tracciamento.'
    UNION ALL SELECT 40, 'Da completare a cura del titolare', CONCAT('- Titolare del trattamento e recapiti: [da completare]', CHAR(10), '- Base giuridica del trattamento: [da completare]', CHAR(10), '- Tempi di conservazione dei dati: [da completare]', CHAR(10), '- Destinatari e fornitori (hosting, posta elettronica): [da completare]', CHAR(10), '- Diritti dell’interessato e come esercitarli: [da completare]')
) v ON v.sort_order = s.sort_order
WHERE s.page_key = 'privacy' AND @has_privacy = 0;
INSERT INTO page_section_translations (section_id, locale, title, body)
SELECT s.id, 'en', v.title, v.body FROM page_sections s JOIN (
    SELECT 10 AS sort_order, 'What data we collect' AS title, 'With the availability request we collect your first name, last name, email address, phone number, any notes, the dates and the number of guests and pets, and the date on which you accepted this notice. We do not ask for or collect payment data.' AS body
    UNION ALL SELECT 20, 'Why we use it', 'We use the data only to answer your request and, if the request is confirmed, to manage your stay.'
    UNION ALL SELECT 30, 'Technical measures', 'To limit abuse of the form we keep, for a short time, a non-reversible fingerprint of the network address of the device. The public site uses no cookies and no tracking tools.'
    UNION ALL SELECT 40, 'To be completed by the owner', CONCAT('- Data controller and contact details: [to be completed]', CHAR(10), '- Legal basis for the processing: [to be completed]', CHAR(10), '- Data retention periods: [to be completed]', CHAR(10), '- Recipients and providers (hosting, email): [to be completed]', CHAR(10), '- Rights of the data subject and how to exercise them: [to be completed]')
) v ON v.sort_order = s.sort_order
WHERE s.page_key = 'privacy' AND @has_privacy = 0;

-- cookies
SET @has_cookies := (SELECT COUNT(*) FROM page_sections WHERE page_key = 'cookies');
INSERT INTO page_sections (page_key, sort_order, is_visible)
SELECT v.page_key, v.sort_order, v.is_visible FROM (
    SELECT 'cookies' AS page_key, 10 AS sort_order, 1 AS is_visible
    UNION ALL SELECT 'cookies', 20, 1
    UNION ALL SELECT 'cookies', 30, 1
) v
WHERE @has_cookies = 0;
INSERT INTO page_section_translations (section_id, locale, title, body)
SELECT s.id, 'it', v.title, v.body FROM page_sections s JOIN (
    SELECT 10 AS sort_order, 'Sito pubblico' AS title, 'Le pagine pubbliche e il modulo di richiesta non impostano cookie e non usano strumenti di tracciamento o di marketing.' AS body
    UNION ALL SELECT 20, 'Area riservata', 'L’area riservata al gestore usa un solo cookie tecnico di sessione, necessario all’accesso. Non riguarda i visitatori del sito.'
    UNION ALL SELECT 30, 'Aggiornamenti', 'Se in futuro verranno introdotti strumenti di analisi o altri cookie non tecnici, questa pagina sarà aggiornata e, dove necessario, verrà richiesto il consenso.'
) v ON v.sort_order = s.sort_order
WHERE s.page_key = 'cookies' AND @has_cookies = 0;
INSERT INTO page_section_translations (section_id, locale, title, body)
SELECT s.id, 'en', v.title, v.body FROM page_sections s JOIN (
    SELECT 10 AS sort_order, 'Public site' AS title, 'The public pages and the request form set no cookies and use no tracking or marketing tools.' AS body
    UNION ALL SELECT 20, 'Private area', 'The private area for the manager uses a single technical session cookie, needed to sign in. It does not concern visitors of the site.'
    UNION ALL SELECT 30, 'Updates', 'If analytics tools or other non-technical cookies are introduced in the future, this page will be updated and, where required, consent will be asked for.'
) v ON v.sort_order = s.sort_order
WHERE s.page_key = 'cookies' AND @has_cookies = 0;

-- home
SET @has_home := (SELECT COUNT(*) FROM page_sections WHERE page_key = 'home');
INSERT INTO page_sections (page_key, sort_order, is_visible)
SELECT v.page_key, v.sort_order, v.is_visible FROM (
    SELECT 'home' AS page_key, 10 AS sort_order, 0 AS is_visible
    UNION ALL SELECT 'home', 20, 0
) v
WHERE @has_home = 0;
INSERT INTO page_section_translations (section_id, locale, title, body)
SELECT s.id, 'it', v.title, v.body FROM page_sections s JOIN (
    SELECT 10 AS sort_order, '[DA VERIFICARE] Un agriturismo con piscina immerso nel verde' AS title, 'Titolo che il vecchio sito mostrava in cima alla home. Da verificare prima di usarlo (per esempio: la piscina c''è, ed è a disposizione degli ospiti?).' AS body
    UNION ALL SELECT 20, '[DA SCRIVERE] Idee di soggiorno', 'Traccia: una frase per ogni tipo di ospite. Per le famiglie. Per le coppie, con le terme. Per chi ama mangiare bene. Per chi cammina (per esempio sulla Via Francigena). Scrivi solo ciò che puoi garantire.'
) v ON v.sort_order = s.sort_order
WHERE s.page_key = 'home' AND @has_home = 0;

-- farm
SET @has_farm := (SELECT COUNT(*) FROM page_sections WHERE page_key = 'farm');
INSERT INTO page_sections (page_key, sort_order, is_visible)
SELECT v.page_key, v.sort_order, v.is_visible FROM (
    SELECT 'farm' AS page_key, 10 AS sort_order, 0 AS is_visible
    UNION ALL SELECT 'farm', 20, 0
    UNION ALL SELECT 'farm', 30, 0
) v
WHERE @has_farm = 0;
INSERT INTO page_section_translations (section_id, locale, title, body)
SELECT s.id, 'it', v.title, v.body FROM page_sections s JOIN (
    SELECT 10 AS sort_order, '[DA SCRIVERE] La storia dell''azienda agricola' AS title, 'Traccia: chi siete, da quanto tempo esiste l''azienda, come è nata l''idea dell''agriturismo, che cosa coltivate o allevate. Racconta con parole tue e non scrivere date o numeri che non puoi confermare.' AS body
    UNION ALL SELECT 20, '[DA SCRIVERE] I nostri prodotti', 'Traccia: quali prodotti dell''azienda gli ospiti possono assaggiare o acquistare, da dove vengono e se si vendono in sede. Indica solo ciò che c''è davvero.'
    UNION ALL SELECT 30, '[DA SCRIVERE] Informazioni pratiche', 'Traccia: Wi-Fi, culla o lettino, animali ammessi, piscina (se c''è: periodo e orari), parcheggio, ricarica per auto elettriche, negozi e servizi vicini. Una riga per ogni informazione, solo se è verificata.'
) v ON v.sort_order = s.sort_order
WHERE s.page_key = 'farm' AND @has_farm = 0;

-- around
SET @has_around := (SELECT COUNT(*) FROM page_sections WHERE page_key = 'around');
INSERT INTO page_sections (page_key, sort_order, is_visible)
SELECT v.page_key, v.sort_order, v.is_visible FROM (
    SELECT 'around' AS page_key, 10 AS sort_order, 0 AS is_visible
    UNION ALL SELECT 'around', 20, 0
    UNION ALL SELECT 'around', 30, 0
    UNION ALL SELECT 'around', 40, 0
    UNION ALL SELECT 'around', 50, 0
    UNION ALL SELECT 'around', 60, 0
    UNION ALL SELECT 'around', 70, 0
    UNION ALL SELECT 'around', 80, 0
) v
WHERE @has_around = 0;
INSERT INTO page_section_translations (section_id, locale, title, body)
SELECT s.id, 'it', v.title, v.body FROM page_sections s JOIN (
    SELECT 10 AS sort_order, '[DA VERIFICARE] Rilassati sulle colline di Salsomaggiore' AS title, 'Goditi un soggiorno immerso nella tranquillità della campagna parmense, con viste panoramiche che ti faranno sentire in armonia con la natura.' AS body
    UNION ALL SELECT 20, '[DA VERIFICARE] La nostra posizione', 'L''Agriturismo La Volta si trova sulle dolci colline della provincia di Parma, una zona ricca di bellezze naturali e storiche. Immerso nel verde, è il luogo ideale per chi desidera rilassarsi e godere di una vista incantevole, lontano dal caos cittadino.'
    UNION ALL SELECT 30, '[DA VERIFICARE] Terme Berzieri', 'Scopri il fascino delle Terme Berzieri, un luogo di benessere e storia, perfetto per una pausa rigenerante. Offrono trattamenti termali rigeneranti grazie alle acque di Salsomaggiore, rinomate per le proprietà curative e rilassanti.'
    UNION ALL SELECT 40, '[DA VERIFICARE] Scopri i Castelli', 'Visita i meravigliosi castelli della zona, testimoni di un passato ricco di storia e tradizione. Come ad esempio il castello di Tabiano, il castello di Vigoleno, Torrechiara...'
    UNION ALL SELECT 50, '[DA VERIFICARE] Parco dello Stirone', 'Esplora il Parco dello Stirone, un''area protetta ideale per passeggiate nella natura, birdwatching e scoprire la flora e la fauna locali.'
    UNION ALL SELECT 60, '[DA VERIFICARE] Busseto e luoghi Verdiani', 'Visita la città natale di Giuseppe Verdi, dove potrai ammirare il teatro a lui dedicato, la casa natale, Rocca Pallavicino e molte altre attrazioni legate al grande compositore.'
    UNION ALL SELECT 70, '[DA SCRIVERE] Come arrivare', 'Traccia: in auto (uscita autostradale e indicazioni dell''ultimo tratto), in treno (stazione più vicina e come proseguire), dove parcheggiare. Controlla le indicazioni su una mappa prima di scrivere.'
    UNION ALL SELECT 80, '[DA SCRIVERE] Distanze', 'Traccia: distanza e tempo in auto da terme, Parma, Fidenza, Busseto, castelli e stazione. Calcolale con una mappa: non stimarle a occhio.'
) v ON v.sort_order = s.sort_order
WHERE s.page_key = 'around' AND @has_around = 0;

INSERT IGNORE INTO schema_migrations (version) VALUES ('0013_content_import');
