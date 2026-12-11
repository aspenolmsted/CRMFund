<?php

$searchdefs['fr_MembershipLevels'] = [
    'templateMeta' => [
        'maxColumns' => '3',
        'maxColumnsBasic' => '3',
        'widths' => ['label' => '10', 'field' => '30'],
    ],
    'layout' => [
        'basic_search' => ['name', 'level_code', 'level_status'],
        'advanced_search' => ['name', 'level_code', 'level_status', 'assigned_user_id'],
    ],
];
