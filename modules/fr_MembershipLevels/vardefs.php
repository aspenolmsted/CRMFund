<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$dictionary['fr_MembershipLevels'] = [
    'table' => 'fr_membership_levels',
    'audited' => true,
    'inline_edit' => true,
    'duplicate_merge' => false,
    'fields' => [
        'level_code' => [
            'name' => 'level_code',
            'vname' => 'LBL_LEVEL_CODE',
            'type' => 'varchar',
            'len' => 50,
            'audited' => true,
        ],
        'dues_amount' => [
            'name' => 'dues_amount',
            'vname' => 'LBL_DUES_AMOUNT',
            'type' => 'currency',
            'dbType' => 'decimal',
            'len' => '26,6',
            'required' => true,
            'audited' => true,
        ],
        'currency_id' => [
            'name' => 'currency_id',
            'vname' => 'LBL_CURRENCY',
            'type' => 'currency_id',
            'dbType' => 'id',
            'group' => 'currency_id',
            'default' => '-99',
            'function' => [
                'name' => 'getCurrencyDropDown',
                'returns' => 'html',
                'onListView' => true,
            ],
        ],
        'duration_months' => [
            'name' => 'duration_months',
            'vname' => 'LBL_DURATION_MONTHS',
            'type' => 'int',
            'default' => '12',
            'required' => true,
            'audited' => true,
        ],
        'level_status' => [
            'name' => 'level_status',
            'vname' => 'LBL_LEVEL_STATUS',
            'type' => 'enum',
            'options' => 'fr_membership_level_status_list',
            'len' => 50,
            'default' => 'Active',
            'audited' => true,
        ],
        'memberships' => [
            'name' => 'memberships',
            'type' => 'link',
            'relationship' => 'fr_membership_levels_fr_memberships',
            'source' => 'non-db',
            'vname' => 'LBL_MEMBERSHIPS',
        ],
    ],
    'relationships' => [
        'fr_membership_levels_fr_memberships' => [
            'lhs_module' => 'fr_MembershipLevels',
            'lhs_table' => 'fr_membership_levels',
            'lhs_key' => 'id',
            'rhs_module' => 'fr_Memberships',
            'rhs_table' => 'fr_memberships',
            'rhs_key' => 'level_id',
            'relationship_type' => 'one-to-many',
        ],
    ],
    'optimistic_locking' => true,
    'unified_search' => true,
];

if (!class_exists('VardefManager')) {
    require_once 'include/SugarObjects/VardefManager.php';
}

VardefManager::createVardef(
    'fr_MembershipLevels',
    'fr_MembershipLevels',
    ['basic', 'assignable', 'security_groups']
);
