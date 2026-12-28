# Fase WP 6 — test portati, nuovi ed esclusi

Progetto: `docs/WORDPRESS_FASE6_PROGETTO.md`. Blocco A: libreria foto. Blocco B: gallerie degli appartamenti. Blocco C: pagine nell'editor di WordPress.

## Come si eseguono

- Suite HTTP: `sh docker/wordpress-test/run.sh` (vedi `docs/COMMANDS.md`), anche con `--order-by=random`. Dura circa 40 minuti. Mentre si lavora basta `--filter` sul pezzo toccato; la suite intera una volta alla fine.
- Unit, Integration e Concurrency del plugin: comando di `docs/COMMANDS.md`, da root nel container `web`.

## Risultati

Eseguiti il 2026-12-28, con PHP 8.2.37 nei container.

| Prova | Esito |
|---|---|
| Suite HTTP, ordine normale | 578 test, 15803 asserzioni, tutti superati |
| Suite HTTP, ordine casuale (seme 1798487976) | 578 test, 15810 asserzioni, tutti superati (al primo giro con questo seme 1 fallimento: pagina ricreata da `pages install` senza testi, corretto) |
| Unit, Integration, Concurrency del plugin (da root, ordine casuale) | 1436 test, 17271 asserzioni, tutti superati (seme 1798493100) |
| `php -l` sui file PHP modificati o nuovi | 71 file, nessun errore |
| `debug.log` del sito di prova | vuoto |
| Editor nel browser (sito di prova 8082) | «Dintorni» convertita: 24 blocchi, nessuno non valido; anche elenco, foto, pulsante e sezione nascosta scritti dalla conversione sono validi; nessun formato di testo disponibile |

## Test portati (blocco C)

| Origine (vecchio sito) | Dove |
|---|---|
| `PageContentHttpTest` 106–648 (salvataggio, riscritti per REST) e 555, 583, 597 | `tests/Http/PageContentHttpTest.php` |
| `PageContentHttpTest` 440, 543 e le regole delle sezioni (373, 390) | `tests/Http/BlockContentValidationTest.php` |
| `ContentImportHttpTest` 126, 141, 146 | `tests/Http/PagesOverviewHttpTest.php` |
| Testi del seed sul sito pubblico (fase 4) | `tests/Http/ContentImportHttpTest.php`, ora letti dalle pagine convertite |

**Esclusi** (progetto §6): `PageContentHttpTest` 188, 270, 407, 424 (pagina sconosciuta, due schede, scheda rimasta indietro, sezione di un'altra pagina: non esistono nell'editor di WordPress). `tests/Integration/PageContentTest.php` resta e prova il lettore delle tabelle, che serve alla conversione e al confronto.

## Test nuovi (blocco C)

`ContentParityTest` (le 14 pagine identiche byte per byte prima e dopo la conversione, con i testi del seed e con testi, elenchi, link e foto di prova), `BlockContentValidationTest` (regole, Storico, meta box, XSS), `EditorSettingsTest`, `PagesOverviewHttpTest`, `LegacyImportTest` (vecchio database finto, dati fittizi); in `PageContentHttpTest` anche conteggio query e peso dell'HTML.

## Prova a mano (da fare)

Sito di sviluppo http://localhost:8081, con il proprio accesso.

1. «Sito › Pagine»: 14 righe, promemoria delle sezioni da controllare, «Modifica» e «Vedi».
2. «Dintorni» nell'editor: le sezioni convertite si aprono senza «contenuto inatteso»; scrivere in un titolo e in un paragrafo; aggiungere lo schema «Sezione»; spostarla, nasconderla («Nascondi sul sito»: resta in vista, attenuata), eliminarla; salvare e guardare il sito.
3. Mostrare una sezione «[DA VERIFICARE]» senza togliere la scritta: deve comparire il messaggio e nulla va salvato.
4. Una foto in una sezione e, nella home, l'immagine in evidenza (solo dalla libreria).
5. Riassunto (introduzione), titolo e descrizione per Google, «Bozza» in Privacy.
6. Tastiera, telefono e screen reader sulle pagine pubbliche con foto.

Correzione «sezioni nascoste» (2026-12-28): rifatti solo i test toccati (`--filter`) e la suite `unit` del plugin; prova nel browser sul sito di prova: 8 sezioni di «Dintorni» visibili, attenuate, con il titolo nell'elenco, interruttore funzionante.

## Limiti noti

- In WordPress 7.2 lo schema ha il pulsante che lo sblocca: l'editor lascia allora inserire altro, il salvataggio lo rifiuta.
- La modifica rapida e le revisioni non mostrano il messaggio: un contenuto che rompe le regole viene semplicemente scartato.
- Il promemoria rosso misura da quanto non si tocca la pagina, non la singola sezione.
