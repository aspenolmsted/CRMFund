<?php

$viewdefs['fr_MembershipLevels']['DetailView'] = [
    'templateMeta' => [
        'form' => [
            'buttons' => ['EDIT', 'DUPLICATE', 'DELETE'],
        ],
        'maxColumns' => '2',
        'widths' => [
            ['label' => '10', 'field' => '30'],
            ['label' => '10', 'field' => '30'],
        ],
    ],
    'panels' => [
        'default' => [
            ['name', 'level_code'],
            ['dues_amount', 'duration_months'],
            ['level_status', 'assigned_user_name'],
            ['description'],
        ],
    ],
];
