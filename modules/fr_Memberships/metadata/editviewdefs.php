<?php

$viewdefs['fr_Memberships']['EditView'] = [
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
            ['contact_name', 'level_name'],
            ['start_date', 'expiration_date'],
            ['membership_status', 'auto_renew'],
            ['amount', 'payment_method'],
            ['payment_currency', 'payment_gateway'],
            ['transaction_id'],
            ['name', 'assigned_user_name'],
            ['description'],
        ],
    ],
];
