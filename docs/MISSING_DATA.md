# Dati mancanti / decisioni di business aperte

Non compilare con valori inventati. Aggiorna questo file quando emergono informazioni mancanti.

| Voce | Stato | Valore / decisione fornita | Impatto | Fonte / nota |
|---|---|---|---|---|
| Prezzi definitivi | MANCANTE | — | Calcolo soggiorno | Da fornire dal titolare. Struttura pronta (migrazione 0003): il listino va inserito dall'admin, nessun prezzo è nel codice o nelle migrazioni. Senza listino le richieste restano "prezzo da confermare" |
| Periodi stagionali | MANCANTE | — | Pricing | Da fornire; vanno inseriti come periodi per appartamento. `PricingConfigService::coverageGaps` elenca le date ancora senza tariffa |
| Regole adulti | MANCANTE | — | Pricing | Da fornire: quanti adulti sono inclusi nella tariffa base e quanto costa ogni adulto in più (per notte o per soggiorno) |
| Regole bambini | MANCANTE | — | Pricing | Da fornire: quanti bambini gratis e quanto costano gli altri. Il sito legacy citava sconti per bambini 1-3 anni: non applicabili finché non si raccoglie l'età |
| Supplementi animali | MANCANTE | — | Pricing | Da fornire: importo, per notte o per soggiorno, quanti animali gratis, e limite per appartamento (`max_pets`; 0 = non ammessi) |
| Soggiorno minimo | DA DEFINIRE | — | Pricing/disponibilità | Solo se previsto. Convenzione tecnica confermata dall'utente il 2026-10-05: vale il minimo del periodo che contiene la data di arrivo; da confermare anche col titolare |
| Appartamenti gestiti da Novasol | MANCANTE | — | Disponibilità | Da fornire |
| Regole Novasol | MANCANTE | — | Disponibilità | Non implementare integrazione automatica ora |
| Traduzioni definitive EN | DA VERIFICARE | — | Contenuti | Correzione manuale possibile |
| Fotografie sostitutive/licenze | DA VERIFICARE | — | Pubblicazione | Sostituire provenienza dubbia |
| Parametri SMTP | MANCANTE | — | Email | Struttura pronta (Fase 4): `SMTP_HOST/PORT/ENCRYPTION/USERNAME/PASSWORD`, `MAIL_FROM_*`, `MAIL_ADMIN_ADDRESS`. Finché mancano le email restano in coda (Admin > Email) e le prenotazioni non ne risentono. Inserire solo in environment/hosting |
| Informazioni legali definitive | DA VERIFICARE | — | Privacy/cookie | Verifica titolare/consulente |
| Revoca App Password Gmail committata | FORNITO | revocata dal titolare | Sicurezza | Audit 2026-10-05: `src/EmailStatus/.env` tracciato con credenziali reali; revoca su account Google, non eseguibile dall'agente |
| Contenuto Firestore `prenotazioni` (possibili dati carta/personali) | FORNITO | verificato dal titolare il 2026-10-05 (esito non dettagliato) | Sicurezza/privacy | Audit 2026-10-05: `Pagamenti.jsx` salva campi carta su Firestore; cancellazione solo con autorizzazione |
| Regole Firestore / utenti Firebase Auth registrati / dismissione progetto Firebase | DA VERIFICARE | Firebase verificato dal titolare; dismissione del progetto da decidere | Sicurezza/privacy | Audit 2026-10-05 |
| Capienza, camere, letti per appartamento | MANCANTE | — | Appartamenti/disponibilità | Descrizioni legacy indicative; limite 6 persone hardcoded non confermato |
| Fotografie proprie per ciascun appartamento | MANCANTE | — | Pagine appartamento | Gallerie legacy riusano la stessa foto per più appartamenti |
| Hero image propria | MANCANTE | — | Home | Hero attuale hotlinkata da un sito terzo e non raffigura La Volta |
| Origine foto 1024×651 (`agri1`, `appartamento6/8/9/10`, `piscina1/2`) e `agri5/6/7.JPG` | DA VERIFICARE | — | Immagini | Audit 2026-10-05 |
| Email di contatto ufficiale | DA VERIFICARE | — | Contatti/SEO | Legacy: `.com` (ContactUs, SPEC) vs `.it` (footer DoveSiamo) |
| Telefoni, indirizzo completo, P.IVA/REA/ragione sociale | DA VERIFICARE | — | Contatti/SEO/legale | Presenti in `ContactUs.jsx`, da confermare |
| Numero WhatsApp | MANCANTE | — | WhatsApp | Probabilmente il cellulare in `ContactUs.jsx`, da confermare |
| Orari check-in/check-out | DA VERIFICARE | — | Appartamenti/email | Legacy: consegna 11:00–18:00, rilascio entro 9:00 |
| Servizio "affitto sala per eventi" | DA VERIFICARE | — | Contenuti | Presente tra i motivi di contatto legacy |
| Valutazioni a stelle per appartamento | DA VERIFICARE | — | Contenuti | Fonte ignota; non pubblicare senza fonte |
| Hosting di produzione (versione PHP, mod_rewrite, cron) | DA DEFINIRE | — | Architettura/release | Requisiti minimi: PHP 8.1+ con pdo_mysql, MySQL 5.7+/MariaDB 10.3+, Apache con mod_rewrite e .htaccess (vedi `docs/COMMANDS.md`) |

## Regola

Se una feature dipende da una di queste informazioni, implementa la struttura configurabile e usa un placeholder chiaramente identificato solo dove previsto dalla specifica. Non trasformare un placeholder in dato reale senza fonte.


## Come aggiornare questo file

Usa stati coerenti: `MANCANTE`, `DA DEFINIRE`, `DA VERIFICARE`, `FORNITO`.

Quando un'informazione viene fornita, registra la fonte/nota e la data senza cancellare la storia utile. Non inserire segreti reali (es. password SMTP); registra soltanto che sono disponibili tramite il canale/configurazione appropriato.
| Tassa di soggiorno | MANCANTE | — | Pricing/legale | Non implementata (regole comunali, esenzioni): richiede dati e verifica del titolare/Comune; la struttura attuale non la calcola |
| Sconti percentuali e per età dei bambini | MANCANTE | — | Pricing | Esclusi dalla Fase 2B per scelta confermata: servono regole di arrotondamento e, per l'età, un campo età nella richiesta |
| Supplementi opzionali (lettino, letto aggiunto, pulizia infrasettimanale) | MANCANTE | — | Pricing/form | Rinviati: il form non può ancora selezionarli; importi non confermati (legacy: lettino 10 euro/giorno, letto aggiuntivo 20 euro, pulizia infrasettimanale 10 euro — NON validi) |
| Pulizia finale e altri supplementi obbligatori | MANCANTE | — | Pricing | Il legacy citava 30 euro di pulizia finale: non confermato. Va inserito come regola `stay` per soggiorno |
| Limiti bambini/animali per appartamento (`max_children`, `max_pets`) | MANCANTE | — | Disponibilità/form | Colonne vuote = nessun limite. Da compilare per appartamento |
| Sconti soggiorni lunghi / offerte speciali | MANCANTE | — | Pricing | Il legacy citava formule da concordare: non implementate |
| Testi definitivi delle email (notifica al gestore, conferma, rifiuto, bozza di cancellazione) in IT e EN | DA VERIFICARE | testi provvisori e sobri in `app/Mail/MessageBuilder.php` e `CancellationDraft.php` | Email | Da approvare dal titolare: formula di saluto, firma, indirizzo e telefono, istruzioni di arrivo, politica di cancellazione. Gli orari di arrivo/partenza compaiono solo se configurati per l'appartamento |
| Numero WhatsApp dell'agriturismo (`WHATSAPP_NUMBER`) | MANCANTE | — | WhatsApp | Il pulsante pubblico è implementato (Fase 5, pagine contatti, appartamento e piè di pagina) e compare solo quando il numero è configurato. **Dal prompt 18 si inserisce da Admin → Impostazioni** (campo WhatsApp); `WHATSAPP_NUMBER` in `.env` resta come riserva |
| Recapiti pubblici: telefono, email, indirizzo (`PUBLIC_PHONE`, `PUBLIC_EMAIL`, `PUBLIC_ADDRESS`) | MANCANTE | — | Contatti | Fase 5: le pagine li mostrano solo se configurati (oggi la pagina Contatti dice che saranno pubblicati). Vedi anche "Email di contatto ufficiale" e "Telefoni, indirizzo completo" sopra. **Dal prompt 18 si inseriscono da Admin → Impostazioni** (telefono fisso e cellulare separati, email, indirizzo); le variabili `.env` sono solo una riserva per i campi lasciati vuoti (decisione D4 del prompt 16: da togliere in futuro, vedi `TODO`) |
| Testi delle pagine "L'agriturismo" e "Dintorni" (IT e EN) | MANCANTE | — | Contenuti | Fase 5: le pagine mostrano "i testi saranno inseriti a cura del titolare". Nessun testo legacy è stato riusato senza verifica. Si modificano in `content/it.php` e `content/en.php` |
| Servizi di ciascun appartamento (IT/EN) | MANCANTE | — | Pagine appartamento | Review finale: il campo esiste (Admin → Appartamenti, una voce per riga) ma nessun servizio è stato inserito; il legacy ne elencava alcuni (piscina, posto auto, terrazzo…) **non verificati** |
| Descrizione, regole, capienza, camere, orari e prezzo indicativo di ciascun appartamento | MANCANTE | — | Pagine appartamento | Si inseriscono dall'admin (Appartamenti); le pagine pubbliche omettono ciò che è vuoto |
| Testi definitivi di privacy e cookie policy | DA VERIFICARE | bozze marcate in `content/it.php`/`en.php` | Privacy/cookie | Da completare a cura del titolare o di un consulente: titolare del trattamento, base giuridica, tempi di conservazione, destinatari, diritti. La cookie policy descrive solo ciò che il sito fa oggi (nessun cookie per i visitatori) |
| Fotografie con provenienza verificata, foto per ciascun appartamento, hero propria, testo alternativo IT/EN | MANCANTE | — | Immagini | Fase 6: markup responsive e script pronti ma nessuna foto pubblicata (`docs/IMAGES.md`); la gestione foto nel DB/admin verrà fatta quando ci sarà il set verificato |
| Immagine per le anteprime social (`og:image`) | MANCANTE | — | SEO | Serve una foto verificata; finché manca non viene emessa |
| Periodo di conservazione dei dati personali (`DATA_RETENTION_MONTHS`) | DA DEFINIRE | — | Privacy | Fase 7: lo strumento esiste (`php bin/privacy.php purge --months=N`, simulazione di default) ma la durata la decide il titolare (con il consulente). Finché è vuota nessuna pulizia automatica; il comando va lanciato a mano (o da cron) |
| Attivazione HSTS in produzione (`HSTS_MAX_AGE`, solo con `APP_URL` https) | DA DEFINIRE | predefinito 180 giorni, spento su HTTP | Sicurezza | Attivarlo solo quando HTTPS funziona su tutto il dominio |
| `APP_SECRET` di produzione | DA DEFINIRE | — | Sicurezza | Valore casuale lungo per firmare i token dei moduli pubblici. Se manca viene derivato dalle credenziali DB (funziona, ma conviene impostarlo) |
| Prefisso internazionale predefinito per i numeri senza prefisso | FORNITO | 39 (Italia) | WhatsApp | Confermato dall'utente il 2026-10-06; configurabile con `WHATSAPP_DEFAULT_COUNTRY_CODE` |
| Capacità dell'hosting per le email (PHP-FPM, cron, estensioni curl/openssl, caricamento della cartella `vendor/`) | DA DEFINIRE | — | Email/release | Con PHP-FPM l'invio avviene dopo la chiusura della risposta; senza, in linea con timeout di 10 s. Il cron è facoltativo (`bin/send-queued-mail.php`) |
| Verifica di consegna reale (TLS/STARTTLS con certificato vero, autenticazione con il provider, SPF/DKIM, finire o no nello spam) | NON ESEGUITA | — | Email | Richiede le credenziali SMTP reali. Checklist in `docs/TEST_REPORT.md`. Nessuna modifica a DNS/posta senza autorizzazione |
| Email di "richiesta ricevuta" al cliente | NON PREVISTA | — | Email | Scelta confermata dall'utente il 2026-10-06: la SPEC prevede solo la notifica al gestore e conferma/rifiuto al cliente |
| Minimo 2 persone per appartamento (regola attivabile o disattivabile) | FORNITO | Minimo 2 persone per appartamento, come regola attivabile o disattivabile; quando è spenta vale il minimo attuale di 1 adulto | Prenotazioni/pricing | Fonte: utente, 2026-10-07. Implementazione nel prompt 23, con le domande di dettaglio (chi conta nelle 2 persone, stato iniziale, prenotazioni manuali, neonati) ancora aperte, incluso dove si attiva la regola (D3) |
| Paesi di provenienza degli ospiti (per decidere una terza lingua) | DA VERIFICARE | — | Contenuti/lingue | Prompt 16, D7 = A: nessuna terza lingua per ora. Il titolare controlla dai dati di Booking/Novasol da quali paesi arrivano gli ospiti; se prevale una lingua (per esempio il tedesco) si valuta nel giro di prompt successivo al lancio |
| Estensioni PHP dell'hosting: `gd` con JPEG e WebP, `exif`, `zip`, `fileinfo` | DA DEFINIRE | Prompt 19: la libreria foto richiede `gd` con JPEG (WebP consigliato) e `fileinfo`; `exif` non serve; `zip` serve al backup (prompt 27) | Foto/backup (prompt 19, 27) | Senza GD il caricamento delle foto viene rifiutato con un messaggio chiaro; senza `zip` il backup contiene solo il database. Si verifica con il fornitore di hosting prima di sceglierlo; il controllo automatico arriva nei prompt 26 e 28 |
| Conferma del titolare: la copia delle foto è un "master" ridotto senza dati di posizione, non il file originale | FORNITO | Confermato dall'utente in chat il 2026-10-10 (prompt 19): la copia è un master ridotto senza dati di posizione; l'originale resta al titolare | Foto (SPEC §23) | Il design (D5 = B) non conserva il file grezzo perché contiene GPS e modello del telefono; la SPEC §23 chiede di "mantenere gli originali delle immagini corrette". Si interpreta come: l'originale resta al titolare, sul suo telefono o computer. Da riconfermare all'inizio del prompt 19 |
| Servizi di ciascun appartamento (assegnazione e conferma del catalogo) | MANCANTE | — | Pagine appartamento | Prompt 20 (D1 = B): il catalogo del vecchio sito (piscina, posto auto, terrazzo o portico, televisione, barbecue, animali ammessi, ricarica auto elettriche) è in Admin → Servizi **tutto non attivo**; il titolare attiva solo le voci vere e le assegna a ogni appartamento. Nulla è pubblico senza questa conferma; le etichette inglesi sono provvisorie |
| Piano e «accessibile senza scale» di ciascun appartamento | MANCANTE | — | Pagine appartamento | Prompt 20 (D3): campi nuovi nella scheda appartamento, vuoti. «Accessibile senza scale» va dichiarato solo dopo una verifica di persona (nessun gradino dall'auto all'ingresso e dentro l'appartamento); «Non indicato» non mostra nulla |
| Descrizione breve (IT/EN) e foto di ciascun appartamento | MANCANTE | — | Schede, pagine appartamento | Prompt 20 (D4): campo facoltativo di 160 caratteri; le foto si scelgono dalla libreria (Admin → Foto) nella scheda di ogni appartamento. Finché mancano, le pagine mostrano il segnaposto di prima |
| Orari in cui si risponde al telefono (IT/EN) | MANCANTE | — | Contatti | Prompt 18 (D8): campo facoltativo in Admin → Impostazioni; se vuoto non compare. Se manca l'inglese non compare sulle pagine inglesi |
| Ragione sociale, Partita IVA, REA | MANCANTE | — | Legale/piè di pagina | Prompt 18 (D2): campi in Admin → Impostazioni, nel piè di pagina di tutte le pagine solo se compilati. Da confermare con il consulente quali sono obbligatori sul sito |
| Link: Google Maps, TripAdvisor, recensioni Google, Instagram, Facebook | MANCANTE | — | Contatti/fiducia | Prompt 18 (D3, D4, D9): sei campi facoltativi `https://` in Admin → Impostazioni; nessun link, widget o recensione copiata senza fonte. Senza link Maps il sito costruisce il link dall'indirizzo |
| Orari comuni di arrivo/partenza e regole della casa valide per tutti gli appartamenti (IT/EN) | MANCANTE | — | Appartamenti/email | Prompt 18 (D5): valori comuni in Admin → Impostazioni; l'appartamento che ha i suoi vince. Le regole inglesi, se mancano, non compaiono sulle pagine inglesi. Legacy: consegna 11:00–18:00, rilascio entro 9:00 (non confermati) |
| Avviso su tutte le pagine (testo IT/EN, data di fine) | NON NECESSARIO ORA | — | Comunicazione | Prompt 18 (D7): funzione pronta e spenta; il testo lo scrive il titolare quando serve (es. chiusure) |
