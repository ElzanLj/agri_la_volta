# Immagini: censimento, provenienza e procedura

## Libreria foto (prompt 19, 2026-10-10)

**Admin → Foto** (`/admin/foto`) permette di caricare, descrivere, rigenerare ed eliminare le fotografie in modo sicuro. **Dal prompt 20** le foto si collegano agli appartamenti (galleria nella scheda dell'appartamento) e il sito pubblico le mostra; **dal prompt 21** si collegano anche alla foto principale della home e alle sezioni delle pagine (una foto per sezione). Una foto usata da una pagina o da una sezione non si può eliminare. Una foto in una galleria non si può eliminare. Nessuna foto è inclusa nel repository (`.gitignore`: `storage/media/*`, `public/media/*`).

- **Cosa si accetta:** JPEG, PNG e WebP statici a 8 bit per canale, RGB/grigi, fino a 10 MB (e comunque non oltre ciò che il server consente: la pagina Foto mostra `upload_max_filesize`, `post_max_size`, `memory_limit` e il massimo in megapixel che ne deriva). Si rifiutano, con un messaggio che spiega cosa fare: HEIC/HEIF (iPhone: Impostazioni › Fotocamera › Formati › Più compatibile), GIF, SVG, animati, CMYK, PNG a 16 bit, file danneggiati e tutto ciò che non è una foto. Il tipo si decide dal contenuto, mai dall'estensione.
- **Cosa si conserva:** un «master» JPEG ricodificato (lato lungo al massimo 2400 px, mai ingrandito) in `storage/media/<chiave>.jpg`, fuori dal web, e le versioni 480/800/1200/1600 px (WebP + JPEG) in `public/media/<aa>/<chiave>-<larghezza>.webp|jpg`. **Il file originale non viene conservato** (SPEC §23, riconfermato dal titolare il 2026-10-10): contiene posizione GPS e modello del telefono. L'originale resta a chi ha scattato la foto. Master e versioni non hanno EXIF, GPS, commenti né miniature. Il nome è una chiave casuale di 128 bit: nulla del nome del file caricato.
- **Dichiarazione di provenienza obbligatoria** («è mia o ho il permesso di pubblicarla») e credito facoltativo; descrizione italiana obbligatoria (5–150 caratteri, non generica) e inglese facoltativa.
- **Spazio:** 1500 MB per default (Impostazioni → Foto), avviso all'80%, rifiuto oltre il limite. Un hash del contenuto segnala i doppioni.
- **Se manca qualcosa sul server:** «Rigenera le versioni» ricostruisce le versioni dal master; se manca il master la foto va caricata di nuovo. `php bin/check-consistency.php` elenca file mancanti, file senza riga e cartelle di lavoro dimenticate.
- **Estensioni PHP necessarie sull'hosting:** `gd` con JPEG (e WebP per le versioni WebP; senza, il sito usa solo JPEG), `fileinfo`. Senza GD il caricamento è rifiutato con un messaggio. Da verificare con il fornitore **prima** di sceglierlo (`MISSING_DATA`).
- **Foto del legacy per la prova (D4):** solo nel database locale, con credito «LEGACY – NON PUBBLICARE». Prima di qualsiasi rilascio vanno eliminate dalla pagina Foto e va controllato che `public/media/` e `storage/media/` siano vuote (`php bin/check-consistency.php`).

**Le sezioni qui sotto descrivono la situazione precedente (Fase 6) e il censimento delle foto del legacy, ancora valido.**

Stato al 2026-10-06 (Fase 6). **Nessuna fotografia è pubblicata dal nuovo sito**: le pagine mostrano segnaposto marcati ("Fotografia in arrivo") perché nessuna immagine del legacy ha provenienza verificata (SPEC §23). Il censimento dettagliato dei file è in `docs/AUDIT.md` (sezione Immagini); qui il riepilogo operativo.

## Cosa esisteva in `legacy/src/assets` (~33 MB, 64 file)

> La cartella `legacy/` è stata **rimossa dal repository** nella review finale (2026-10-06). I file restano nella cronologia Git: per consultarli, `git show ae3129e:legacy/src/assets/...` o `git checkout ae3129e -- legacy` in una copia di lavoro. I percorsi sotto sono quelli storici.

| Classe | File | Stato | Azione |
|---|---|---|---|
| Probabilmente proprie (EXIF iPhone, 2564–4032 px) | `fotoDintorni/fotoAgri1–5.jpeg` | DA VERIFICARE | chiedere conferma al titolare; poi ottimizzare |
| 1024×651, origine tipica di un sito/portale precedente | `fotoAppartamenti/agri1.jpg`, `appartamento6/8/9/10.jpg`, `fotoGenerali/piscina1/2.jpg` | DA VERIFICARE | chiedere l'origine al titolare |
| Miniature a bassa risoluzione | `appartamento1–4.jpeg`, `appartamenti16.jpeg`, `appartamento12.jpeg`, `appartamento5.jpg`, `fotoGenerali/agri2.jpeg`, `fotoDintorni/laVolta.jpeg` | DUBBIA | sostituire con foto proprie |
| Screenshot | `appartamento13/14/15.png`, `laVolta2.jpeg`, `laVolta4/5.png` | DUBBIA | non usare |
| Fotografia di uno studio esterno | `fotoDintorni/appartamentoFoto.jpg` | DUBBIA (diritti di terzi) | non usare senza licenza |
| Dintorni, probabile terzi | `Berzieri`, `Busseto`, `Torrechiara`, `CastelloTabiano`, `castello-fontanellato`, `vigoleno`, `Stirone2`, `castell-arquato`, `grazzanoVisconti`, `PanoramaSalso2/3`, `fotoSalso5` | DUBBIA | non usare senza fonte/licenza |
| Originali fotocamera senza EXIF | `fotoGenerali/agri5/6/7.JPG` (4176×2784) | DA VERIFICARE | chiedere al titolare |
| Marchi di terzi, non pertinenti, icone | `icon/tripadvisorLogo.*`, `minion.jpeg`, `spritz3.png`, `dragon.png`, `icon/*Logo.png` | non utilizzabili | non portare nel nuovo sito |
| Hero attuale | hotlink a un sito terzo, non raffigura La Volta | da sostituire | serve una foto propria |

Il nuovo sito non copia nessuno di questi file e non fa hotlink (verificato da test: nessun `<img>` e nessuna risorsa esterna nelle pagine). Gli originali non sono più nella cartella di lavoro ma nella cronologia Git (`ae3129e`) finché la cartella non viene eliminata (decisione P4).

## Cosa è già pronto per quando arrivano le foto verificate

- `app/Site/ImageSet.php` + `templates/public/_photo.php`: se alla vista si passa un'immagine (`base`, `widths`, `width`, `height`, `alt`) produce `<picture>` con sorgenti WebP e JPEG di riserva, `srcset`/`sizes`, `width` e `height` (nessuno spostamento del layout), `loading="lazy"` sotto la prima schermata e `fetchpriority="high"` per la hero (`eager`). Verificato da `tests/Unit/ImageSetTest.php`.
- `bin/optimize-images.php <originale> <nome> [larghezze…]`: genera `public/assets/img/<nome>-<larghezza>.webp` e `.jpg` (480/800/1200/1600, mai ingrandendo, originale intatto). **NON ESEGUITO**: il container di sviluppo non ha l'estensione GD con WebP; lo script la richiede ed esce con un messaggio chiaro se manca. In alternativa si possono produrre le varianti con qualsiasi strumento (Squoosh, `cwebp`) rispettando i nomi.
- AVIF non è generato (richiede strumenti non disponibili); WebP + JPEG coprono tutti i browser attuali.

## Cosa manca (decisione dell'utente, 2026-10-06)

La gestione delle foto nel database e nell'admin esiste dal prompt 19 (vedi sopra). **Resta da fare** (prompt 20–21): associare le foto agli appartamenti (galleria, copertina) e alle pagine (hero, sezioni) e mostrarle sul sito; finché non è fatto, le pagine usano il segnaposto. Serve ancora un set verificato (almeno: hero, foto per ciascun appartamento, testo alternativo IT/EN).

## Procedura quando il titolare fornisce le foto

1. Registrare per ciascuna file originale, autore/fonte e conferma di proprietà o licenza (anche in questo file).
2. Conservare l'originale fuori da `public/` (es. cartella `originals/` non pubblicata).
3. Generare le varianti (`bin/optimize-images.php` su una macchina con GD/WebP, oppure uno strumento esterno).
4. Scrivere testo alternativo IT/EN descrittivo (non "foto").
5. Collegare la foto alla pagina (con la gestione foto, o provvisoriamente nei template) e controllare che hero e prima schermata non siano `lazy`.
