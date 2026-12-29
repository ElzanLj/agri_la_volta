# Dati mancanti / decisioni di business aperte

Non compilare con valori inventati. Aggiorna questo file quando emergono informazioni mancanti.

| Voce | Stato | Valore / decisione fornita | Impatto | Fonte / nota |
|---|---|---|---|---|
| Prezzi definitivi | MANCANTE | — | Calcolo soggiorno | Da fornire dal titolare. Struttura pronta (migrazione 0003): il listino va inserito dall'admin, nessun prezzo è nel codice o nelle migrazioni. Senza listino le richieste restano "prezzo da confermare" |
| Periodi stagionali | MANCANTE | — | Pricing | Da fornire; vanno inseriti come periodi per appartamento. `PricingConfigService::coverageGaps` elenca le date ancora senza tariffa |
| Regole adulti | MANCANTE | — | Pricing | Da fornire: quanti adulti sono inclusi nella tariffa base e quanto costa ogni adulto in più (per notte o per soggiorno) |
| Regole bambini | MANCANTE | — | Pricing | Da fornire: quanti bambini gratis e quanto costano gli altri. Il sito legacy citava sconti per bambini 1-3 anni: non applicabili finché non si raccoglie l'età |
| Supplementi animali | MANCANTE | — | Pricing | Da fornire: importo, per notte o per soggiorno, quanti animali gratis, e limite per appartamento (`max_pets`; 0 = non ammessi) |
| Soggiorno minimo | DA DEFINIRE | — | Pricing/disponibilità | Solo se previsto. Convenzione tecnica confermata dall'utente il 2026-10-05: vale il minimo del periodo che contiene la data di arrivo; **superata dal prompt 23 (D6 = B): vale il più alto tra i periodi attraversati**; da confermare anche col titolare |
| Appartamenti gestiti da Novasol | MANCANTE | — | Disponibilità | Da fornire |
| Regole Novasol | MANCANTE | — | Disponibilità | Non implementare integrazione automatica ora |
| Traduzioni definitive EN | DA VERIFICARE | — | Contenuti | Correzione manuale possibile |
| Fotografie sostitutive/licenze | DA VERIFICARE | — | Pubblicazione | Sostituire provenienza dubbia |
| Parametri SMTP | MANCANTE | — | Email | Struttura pronta (Fase 4): `SMTP_HOST/PORT/ENCRYPTION/USERNAME/PASSWORD`, `MAIL_FROM_*`, `MAIL_ADMIN_ADDRESS`. Finché mancano le email restano in coda (Admin > Email) e le prenotazioni non ne risentono. Inserire solo in environment/hosting (WordPress: costanti `LAVOLTA_*` in `wp-config.php`) |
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
| Hosting di produzione (versione PHP, mod_rewrite, cron) | SCELTO, DA VERIFICARE | Serverplan Startup WordPress (2026-12-29) | Architettura/release | Requisiti minimi del sito WordPress (decisione del 2026-12-26): PHP 8.2+ con pdo_mysql, MariaDB 10.6+/MySQL 8, Apache o LiteSpeed con mod_rewrite e .htaccess (vedi `docs/COMMANDS.md`) |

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
| Testi delle pagine "L'agriturismo" e "Dintorni" (IT e EN) | MANCANTE | — | Contenuti | Fase 5: le pagine mostrano "i testi saranno inseriti a cura del titolare". Nessun testo legacy è stato riusato senza verifica. Nel sito WordPress i testi delle pagine vengono dalle tabelle delle pagine (importazione 0013) con ripiego su `content/*.php`. Dalla fase WP 6 i testi stanno nelle pagine di WordPress e si modificano dall'editor (Sito › Pagine) |
| Servizi di ciascun appartamento (IT/EN) | MANCANTE | — | Pagine appartamento | Review finale: il campo esiste (Admin → Appartamenti, una voce per riga) ma nessun servizio è stato inserito; il legacy ne elencava alcuni (piscina, posto auto, terrazzo…) **non verificati** |
| Descrizione, regole, capienza, camere, orari e prezzo indicativo di ciascun appartamento | MANCANTE | — | Pagine appartamento | Si inseriscono dall'admin (Appartamenti); le pagine pubbliche omettono ciò che è vuoto |
| Testi definitivi di privacy e cookie policy | DA VERIFICARE | bozze marcate in `content/it.php`/`en.php` | Privacy/cookie | Da completare a cura del titolare o di un consulente: titolare del trattamento, base giuridica, tempi di conservazione, destinatari, diritti. La cookie policy descrive solo ciò che il sito fa oggi (nessun cookie per i visitatori) |
| Fotografie con provenienza verificata, foto per ciascun appartamento, hero propria, testo alternativo IT/EN | MANCANTE | — | Immagini | La gestione c'è (prompt 19–20 e, nel sito WordPress, fase WP 6: Sito › Foto, gallerie, foto delle sezioni e della home); mancano le foto verificate del titolare |
| Immagine per le anteprime social (`og:image`) | MANCANTE | — | SEO | Serve una foto verificata; finché manca non viene emessa |
| Periodo di conservazione dei dati personali (`DATA_RETENTION_MONTHS`) | DA DEFINIRE | — | Privacy | Fase 7: lo strumento esiste (`php bin/privacy.php purge --months=N`, simulazione di default) ma la durata la decide il titolare (con il consulente). Finché è vuota nessuna pulizia automatica; il comando va lanciato a mano (o da cron) |
| Attivazione HSTS in produzione (`HSTS_MAX_AGE`, solo con `APP_URL` https) | DA DEFINIRE | predefinito 180 giorni, spento su HTTP | Sicurezza | Attivarlo solo quando HTTPS funziona su tutto il dominio |
| `LAVOLTA_SECRET` di produzione (in `wp-config.php`; nel vecchio sito `APP_SECRET`) | DA DEFINIRE | — | Sicurezza | Valore casuale lungo per firmare i token dei moduli pubblici. Se manca viene derivato dalle credenziali DB (funziona, ma conviene impostarlo) |
| Testo «Tutti i campi sono obbligatori» del passo 1 della richiesta | DA VERIFICARE | testo attuale mantenuto | Modulo pubblico | Bambini e animali si possono lasciare vuoti: il titolare deve rivedere la frase (IT/EN) |
| Informativa breve nei moduli (SPEC §32) | DA VERIFICARE | solo la casella di consenso con il link all'informativa | Privacy | Da confermare col consulente insieme al testo del consenso |
| Prefisso internazionale predefinito per i numeri senza prefisso | FORNITO | 39 (Italia) | WhatsApp | Confermato dall'utente il 2026-10-06; configurabile con `WHATSAPP_DEFAULT_COUNTRY_CODE` |
| Capacità dell'hosting per le email (PHP-FPM, cron, estensioni curl/openssl, caricamento della cartella `vendor/`) | DA DEFINIRE | — | Email/release | Con PHP-FPM l'invio avviene dopo la chiusura della risposta; senza, in linea con timeout di 10 s. Il cron è facoltativo (`bin/send-queued-mail.php`) |
| Verifica di consegna reale (TLS/STARTTLS con certificato vero, autenticazione con il provider, SPF/DKIM, finire o no nello spam) | NON ESEGUITA | — | Email | Richiede le credenziali SMTP reali. Checklist in `docs/TEST_REPORT.md`. Nessuna modifica a DNS/posta senza autorizzazione |
| Email di "richiesta ricevuta" al cliente | NON PREVISTA | — | Email | Scelta confermata dall'utente il 2026-10-06: la SPEC prevede solo la notifica al gestore e conferma/rifiuto al cliente |
| Minimo 2 persone per appartamento (regola attivabile o disattivabile) | FORNITO e IMPLEMENTATO | Minimo 2 persone per appartamento, come regola attivabile o disattivabile; quando è spenta vale il minimo attuale di 1 adulto | Prenotazioni/pricing | Fonte: utente, 2026-10-07. Prompt 23: per appartamento (casella + numero), adulti + bambini, **accesa con 2 sui sei appartamenti** dalla migrazione `0014`; si spegne o si cambia da Admin → Appartamenti |
| Condizioni di cancellazione e di pagamento (IT/EN) | MANCANTE | — | Impostazioni | Prompt 23: Admin → Impostazioni → Prenotazioni. Compaiono nel riepilogo e nell'email di conferma. **Da far verificare a un consulente.** Niente coordinate bancarie (si comunicano a mano) |
| Nota sulla tassa di soggiorno (IT/EN), se il Comune la applica | MANCANTE | — | Impostazioni | Una frase, per esempio «tassa di soggiorno esclusa, da pagare in struttura». Chiedere al Comune se e quanto |
| Preavviso minimo per l'arrivo | DECISO (1 giorno) | 1 giorno (D7 B) | Impostazioni | Si cambia in Admin → Impostazioni (0 = anche oggi, massimo 30) |
| Prezzo «Da X a notte» di ogni appartamento | MANCANTE | — | Appartamenti | Prompt 23: se è più basso della tariffa più bassa attiva l'admin lo segnala dopo il salvataggio |
| Paesi di provenienza degli ospiti (per decidere una terza lingua) | DA VERIFICARE | — | Contenuti/lingue | Prompt 16, D7 = A: nessuna terza lingua per ora. Il titolare controlla dai dati di Booking/Novasol da quali paesi arrivano gli ospiti; se prevale una lingua (per esempio il tedesco) si valuta nel giro di prompt successivo al lancio |
| Estensioni PHP dell'hosting: `gd` con JPEG e WebP, `exif`, `zip`, `fileinfo` | DA DEFINIRE | Prompt 19: la libreria foto richiede `gd` con JPEG (WebP consigliato) e `fileinfo`; `exif` non serve; `zip` serve al backup (prompt 27) | Foto/backup (prompt 19, 27) | Senza GD il caricamento delle foto viene rifiutato con un messaggio chiaro; senza `zip` il backup contiene solo il database. Si verifica con il fornitore di hosting prima di sceglierlo; il controllo automatico arriva nei prompt 26 e 28 |
| Conferma del titolare: la copia delle foto è un "master" ridotto senza dati di posizione, non il file originale | FORNITO | Confermato dall'utente in chat il 2026-10-10 (prompt 19): la copia è un master ridotto senza dati di posizione; l'originale resta al titolare | Foto (SPEC §23) | Il design (D5 = B) non conserva il file grezzo perché contiene GPS e modello del telefono; la SPEC §23 chiede di "mantenere gli originali delle immagini corrette". Si interpreta come: l'originale resta al titolare, sul suo telefono o computer. Da riconfermare all'inizio del prompt 19 |
| Servizi di ciascun appartamento (assegnazione e conferma del catalogo) | MANCANTE | — | Pagine appartamento | Prompt 20 (D1 = B): il catalogo del vecchio sito (piscina, posto auto, terrazzo o portico, televisione, barbecue, animali ammessi, ricarica auto elettriche) è in Admin → Servizi **tutto non attivo**; il titolare attiva solo le voci vere e le assegna a ogni appartamento. Nulla è pubblico senza questa conferma; le etichette inglesi sono provvisorie |
| Piano e «accessibile senza scale» di ciascun appartamento | MANCANTE | — | Pagine appartamento | Prompt 20 (D3): campi nuovi nella scheda appartamento, vuoti. «Accessibile senza scale» va dichiarato solo dopo una verifica di persona (nessun gradino dall'auto all'ingresso e dentro l'appartamento); «Non indicato» non mostra nulla |
| Descrizione breve (IT/EN) e foto di ciascun appartamento | MANCANTE | — | Schede, pagine appartamento | Prompt 20 (D4): campo facoltativo di 160 caratteri; le foto si scelgono dalla libreria (Admin → Foto) nella scheda di ogni appartamento. Finché mancano, le pagine mostrano il segnaposto di prima |
| Testi delle pagine (agriturismo, dintorni, introduzioni, titoli e descrizioni per Google, IT/EN) e foto principale della home | MANCANTE | — | Pagine | Prompt 21: Admin → Pagine; finché mancano, il sito mostra i testi di prima («i testi saranno inseriti a cura del titolare»). Il vecchio sito aveva presentazione, castelli, terme, Parco dello Stirone e Busseto: **dal prompt 22 sono in Admin → Pagine → Dintorni come sezioni nascoste «[DA VERIFICARE]»** (testo del vecchio sito, mai controllato; si pubblicano togliendo la scritta dal titolo dopo averlo verificato) |
| Contenuti nuovi da scrivere: **Come arrivare** (auto, treno, uscita autostradale), **Distanze** (terme, Parma, Fidenza, Busseto, castelli, stazione: da calcolare su una mappa, non stimare), **Informazioni pratiche** (Wi-Fi, culla, animali, piscina, parcheggio, ricarica auto, negozi vicini), **Idee di soggiorno** (famiglie, coppie e terme, buongustai, camminatori e Via Francigena), **Storia dell'azienda** e **Prodotti** | MANCANTE | — | Pagine | Prompt 22: sono già pronte in Admin → Pagine come sezioni nascoste «[DA SCRIVERE]» con una traccia. Scrivere solo ciò che è vero e verificato; poi togliere la scritta «[DA SCRIVERE]» dal titolo e mostrare la sezione. Dopo 30 giorni la voce diventa rossa in Pagine |
| Titolo della home del vecchio sito («un agriturismo con piscina…») | DA VERIFICARE | — | Home | Prompt 22: sezione nascosta della home; verificare che la piscina esista e sia per gli ospiti |
| Testo definitivo di privacy e cookie (titolare del trattamento, base giuridica, conservazione, destinatari, diritti) e spegnimento dell'avviso «Bozza» | MANCANTE | — | Legale | Prompt 21: Admin → Pagine → Privacy / Cookie, sezioni e spunta «Bozza» (nasce accesa). Il testo va verificato dal titolare o da un consulente; la cookie policy deve descrivere ciò che il sito fa davvero |
| Orari in cui si risponde al telefono (IT/EN) | MANCANTE | — | Contatti | Prompt 18 (D8): campo facoltativo in Admin → Impostazioni; se vuoto non compare. Se manca l'inglese non compare sulle pagine inglesi |
| Ragione sociale, Partita IVA, REA | MANCANTE | — | Legale/piè di pagina | Prompt 18 (D2): campi in Admin → Impostazioni, nel piè di pagina di tutte le pagine solo se compilati. Da confermare con il consulente quali sono obbligatori sul sito |
| Link: Google Maps, TripAdvisor, recensioni Google, Instagram, Facebook | MANCANTE | — | Contatti/fiducia | Prompt 18 (D3, D4, D9): sei campi facoltativi `https://` in Admin → Impostazioni; nessun link, widget o recensione copiata senza fonte. Senza link Maps il sito costruisce il link dall'indirizzo |
| Orari comuni di arrivo/partenza e regole della casa valide per tutti gli appartamenti (IT/EN) | MANCANTE | — | Appartamenti/email | Prompt 18 (D5): valori comuni in Admin → Impostazioni; l'appartamento che ha i suoi vince. Le regole inglesi, se mancano, non compaiono sulle pagine inglesi. Legacy: consegna 11:00–18:00, rilascio entro 9:00 (non confermati) |
| Avviso su tutte le pagine (testo IT/EN, data di fine) | NON NECESSARIO ORA | — | Comunicazione | Prompt 18 (D7): funzione pronta e spenta; il testo lo scrive il titolare quando serve (es. chiusure) |
| Revisione inglese dei nuovi testi della home | DA VERIFICARE | testo italiano approvato (mockup); inglese tradotto in `wordpress/wp-content/plugins/lavolta-core/content/en.php` | Contenuti | Fase WP 4: sottotitolo, pulsante "Search" e i tre riquadri (`home.subtitle`, `home.search`, `home.point.*`) sono da rivedere |

## Sito WordPress, fase WP 7: che cosa manca per la messa in linea (2026-12-28)

| Dato o decisione | Di chi | Note |
|---|---|---|
| Hosting, verificato rispetto ai requisiti di `WORDPRESS_INSTALLAZIONE.md` §1 | titolare | |
| Credenziali SMTP, indirizzo del gestore, prova di consegna reale | titolare | |
| Periodo di conservazione dei dati (`LAVOLTA_DATA_RETENTION_MONTHS`) | titolare | finché manca non si anonimizza nulla da solo |
| Testi inglesi della home; «Tutti i campi sono obbligatori» al passo 1 | titolare | |
| Backup: chi, dove, ogni quanto | titolare | |
| Quando accendere HSTS | titolare | |
| Prove manuali (`MANUAL_CHECKLIST.md`) e chi fa il controllo mensile | titolare | |
| Testi di privacy e cookie, foto con provenienza, listino, recapiti | titolare | bloccano la messa in linea |
| Consenso alla modifica di SPEC §1 («GD (JPEG; WebP consigliato)», più `zip`) | utente | in attesa del consenso |
| Consenso alla modifica di SPEC §30 (le foto sono registrate in una tabella del plugin) | utente | in attesa del consenso |
| Archivio del vecchio `app/` | utente | aperto |

## Sito WordPress, fase WP 6 (2026-12-28)

| Dato | Stato | Note |
|---|---|---|
| Testi dal vecchio database locale: telefoni, orari del telefono, partita IVA, REA, avviso attivo, una sezione di «Dintorni» resa visibile | DA VERIFICARE | Trovati col controllo in sola lettura; `wp lavolta import legacy --dry-run` li elenca per nome. L'importazione (`--apply`) la decide l'utente |
| Testo da mostrare al posto di «Fotografia in arrivo» al passo 2 della richiesta, che compare anche per gli appartamenti che hanno foto | RISOLTO | Fase WP 7: al passo 2 si vede la copertina; il segnaposto resta solo senza foto |

## Sito WordPress, fase WP 8 (2026-12-29)

| Dato o decisione | Di chi | Note |
|---|---|---|
| Recapiti e dati aziendali del mockup (indirizzo, telefoni, email, ragione sociale, P.IVA, REA, CIN) | titolare | accettati dall'utente come contenuto del sito; si inseriscono in Impostazioni e vanno confermati prima della messa in linea |
| Cellulare: nel mockup 335 676 1181, nel sito vecchio 338 577 2918 | titolare | usato quello del mockup (domanda 24) |
| Foto e video con provenienza e permesso | titolare | quelli del mockup entrano solo nel sito di sviluppo, segnati «da verificare» |
| Testi nuovi del modulo e delle pagine, soprattutto l'inglese | titolare | elenco nel rapporto della fase e in `content/en.php` |
| Capienze: nello sviluppo solo Mimosa e Viola (4) | titolare | le altre restano vuote |
| Listino | titolare | i prezzi del mockup non si caricano |
