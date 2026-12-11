<?php

$viewdefs['fr_MembershipLevels']['EditView'] = [
    'templateMeta' => [
        'maxColumns' => '2',
        'widths' => [
            ['label' => '10', 'field' => '30'],
            ['label' => '10', 'field' => '30'],
        ],
        'useTabs' => false,
    ],
    'panels' => [
        'default' => [
            ['name', 'level_code'],
            ['dues_amount', 'currency_id'],
            ['duration_months', 'level_status'],
            ['assigned_user_name'],
            ['description'],
        ],
    ],
];
