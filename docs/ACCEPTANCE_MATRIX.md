# Matrice criteri di accettazione — sito WordPress

Aggiornata il 2026-12-28 (fase WP 7). Sostituisce la matrice del vecchio sito PHP (recuperabile dalla cronologia Git).

Stati: **PASS** = test automatico verde nella suite finale della fase (esiti in `docs/WORDPRESS_FASE7_TEST.md`) o comando registrato lì; **PARZIALE** = manca una prova manuale o un dato; **NOT RUN** = non eseguito; **RISCHIO** = accettato dall'utente; **APERTO** = serve una decisione. Nessuna prova manuale è stata eseguita. I nomi sono quelli dei test in `wordpress/wp-content/plugins/lavolta-core/tests/`.

| # | Requisito | Evidenza | Stato |
|---|---|---|---|
| 1–2 | Nessun pagamento né dato carta | `ScopeTest` | PASS |
| 3 | Nessun account ospite | `ScopeTest`, `AdminAccessTest`, `NoSessionTest` | PASS |
| 4 | Richiesta mai «confermata» | `ScopeTest`, `EndToEndTest` | PASS |
| 5 | Solo l'amministratore conferma | `EndToEndTest`, `AdminAccessTest` | PASS |
| 6 | Nessuna sovrapposizione | `ConcurrencyTest`, `AvailabilityTest` | PASS (MariaDB; MySQL 8 NOT RUN) |
| 7 | Disponibilità ricontrollata | `RequestFlowTest`, `EndToEndTest` | PASS |
| 8 | Prezzo calcolato dal server | `PriceCalculator*Test`, `PublicRequestFlowTest` | PASS (listino: titolare) |
| 9 | Tariffe senza codice | `PricingPageTest` | PASS |
| 10 | Adulti, bambini, animali | `PriceCalculatorTest`, `PricingIntegrationTest` | PASS |
| 11 | Prenotazioni esterne | `BookingsPageTest` | PASS |
| 12 | La cancellazione libera le date | `BookingsPageTest`, `BlocksCancellationTest` | PASS |
| 13 | Bozza di cancellazione | `AdminMailTest` | PASS |
| 14 | SMTP guasto non perde la richiesta | `RequestFlowMailTest`, `MailResilienceTest`; prova di installazione | PASS; consegna reale NOT RUN |
| 15 | Amministrazione protetta | `AdminAccessTest`, `AdminCsrfTest`, `AdminSessionTest`, `HardeningTest` | PASS |
| 16 | Storico | `OperationsPagesTest` | PASS |
| 17 | IT/EN | `PublicPagesTest`, `HreflangTest`, `FlowLanguageSwitchTest` | PASS; testi inglesi della home: titolare |
| 18 | Tastiera | `PublicSeoTest` | PARZIALE (manuale NOT RUN) |
| 19 | Responsive | `PublicSeoTest` | PARZIALE (telefono NOT RUN) |
| 20 | Immagini ottimizzate | `ImageSetTest` (anche senza WebP), `MediaUnitTest` (anche senza GD), `ExifStrippingHttpTest` | PASS |
| 21 | Foto dubbie segnalate | `MediaAdminTest`, `UploadEntrancesTest` | PASS; foto vere: titolare |
| 22 | Pagina per appartamento | `PublicPagesTest`, `PublicSeoTest` | PASS |
| 23 | CSV | `AdminExportTest` | PASS |
| 24 | Hosting condiviso | prova di installazione in Docker | PARZIALE (hosting reale NOT RUN) |
| 25 | Nessun provider obbligatorio | `ArchitectureGuardTest`, `ScopeTest` (plugin senza dipendenze) | PASS |
| 26 | README e configurazione | `README.md`, guide WordPress, esempio di configurazione, `PackageTest` | PASS (nessun hosting reale) |
| 27 | Nessun servizio esterno toccato | nessun deploy, DNS o invio reale | PASS |
| §1 | Requisiti, cron, cache | `ProductionCheckTest`, `SiteHealthHttpTest`, `RequestFlowCacheTest` | PASS; cache dell'hosting NOT RUN |
| §19 | WhatsApp | `WhatsAppTest` | PASS (numero: titolare) |
| §21 | URL, 404, redirect | `UrlRegressionTest`, `WordPressSurfaceTest` | PASS |
| §24 | Nessun tracker | `PublicPagesTest` | PASS |
| §27 | SEO | `PublicSeoTest`, `SeoEndpointsTest` | PASS |
| §28 | CSRF, cookie | `AdminCsrfTest`, `AdminSessionTest` | PASS; cookie `Secure` in HTTPS NOT RUN |
| §28 | Limite di dimensione delle richieste | `post_max_size` del server | RISCHIO |
| §28 | Editor dei file, aggiornamenti | `ProductionCheckTest`, guida | PASS |
| §29 | Antispam | `PublicAntispamTest` | PASS |
| §30 | Migrazioni, CHECK, chiavi esterne | `MigratorTest`, `DataConstraintsTest`; ripristino con checksum | PASS; modifica del testo di SPEC §30 sulle foto: APERTO (serve il consenso) |
| §1 | GD al posto di «GD o Imagick» | codice solo GD | APERTO (modifica di SPEC §1 in attesa del consenso) |
| §32 | Consenso | `PublicRequestFlowTest` | PASS |
| §32 | Esportare e cancellare | `PrivacyToolsTest`, `PrivacyCommandTest`, `PersonalDataTest` | PASS |
| §32 | Conservazione | evento giornaliero provato; periodo non deciso | PARZIALE (titolare) |
| §33 | Prestazioni | `PublicSeoTest`, `ApartmentPhotosHttpTest` | PASS; Lighthouse NOT RUN |
| §35 | Esempio di configurazione | `wordpress/wp-config-lavolta.example.php` | PASS |
| §36 | Prove manuali | `MANUAL_CHECKLIST.md` | NOT RUN |
| §40 | Documenti di consegna | questa matrice e le guide | PASS |
