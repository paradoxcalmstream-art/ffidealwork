<?php

return [
    [
        'hub_id' => 'msk',
        'hub_city' => 'Москва',
        'routes' => [
            [
                'city' => 'Москва',
                'offset_days' => 0,
                'aliases' => ['Moscow'],
            ],
            [
                'city' => 'Зеленоград',
                'offset_days' => 0,
            ],
            [
                'city' => 'Химки',
                'offset_days' => 1,
            ],
            [
                'city' => 'Мытищи',
                'offset_days' => 1,
            ],
            [
                'city' => 'Подольск',
                'offset_days' => 1,
            ],
        ],
    ],
    [
        'hub_id' => 'spb',
        'hub_city' => 'Санкт-Петербург',
        'routes' => [
            [
                'city' => 'Санкт-Петербург',
                'offset_days' => 0,
                'aliases' => ['Saint Petersburg', 'СПб'],
            ],
            [
                'city' => 'Колпино',
                'offset_days' => 1,
            ],
            [
                'city' => 'Пушкин',
                'offset_days' => 1,
            ],
            [
                'city' => 'Гатчина',
                'offset_days' => 1,
            ],
        ],
    ],
    [
        'hub_id' => 'nsk',
        'hub_city' => 'Новосибирск',
        'routes' => [
            [
                'city' => 'Новосибирск',
                'offset_days' => 0,
            ],
            [
                'city' => 'Бердск',
                'offset_days' => 1,
            ],
            [
                'city' => 'Обь',
                'offset_days' => 1,
            ],
            [
                'city' => 'Искитим',
                'offset_days' => 2,
            ],
        ],
    ],
    [
        'hub_id' => 'hsy',
        'hub_city' => 'Хасавюрт',
        'routes' => [
            [
                'city' => 'Хасавюрт',
                'offset_days' => 0,
            ],
            [
                'city' => 'Махачкала',
                'offset_days' => -1,
            ],
            [
                'city' => 'Грозный',
                'offset_days' => -1,
            ],
            [
                'city' => 'Кизилюрт',
                'offset_days' => 0,
            ],
            [
                'city' => 'Кизляр',
                'offset_days' => 0,
            ],
        ],
    ],
];
