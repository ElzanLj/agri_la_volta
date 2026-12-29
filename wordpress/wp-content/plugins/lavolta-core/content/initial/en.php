<?php
/**
 * Initial content of the site (English), from the approved mock-up. Read only by "wp lavolta content mockup", which writes it
 * into the pages once: afterwards the texts are changed in the panel, and this file has no effect.
 */

return [
    'pages' => [
        'home' => [
            'kicker' => 'Agriturismo',
            'heading' => 'La Volta',
            'excerpt' => 'Six apartments and a pool in the hills, about two kilometres from the centre of Salsomaggiore.',
            'hero_slot' => 'home-poster',
            'sections' => [
                [
                    'welcome',
                    [
                        'title' => 'Welcome',
                        'kicker' => 'In the hills',
                        'body' => [
                            'A quiet place in the Parma countryside, with open views over the hills. Everyone can use the pool, the barbecue and the car park. Pets are welcome.',
                        ],
                    ],
                ],
                [
                    'gallery',
                    [
                        'title' => 'Photo gallery',
                        'photos_slot' => 'gallery',
                    ],
                ],
                [
                    'apartments',
                    [
                        'title' => 'Apartments',
                        'body' => [
                            'Six independent apartments, each named after a flower. All have a kitchen and an outdoor space.',
                        ],
                    ],
                ],
                [
                    'services',
                    [
                        'title' => 'Services',
                        'body' => [
                            'What you’ll find when you stay with us.',
                        ],
                        'items' => [
                            [
                                'name' => 'Open all year',
                                'text' => 'We welcome you by reservation, in every season.',
                            ],
                            [
                                'name' => 'Wi-Fi',
                                'text' => 'Wireless internet for guests.',
                            ],
                            [
                                'name' => 'Outdoor space',
                                'text' => 'Each apartment has its own porch, garden or terrace.',
                            ],
                            [
                                'name' => 'Parking',
                                'text' => 'The car park is open to everyone.',
                            ],
                            [
                                'name' => 'Swimming pool',
                                'text' => 'On the lawn, with loungers and gazebos.',
                            ],
                            [
                                'name' => 'Barbecue',
                                'text' => 'On the lawn, with a table beside it.',
                            ],
                            [
                                'name' => 'Walks in the woods',
                                'text' => 'Ten hectares around the house, home to wild animals.',
                            ],
                            [
                                'name' => 'Mountain biking',
                                'text' => 'Bike rides through the hills.',
                            ],
                            [
                                'name' => 'Pets welcome',
                                'text' => 'You can bring your pets with you.',
                            ],
                            [
                                'name' => 'Event room',
                                'text' => 'For hire for parties, for up to around 120 people.',
                            ],
                        ],
                    ],
                ],
                [
                    'band',
                    [
                        'kicker' => 'Around the house',
                        'title' => 'The hills',
                        'body' => [
                            'Fields and woods as far as the horizon, in a light that changes by the hour.',
                        ],
                        'image_slot' => 'hills',
                        'link' => [
                            '/en/around-us',
                            'See what’s nearby',
                        ],
                    ],
                ],
                [
                    'feature',
                    [
                        'title' => 'The pool',
                        'body' => [
                            'Set in the lawn, with loungers and gazebos for shade.',
                        ],
                        'note' => 'Open to all guests.',
                        'image_slot' => 'pool',
                    ],
                ],
                [
                    'mosaic',
                    [
                        'title' => 'Barbecue, event room and garden',
                        'tiles' => [
                            [
                                'title' => 'Dinner on the lawn',
                                'text' => 'Everyone can use the barbecue, with a table right beside it.',
                                'image_slot' => 'barbecue',
                            ],
                            [
                                'title' => 'A room for parties',
                                'text' => 'Our multi-purpose room is available to hire for events. It holds around 120 people. For details and dates, give us a call.',
                                'image_slot' => 'hall',
                                'phone' => true,
                            ],
                            [
                                'title' => 'A stroll in the garden',
                                'text' => 'The path crosses the lawn to the pool. Pets are welcome.',
                                'image_slot' => 'garden',
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'farm' => [
            'title' => 'Our story',
            'excerpt' => 'A family and its land, in the hills of Salsomaggiore.',
            'hero_slot' => 'story-hero',
            'sections' => [
                [
                    'section',
                    [
                        'title' => 'Founded by Giuseppe Oretti',
                        'body' => [
                            'La Volta is a family farm. Today it is run by Giuseppe’s children and grandchildren, who work the land, raise the animals and welcome the guests.',
                        ],
                    ],
                ],
                [
                    'section',
                    [
                        'title' => 'The farm',
                        'body' => [
                            'We raise cattle for beef and for breeding. Our meadows look out over the hills on every side, with ten hectares of woodland around them.',
                        ],
                        'image_slot' => 'story-cows',
                    ],
                ],
                [
                    'section',
                    [
                        'title' => 'The Black Angus',
                        'body' => [
                            'We chose them because they are a prized breed, docile and hardy. They live partly outdoors and partly in the barn, and eat what the farm produces, such as hay and maize.',
                        ],
                        'image_slot' => 'story-angus',
                    ],
                ],
                [
                    'feature',
                    [
                        'title' => 'The agriturismo',
                        'body' => [
                            'Beside the farm are six apartments, furnished in the local country tradition. Our guests spend a few days in the middle of all this.',
                        ],
                        'image_slot' => 'story-pasture',
                        'link' => [
                            '/en/apartments',
                            'See the apartments',
                        ],
                    ],
                ],
            ],
        ],
        'around' => [
            'title' => 'What to do nearby',
            'excerpt' => 'Spas, castles, villages and trails. Scroll to see where to go.',
            'sections' => [
                [
                    'places',
                    [
                        'title' => 'Places to see',
                        'image_slot' => 'around-hero',
                        'items' => [
                            [
                                'name' => 'Spa',
                                'where' => 'QC Terme, Salsomaggiore',
                                'activity' => 'A day of relaxation',
                                'text' => 'The historic Terme Berzieri are now home to the newly opened QC Terme. Saunas, panoramic pools and relaxation rooms for a day all to yourselves.',
                                'km' => 2,
                                'photo_slot' => 'place-berzieri',
                            ],
                            [
                                'name' => 'Tabiano',
                                'where' => 'Castello di Tabiano',
                                'activity' => 'Step inside a castle',
                                'text' => 'The guided tour takes in the cellars with their great barrels, the frescoed halls, the terraces and the gardens.',
                                'photo_slot' => 'place-tabiano',
                            ],
                            [
                                'name' => 'Stirone',
                                'where' => 'Parco dello Stirone',
                                'activity' => 'Walk along the stream',
                                'text' => 'Marked trails, picnic areas and marine fossils in the layers of rock carved by the water.',
                                'photo_slot' => 'place-stirone',
                            ],
                            [
                                'name' => 'Vigoleno',
                                'where' => 'Borgo di Vigoleno',
                                'activity' => 'Climb the walls',
                                'text' => 'A small village still enclosed by its walls. You can follow the walkway along them and visit the tower.',
                                'photo_slot' => 'place-vigoleno',
                            ],
                            [
                                'name' => 'Fontanellato',
                                'where' => 'Rocca Sanvitale, Fontanellato',
                                'activity' => 'A fortress set in water',
                                'text' => 'The moat is still full. Inside is the small room Parmigianino painted with the story of Diana and Actaeon.',
                                'minutes' => 26,
                                'photo_slot' => 'place-fontanellato',
                            ],
                            [
                                'name' => 'Castell’Arquato',
                                'where' => 'Castell’Arquato',
                                'activity' => 'Get lost in a medieval village',
                                'text' => 'Walk up to the square at the top, with its fourteenth-century fortress and Romanesque church.',
                                'minutes' => 31,
                                'photo_slot' => 'place-arquato',
                            ],
                            [
                                'name' => 'Busseto',
                                'where' => 'Busseto e Roncole Verdi',
                                'activity' => 'In Verdi’s footsteps',
                                'text' => 'The theatre inside the fortress, the square that bears his name and, in Roncole, the house where he was born.',
                                'photo_slot' => 'place-busseto',
                            ],
                            [
                                'name' => 'Torrechiara',
                                'where' => 'Castello di Torrechiara',
                                'activity' => 'A castle built for love',
                                'text' => 'Pier Maria Rossi built it in the fifteenth century for Bianca Pellegrini. Their story is painted in the Golden Room.',
                                'minutes' => 50,
                                'photo_slot' => 'place-torrechiara',
                            ],
                            [
                                'name' => 'Grazzano Visconti',
                                'where' => 'Grazzano Visconti',
                                'activity' => 'Browse the little shops',
                                'text' => 'A medieval-style village built around the castle in the twentieth century, full of small shops.',
                                'minutes' => 51,
                                'photo_slot' => 'place-grazzano',
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'apartments' => [
            'title' => 'Apartments',
            'excerpt' => 'Six independent apartments, each named after a flower. All have a kitchen and an outdoor space.',
            'sections' => [],
        ],
        'contact' => [
            'title' => 'Write to us',
            'excerpt' => 'For a question, a party or a stay. We reply by email or by phone.',
            'sections' => [
                [
                    'where',
                    [
                        'title' => 'Where we are',
                    ],
                ],
            ],
        ],
    ],
    'apartments' => [
        'margherita' => 'Two bedrooms, living room with kitchen and sofa bed, panoramic terrace.',
        'girasole' => 'One bedroom, living room with kitchen and sofa bed, porch facing the garden.',
        'rosa' => 'One bedroom and a second on the mezzanine, living room with kitchen and sofa bed, private porch.',
        'mimosa' => 'One bedroom, living room with kitchen and sofa bed, porch with private garden.',
        'ciclamino' => 'One bedroom, living room with kitchen and sofa bed, private courtyard and garden.',
        'viola' => 'One bedroom, living room with kitchen and sofa bed, terrace.',
    ],
];
