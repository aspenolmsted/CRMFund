<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$popupMeta = [
    'moduleMain' => 'fr_Memberships',
    'varName' => 'FR_MEMBERSHIPS',
    'orderBy' => 'fr_memberships.name',
    'whereClauses' => [
        'name' => 'fr_memberships.name',
        'membership_status' => 'fr_memberships.membership_status',
    ],
    'searchInputs' => ['name', 'membership_status'],
    'listviewdefs' => [
        'NAME' => ['width' => '40%', 'label' => 'LBL_NAME', 'link' => true, 'default' => true],
        'CONTACT_NAME' => ['width' => '30%', 'label' => 'LBL_CONTACT_NAME', 'default' => true],
        'EXPIRATION_DATE' => ['width' => '15%', 'label' => 'LBL_EXPIRATION_DATE', 'default' => true],
        'MEMBERSHIP_STATUS' => ['width' => '15%', 'label' => 'LBL_MEMBERSHIP_STATUS', 'default' => true],
    ],
];
