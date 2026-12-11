<?php

$searchdefs['fr_Pledges'] = [
    'templateMeta' => [
        'maxColumns' => '3',
        'maxColumnsBasic' => '3',
        'widths' => [
            'label' => '10',
            'field' => '30',
        ],
    ],
    'layout' => [
        'basic_search' => [
            'name',
            'status',
        ],
        'advanced_search' => [
            'name',
            'status',
            'frequency',
            'assigned_user_id',
        ],
    ],
];
