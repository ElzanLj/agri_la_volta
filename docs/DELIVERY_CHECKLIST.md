# Checklist di consegna — sito WordPress

Non autorizza il deploy: pubblicazione, DNS, email e servizi esterni richiedono autorizzazione esplicita. Aggiornata il 2026-12-28 (fase WP 7). `[x]` fatto e verificato; `[~]` in parte; `[ ]` da fare. Il dettaglio per criterio è in `docs/ACCEPTANCE_MATRIX.md`.

## Codice

- [x] Criteri funzionali coperti da test automatici (matrice)
- [x] Plugin senza dipendenze; pacchetti ZIP senza test né dati locali (`PackageTest`)
- [x] Controlli di produzione in Salute del sito
- [x] Esportazione e anonimizzazione dei dati personali
- [x] Revisione di sicurezza statica (`WORDPRESS_FASE7_TEST.md`)
- [~] Accessibilità e responsive: controlli automatici sì, prove manuali no
- [ ] Archivio del vecchio `app/` (decisione dell'utente)
- [ ] Modifiche proposte a SPEC §1 (GD) e §30 (foto): in attesa del consenso dell'utente

## Documenti

- [x] Installazione e operazioni, esempio di configurazione, README
- [x] Prova di installazione in Docker e prova di ripristino (limiti in `WORDPRESS_FASE7_TEST.md`)

## Dal titolare

- [ ] Hosting verificato rispetto ai requisiti
- [ ] SMTP e indirizzo del gestore
- [ ] Listino, recapiti, numero WhatsApp
- [ ] Testi (anche inglesi), privacy e cookie, foto con provenienza
- [ ] Periodo di conservazione dei dati
- [ ] Backup: chi, dove, ogni quanto
- [ ] Controllo mensile: chi
- [ ] Prove manuali

## Operazioni esterne — bloccate fino ad autorizzazione

- [ ] Autorizzazione al deploy (non ricevuta; nessun deploy eseguito)
- [x] Nessuna modifica a DNS, MX, SPF, DKIM, DMARC
