<?php

declare(strict_types=1);

/**
 * The HIDDEN sections that migration 0013 inserts (prompt 22). Italian only: nothing is translated or invented.
 *
 * - "[DA VERIFICARE]": text of the old React site, copied word for word (legacy/src/components/DoveSiamo/DoveSiamo.jsx and
 *   Hero/Hero.jsx, read with `git show ae3129e^:<path>`). It is NOT verified by the owner and the photographs are not imported.
 * - "[DA SCRIVERE]": a place to fill, with a short outline of what to write. Nothing here is a fact about the farm.
 *
 * The test compares the database with this file character by character; the generator of the migration reads it too.
 * Order = order on the page (sort_order 10, 20, ...).
 */
return [
    'home' => [
        [
            'title' => "[DA VERIFICARE] Un agriturismo con piscina immerso nel verde",
            'body' => "Titolo che il vecchio sito mostrava in cima alla home. Da verificare prima di usarlo (per esempio: la piscina c'è, ed è a disposizione degli ospiti?).",
        ],
        [
            'title' => "[DA SCRIVERE] Idee di soggiorno",
            'body' => "Traccia: una frase per ogni tipo di ospite. Per le famiglie. Per le coppie, con le terme. Per chi ama mangiare bene. Per chi cammina (per esempio sulla Via Francigena). Scrivi solo ciò che puoi garantire.",
        ],
    ],
    'farm' => [
        [
            'title' => "[DA SCRIVERE] La storia dell'azienda agricola",
            'body' => "Traccia: chi siete, da quanto tempo esiste l'azienda, come è nata l'idea dell'agriturismo, che cosa coltivate o allevate. Racconta con parole tue e non scrivere date o numeri che non puoi confermare.",
        ],
        [
            'title' => "[DA SCRIVERE] I nostri prodotti",
            'body' => "Traccia: quali prodotti dell'azienda gli ospiti possono assaggiare o acquistare, da dove vengono e se si vendono in sede. Indica solo ciò che c'è davvero.",
        ],
        [
            'title' => "[DA SCRIVERE] Informazioni pratiche",
            'body' => "Traccia: Wi-Fi, culla o lettino, animali ammessi, piscina (se c'è: periodo e orari), parcheggio, ricarica per auto elettriche, negozi e servizi vicini. Una riga per ogni informazione, solo se è verificata.",
        ],
    ],
    'around' => [
        [
            'title' => "[DA VERIFICARE] Rilassati sulle colline di Salsomaggiore",
            'body' => "Goditi un soggiorno immerso nella tranquillità della campagna parmense, con viste panoramiche che ti faranno sentire in armonia con la natura.",
        ],
        [
            'title' => "[DA VERIFICARE] La nostra posizione",
            'body' => "L'Agriturismo La Volta si trova sulle dolci colline della provincia di Parma, una zona ricca di bellezze naturali e storiche. Immerso nel verde, è il luogo ideale per chi desidera rilassarsi e godere di una vista incantevole, lontano dal caos cittadino.",
        ],
        [
            'title' => "[DA VERIFICARE] Terme Berzieri",
            'body' => "Scopri il fascino delle Terme Berzieri, un luogo di benessere e storia, perfetto per una pausa rigenerante. Offrono trattamenti termali rigeneranti grazie alle acque di Salsomaggiore, rinomate per le proprietà curative e rilassanti.",
        ],
        [
            'title' => "[DA VERIFICARE] Scopri i Castelli",
            'body' => "Visita i meravigliosi castelli della zona, testimoni di un passato ricco di storia e tradizione. Come ad esempio il castello di Tabiano, il castello di Vigoleno, Torrechiara...",
        ],
        [
            'title' => "[DA VERIFICARE] Parco dello Stirone",
            'body' => "Esplora il Parco dello Stirone, un'area protetta ideale per passeggiate nella natura, birdwatching e scoprire la flora e la fauna locali.",
        ],
        [
            'title' => "[DA VERIFICARE] Busseto e luoghi Verdiani",
            'body' => "Visita la città natale di Giuseppe Verdi, dove potrai ammirare il teatro a lui dedicato, la casa natale, Rocca Pallavicino e molte altre attrazioni legate al grande compositore.",
        ],
        [
            'title' => "[DA SCRIVERE] Come arrivare",
            'body' => "Traccia: in auto (uscita autostradale e indicazioni dell'ultimo tratto), in treno (stazione più vicina e come proseguire), dove parcheggiare. Controlla le indicazioni su una mappa prima di scrivere.",
        ],
        [
            'title' => "[DA SCRIVERE] Distanze",
            'body' => "Traccia: distanza e tempo in auto da terme, Parma, Fidenza, Busseto, castelli e stazione. Calcolale con una mappa: non stimarle a occhio.",
        ],
    ],
];
