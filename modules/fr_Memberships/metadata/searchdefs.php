<?php

$searchdefs['fr_Memberships'] = [
    'templateMeta' => [
        'maxColumns' => '3',
        'maxColumnsBasic' => '3',
        'widths' => ['label' => '10', 'field' => '30'],
    ],
    'layout' => [
        'basic_search' => ['name', 'membership_status'],
        'advanced_search' => ['name', 'membership_status', 'expiration_date', 'assigned_user_id'],
    ],
];
