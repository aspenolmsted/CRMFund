<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$popupMeta = [
    'moduleMain' => 'fr_MembershipLevels',
    'varName' => 'FR_MEMBERSHIPLEVELS',
    'orderBy' => 'fr_membership_levels.name',
    'whereClauses' => [
        'name' => 'fr_membership_levels.name',
        'level_code' => 'fr_membership_levels.level_code',
        'level_status' => 'fr_membership_levels.level_status',
    ],
    'searchInputs' => ['name', 'level_code', 'level_status'],
    'listviewdefs' => [
        'NAME' => ['width' => '40%', 'label' => 'LBL_NAME', 'link' => true, 'default' => true],
        'LEVEL_CODE' => ['width' => '20%', 'label' => 'LBL_LEVEL_CODE', 'default' => true],
        'DUES_AMOUNT' => ['width' => '20%', 'label' => 'LBL_DUES_AMOUNT', 'default' => true],
        'DURATION_MONTHS' => ['width' => '20%', 'label' => 'LBL_DURATION_MONTHS', 'default' => true],
    ],
];
