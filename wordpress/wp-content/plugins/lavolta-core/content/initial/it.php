<?php
/**
 * Initial content of the site (Italian), from the approved mock-up. Read only by "wp lavolta content mockup", which writes it
 * into the pages once: afterwards the texts are changed in the panel, and this file has no effect.
 */

return [
    'pages' => [
        'home' => [
            'kicker' => 'Agriturismo',
            'heading' => 'La Volta',
            'excerpt' => 'Sei appartamenti e una piscina tra le colline, a circa due chilometri dal centro di Salsomaggiore.',
            'hero_slot' => 'home-poster',
            'sections' => [
                [
                    'welcome',
                    [
                        'title' => 'Benvenuti',
                        'kicker' => 'Tra le colline',
                        'body' => [
                            'Un posto tranquillo nella campagna parmense, con la vista aperta sulle colline. Per tutti ci sono la piscina, il barbecue e il posto auto. Gli animali sono benvenuti.',
                        ],
                    ],
                ],
                [
                    'gallery',
                    [
                        'title' => 'Galleria foto',
                        'photos_slot' => 'gallery',
                    ],
                ],
                [
                    'apartments',
                    [
                        'title' => 'Appartamenti',
                        'body' => [
                            'Sei appartamenti indipendenti, ognuno con il nome di un fiore. Tutti hanno la cucina e uno spazio all’aperto.',
                        ],
                    ],
                ],
                [
                    'services',
                    [
                        'title' => 'Servizi',
                        'body' => [
                            'Quello che trovate quando siete da noi.',
                        ],
                        'items' => [
                            [
                                'name' => 'Aperti tutto l’anno',
                                'text' => 'Vi accogliamo su prenotazione, in ogni stagione.',
                            ],
                            [
                                'name' => 'Wi-Fi',
                                'text' => 'Internet senza fili per gli ospiti.',
                            ],
                            [
                                'name' => 'Spazio all’aperto',
                                'text' => 'Ogni appartamento ha il suo: portico, giardino o terrazzo.',
                            ],
                            [
                                'name' => 'Posto auto',
                                'text' => 'Il parcheggio è a disposizione di tutti.',
                            ],
                            [
                                'name' => 'Piscina',
                                'text' => 'Nel prato, con i lettini e i gazebo.',
                            ],
                            [
                                'name' => 'Barbecue',
                                'text' => 'Nel prato, con il tavolo accanto.',
                            ],
                            [
                                'name' => 'Passeggiate nel bosco',
                                'text' => 'Dieci ettari intorno alla casa, dove vivono animali selvatici.',
                            ],
                            [
                                'name' => 'Mountain bike',
                                'text' => 'Escursioni in bicicletta sulle colline.',
                            ],
                            [
                                'name' => 'Animali benvenuti',
                                'text' => 'Potete portare con voi i vostri animali.',
                            ],
                            [
                                'name' => 'Sala per eventi',
                                'text' => 'In affitto per le feste, fino a circa 120 persone.',
                            ],
                        ],
                    ],
                ],
                [
                    'band',
                    [
                        'kicker' => 'Intorno alla casa',
                        'title' => 'Le colline',
                        'body' => [
                            'Campi e boschi fino all’orizzonte, con una luce che cambia a ogni ora.',
                        ],
                        'image_slot' => 'hills',
                        'link' => [
                            '/dintorni',
                            'Scopri i dintorni',
                        ],
                    ],
                ],
                [
                    'feature',
                    [
                        'title' => 'La piscina',
                        'body' => [
                            'In mezzo al prato, con i lettini e i gazebo per stare all’ombra.',
                        ],
                        'note' => 'Aperta a tutti gli ospiti.',
                        'image_slot' => 'pool',
                    ],
                ],
                [
                    'mosaic',
                    [
                        'title' => 'Barbecue, sala e giardino',
                        'tiles' => [
                            [
                                'title' => 'Cena nel prato',
                                'text' => 'Il barbecue è a disposizione di tutti, con il tavolo lì accanto.',
                                'image_slot' => 'barbecue',
                            ],
                            [
                                'title' => 'Una sala per le feste',
                                'text' => 'Affittiamo la sala polivalente per eventi. Può ospitare circa 120 persone. Per informazioni e date chiamateci.',
                                'image_slot' => 'hall',
                                'phone' => true,
                            ],
                            [
                                'title' => 'Due passi in giardino',
                                'text' => 'Il vialetto attraversa il prato e arriva alla piscina. Gli animali sono benvenuti.',
                                'image_slot' => 'garden',
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'farm' => [
            'title' => 'La nostra storia',
            'excerpt' => 'Una famiglia e la sua terra, tra le colline di Salsomaggiore.',
            'hero_slot' => 'story-hero',
            'sections' => [
                [
                    'section',
                    [
                        'title' => 'Fondata da Giuseppe Oretti',
                        'body' => [
                            'La Volta è un’azienda agricola di famiglia. Oggi la portano avanti i figli e i nipoti di Giuseppe, che lavorano la terra, allevano gli animali e accolgono gli ospiti.',
                        ],
                    ],
                ],
                [
                    'section',
                    [
                        'title' => 'L’azienda agricola',
                        'body' => [
                            'Alleviamo bovini da carne e da riproduzione. I nostri prati guardano le colline da ogni lato, e intorno ci sono dieci ettari di bosco.',
                        ],
                        'image_slot' => 'story-cows',
                    ],
                ],
                [
                    'section',
                    [
                        'title' => 'I Black Angus',
                        'body' => [
                            'Li abbiamo scelti perché sono una razza pregiata, docile e rustica. Vivono un po’ all’aperto e un po’ in stalla, e mangiano i prodotti dell’azienda, come il fieno e il mais.',
                        ],
                        'image_slot' => 'story-angus',
                    ],
                ],
                [
                    'feature',
                    [
                        'title' => 'L’agriturismo',
                        'body' => [
                            'Accanto all’azienda ci sono sei appartamenti, arredati secondo le tradizioni della campagna. Chi viene da noi vive qualche giorno in mezzo a tutto questo.',
                        ],
                        'image_slot' => 'story-pasture',
                        'link' => [
                            '/appartamenti',
                            'Vedi gli appartamenti',
                        ],
                    ],
                ],
            ],
        ],
        'around' => [
            'title' => 'Cosa fare nei dintorni',
            'excerpt' => 'Terme, castelli, borghi e sentieri. Scorrete per vedere dove andare.',
            'sections' => [
                [
                    'places',
                    [
                        'title' => 'Luoghi da vedere',
                        'image_slot' => 'around-hero',
                        'items' => [
                            [
                                'name' => 'Terme',
                                'where' => 'QC Terme, Salsomaggiore',
                                'activity' => 'Una giornata di relax',
                                'text' => 'Da poco le storiche Terme Berzieri ospitano QC Terme. Saune, piscine panoramiche e sale relax per vivere una giornata tutta per voi.',
                                'km' => 2,
                                'photo_slot' => 'place-berzieri',
                            ],
                            [
                                'name' => 'Tabiano',
                                'where' => 'Castello di Tabiano',
                                'activity' => 'Entrare in un castello',
                                'text' => 'La visita guidata passa per le cantine con le grandi botti, i saloni affrescati, le terrazze e i giardini.',
                                'photo_slot' => 'place-tabiano',
                            ],
                            [
                                'name' => 'Stirone',
                                'where' => 'Parco dello Stirone',
                                'activity' => 'Camminare lungo il torrente',
                                'text' => 'Sentieri segnati, aree per il picnic e fossili marini negli strati di roccia scavati dall’acqua.',
                                'photo_slot' => 'place-stirone',
                            ],
                            [
                                'name' => 'Vigoleno',
                                'where' => 'Borgo di Vigoleno',
                                'activity' => 'Salire sulle mura',
                                'text' => 'Un piccolo borgo ancora chiuso nelle sue mura. Si percorre il cammino di ronda e si visita la torre.',
                                'photo_slot' => 'place-vigoleno',
                            ],
                            [
                                'name' => 'Fontanellato',
                                'where' => 'Rocca Sanvitale, Fontanellato',
                                'activity' => 'Una rocca in mezzo all’acqua',
                                'text' => 'Il fossato è ancora pieno. Dentro c’è la saletta che il Parmigianino dipinse con la storia di Diana e Atteone.',
                                'minutes' => 26,
                                'photo_slot' => 'place-fontanellato',
                            ],
                            [
                                'name' => 'Castell’Arquato',
                                'where' => 'Castell’Arquato',
                                'activity' => 'Perdersi in un borgo medievale',
                                'text' => 'Si sale a piedi fino alla piazza in cima, con la rocca del Trecento e la chiesa romanica.',
                                'minutes' => 31,
                                'photo_slot' => 'place-arquato',
                            ],
                            [
                                'name' => 'Busseto',
                                'where' => 'Busseto e Roncole Verdi',
                                'activity' => 'Sulle tracce di Verdi',
                                'text' => 'Il teatro dentro la rocca, la piazza che porta il suo nome e, a Roncole, la casa dove è nato.',
                                'photo_slot' => 'place-busseto',
                            ],
                            [
                                'name' => 'Torrechiara',
                                'where' => 'Castello di Torrechiara',
                                'activity' => 'Un castello per amore',
                                'text' => 'Pier Maria Rossi lo costruì nel Quattrocento per Bianca Pellegrini. La loro storia è dipinta nella Camera d’Oro.',
                                'minutes' => 50,
                                'photo_slot' => 'place-torrechiara',
                            ],
                            [
                                'name' => 'Grazzano Visconti',
                                'where' => 'Grazzano Visconti',
                                'activity' => 'Curiosare tra le botteghe',
                                'text' => 'Un borgo in stile medievale costruito nel Novecento attorno al castello, con tanti negozietti.',
                                'minutes' => 51,
                                'photo_slot' => 'place-grazzano',
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'apartments' => [
            'title' => 'Appartamenti',
            'excerpt' => 'Sei appartamenti indipendenti, ognuno con il nome di un fiore. Tutti hanno la cucina e uno spazio all’aperto.',
            'sections' => [],
        ],
        'contact' => [
            'title' => 'Scriveteci',
            'excerpt' => 'Per una domanda, una festa o un soggiorno. Vi rispondiamo per mail o per telefono.',
            'sections' => [
                [
                    'where',
                    [
                        'title' => 'Dove siamo',
                    ],
                ],
            ],
        ],
    ],
    'apartments' => [
        'margherita' => 'Due camere, soggiorno con cucina e divano letto, terrazza panoramica.',
        'girasole' => 'Una camera, soggiorno con cucina e divano letto, portico sul giardino.',
        'rosa' => 'Una camera e una seconda su soppalco, soggiorno con cucina e divano letto, portico privato.',
        'mimosa' => 'Una camera, soggiorno con cucina e divano letto, portico con giardino privato.',
        'ciclamino' => 'Una camera, soggiorno con cucina e divano letto, cortile privato e giardino.',
        'viola' => 'Una camera, soggiorno con cucina e divano letto, terrazza.',
    ],
];
