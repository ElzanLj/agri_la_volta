<?php

/*
 * DEVELOPMENT ONLY: which files of the approved mock-up (docs/mockup-sito-v2, not in Git) go where on the site.
 * No picture is in the repository; this list is not part of the package installed on the hosting.
 * Photo: file name => [description IT, description EN, focus?, credit?, credit address?].
 */

defined('ABSPATH') || exit;

return [
    'photos' => [
        'a4.jpg' => ['La camera di Margherita', 'The bedroom in Margherita'],
        'girasole.jpg' => ['La cucina di Girasole', 'The kitchen in Girasole', 'center-center'],
        'a2.jpg' => ['La cucina di Rosa, con la scala del soppalco', 'The kitchen in Rosa, with the stairs to the mezzanine'],
        'mimosa.jpg' => ['Il soggiorno di Mimosa', 'The living room in Mimosa'],
        'ciclamino.jpg' => ['La cucina di Ciclamino', 'The kitchen in Ciclamino'],
        'terrazza.jpg' => ['La terrazza di Viola', 'The terrace in Viola'],
        'cucina.jpg' => ['La cucina di Mimosa', 'The kitchen in Mimosa'],
        'camera.jpg' => ['La camera, aperta sul portico', 'The bedroom, opening onto the porch'],
        'camera2.jpg' => ['La camera, con l’armadio in legno', 'The bedroom, with its wooden wardrobe'],
        'bagno.jpg' => ['Il bagno', 'The bathroom'],
        'portico-nuova.jpg' => ['Il portico, con la vista sulle colline', 'The porch, with its view of the hills'],
        'portico.jpg' => ['Il portico e il giardino', 'The porch and garden'],
        'casa.jpg' => ['La casa e il giardino', 'The house and garden'],
        'g3.jpg' => ['Il portico con il muro in sasso', 'The porch with its stone wall'],
        'piscina.jpg' => ['La piscina con gli ombrelloni', 'The pool with its parasols'],
        'g2.jpg' => ['Le colline nella foschia', 'Hills in the haze'],
        'gazebo.jpg' => ['Lettini all’ombra del gazebo', 'Loungers in the shade of the gazebo'],
        'drone0.jpg' => ['La casa vista dall’alto', 'The house from above'],
        'piscinasera.jpg' => ['Il tramonto dal bordo della piscina', 'Sunset from the poolside'],
        'prato.jpg' => ['La piscina e i gazebo nel prato', 'The pool and gazebos on the lawn'],
        'notte.jpg' => ['La piscina di notte', 'The pool at night'],
        'volo0.jpg' => ['La casa in pietra, il giardino e la piscina visti dall’alto', 'The stone house, the garden and the pool seen from above'],
        'colline.jpg' => ['Le colline intorno alla casa dopo il tramonto', 'The hills around the house after sunset'],
        'vasca.jpg' => ['La piscina con il gazebo in pietra, il prato e gli alberi', 'The pool with the stone gazebo, the lawn and the trees', 'center-center'],
        'barbecue.jpg' => ['Il barbecue e i tavoli di legno nel prato', 'The barbecue and wooden tables on the lawn', 'left-center'],
        'cortile.jpg' => ['L’edificio con le grandi vetrate e i tavolini nel cortile in cotto', 'The building with large windows and café tables in the brick courtyard'],
        'viale.jpg' => ['Il vialetto nel prato che porta alla piscina', 'The path across the lawn to the pool'],
        'salso.jpg' => ['Salsomaggiore vista dalle colline', 'Salsomaggiore seen from the hills'],
        'storia-colline.jpg' => ['Le colline intorno a La Volta viste dall’alto, in autunno', 'The hills around La Volta from above, in autumn'],
        'storia-mucche.jpg' => ['Le mucche dell’azienda con le colline alle spalle', 'The farm’s cows with the hills behind them', 'right-center'],
        'storia-angus.jpg' => ['Due Black Angus nel cortile dell’azienda', 'Two Black Angus in the farmyard', 'right-center'],
        'storia-pascolo.jpg' => ['Gli animali al pascolo visti dall’alto', 'The animals at pasture seen from above'],
        'berzieri.jpg' => ['La facciata decorata delle Terme Berzieri', 'The decorated front of the Terme Berzieri'],
        'tabiano.jpg' => ['La scalinata del castello di Tabiano illuminata di sera', 'The staircase of Tabiano castle lit up in the evening', 'center-bottom'],
        'stirone.jpg' => ['Il torrente Stirone e la parete di roccia a strati', 'The Stirone stream and its layered rock face'],
        'vigoleno.jpg' => ['Il castello di Vigoleno illuminato, con la pianura sullo sfondo', 'Vigoleno castle lit up, with the plain behind'],
        'fontanellato.jpg' => ['La rocca di Fontanellato e il suo fossato visti dall’alto', 'The fortress of Fontanellato and its moat from above'],
        'arquato2.jpg' => ['La piazza di Castell’Arquato con la chiesa romanica e il palazzo merlato', 'The square in Castell’Arquato with its Romanesque church and battlemented palace',
            'center-bottom', 'Michele Castagnetti, CC BY-SA 4.0, ritagliata', 'https://commons.wikimedia.org/wiki/File:Castell%27Arquato_Borgo.jpg'],
        'busseto.jpg' => ['La sala del Teatro Verdi di Busseto vista dal palco', 'The Teatro Verdi in Busseto seen from the stage'],
        'torrechiara.jpg' => ['Il castello di Torrechiara con le montagne innevate', 'Torrechiara castle with snowy mountains behind'],
        'grazzano2.jpg' => ['Un cortile di Grazzano Visconti con la fontana, i muri in pietra e i rampicanti', 'A courtyard in Grazzano Visconti with a fountain, stone walls and climbing plants',
            'center-center', 'Freed73, CC BY-SA 3.0, ritagliata', 'https://commons.wikimedia.org/wiki/File:Borgo_di_Grazzano_Visconti.jpg'],
        'targa.webp' => ['Targa Agriturismo Italia, Regione Emilia-Romagna, quattro soli', 'Agriturismo Italia plaque, Emilia-Romagna Region, four suns'],
    ],
    // Places of the initial content => photograph.
    'slots' => [
        'home-poster' => 'volo0.jpg',
        'gallery' => ['casa.jpg', 'g3.jpg', 'piscina.jpg', 'camera.jpg', 'g2.jpg', 'gazebo.jpg', 'portico-nuova.jpg', 'drone0.jpg', 'cucina.jpg', 'piscinasera.jpg', 'prato.jpg', 'notte.jpg'],
        'hills' => 'colline.jpg', 'pool' => 'vasca.jpg', 'barbecue' => 'barbecue.jpg', 'hall' => 'cortile.jpg', 'garden' => 'viale.jpg',
        'story-hero' => 'storia-colline.jpg', 'story-cows' => 'storia-mucche.jpg', 'story-angus' => 'storia-angus.jpg', 'story-pasture' => 'storia-pascolo.jpg',
        'around-hero' => 'salso.jpg',
        'place-berzieri' => 'berzieri.jpg', 'place-tabiano' => 'tabiano.jpg', 'place-stirone' => 'stirone.jpg', 'place-vigoleno' => 'vigoleno.jpg',
        'place-fontanellato' => 'fontanellato.jpg', 'place-arquato' => 'arquato2.jpg', 'place-busseto' => 'busseto.jpg', 'place-torrechiara' => 'torrechiara.jpg',
        'place-grazzano' => 'grazzano2.jpg',
    ],
    'apartments' => [
        'margherita' => ['a4.jpg'], 'girasole' => ['girasole.jpg'], 'rosa' => ['a2.jpg'],
        'mimosa' => ['mimosa.jpg', 'cucina.jpg', 'camera.jpg', 'camera2.jpg', 'bagno.jpg', 'portico-nuova.jpg', 'portico.jpg'],
        'ciclamino' => ['ciclamino.jpg'], 'viola' => ['terrazza.jpg'],
    ],
    'footer_mark' => 'targa.webp',
    // file => [description IT, description EN, poster, home field]
    'videos' => [
        'volo.mp4' => ['La casa vista dal drone', 'The house seen from a drone', 'volo0.jpg', '_lavolta_video_bg'],
        'drone.mp4' => ['Il video della casa e del giardino', 'The video of the house and garden', 'drone0.jpg', '_lavolta_video_full'],
    ],
];
