<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$dictionary['fr_Memberships'] = [
    'table' => 'fr_memberships',
    'audited' => true,
    'inline_edit' => false,
    'duplicate_merge' => false,
    'fields' => [
        'name' => [
            'name' => 'name',
            'vname' => 'LBL_NAME',
            'type' => 'name',
            'dbType' => 'varchar',
            'len' => 255,
            'required' => false,
            'importable' => 'required',
            'audited' => true,
            'unified_search' => true,
            'full_text_search' => ['boost' => 3],
        ],
        'start_date' => [
            'name' => 'start_date',
            'vname' => 'LBL_START_DATE',
            'type' => 'date',
            'required' => true,
            'audited' => true,
        ],
        'expiration_date' => [
            'name' => 'expiration_date',
            'vname' => 'LBL_EXPIRATION_DATE',
            'type' => 'date',
            'audited' => true,
            'comment' => 'Defaults to start_date plus the level duration when left blank',
        ],
        'membership_status' => [
            'name' => 'membership_status',
            'vname' => 'LBL_MEMBERSHIP_STATUS',
            'type' => 'enum',
            'options' => 'fr_membership_status_list',
            'len' => 50,
            'default' => 'Active',
            'audited' => true,
        ],
        'auto_renew' => [
            'name' => 'auto_renew',
            'vname' => 'LBL_AUTO_RENEW',
            'type' => 'bool',
            'default' => '0',
            'audited' => true,
        ],
        'contact_id' => [
            'name' => 'contact_id',
            'vname' => 'LBL_CONTACT_ID',
            'type' => 'id',
            'reportable' => false,
        ],
        'contact_name' => [
            'name' => 'contact_name',
            'rname' => 'name',
            'id_name' => 'contact_id',
            'vname' => 'LBL_CONTACT_NAME',
            'type' => 'relate',
            'table' => 'contacts',
            'module' => 'Contacts',
            'link' => 'contacts',
            'source' => 'non-db',
            'required' => true,
        ],
        'contacts' => [
            'name' => 'contacts',
            'type' => 'link',
            'relationship' => 'contacts_fr_memberships',
            'source' => 'non-db',
            'vname' => 'LBL_CONTACT',
        ],
        'level_id' => [
            'name' => 'level_id',
            'vname' => 'LBL_LEVEL_ID',
            'type' => 'id',
            'required' => true,
            'reportable' => false,
        ],
        'level_name' => [
            'name' => 'level_name',
            'rname' => 'name',
            'id_name' => 'level_id',
            'vname' => 'LBL_LEVEL_NAME',
            'type' => 'relate',
            'table' => 'fr_membership_levels',
            'module' => 'fr_MembershipLevels',
            'link' => 'fr_membership_levels',
            'source' => 'non-db',
            'required' => true,
        ],
        'fr_membership_levels' => [
            'name' => 'fr_membership_levels',
            'type' => 'link',
            'relationship' => 'fr_membership_levels_fr_memberships',
            'source' => 'non-db',
            'vname' => 'LBL_LEVEL',
        ],
        'donation_id' => [
            'name' => 'donation_id',
            'vname' => 'LBL_DONATION_ID',
            'type' => 'id',
            'reportable' => false,
        ],
        'donation_name' => [
            'name' => 'donation_name',
            'rname' => 'name',
            'id_name' => 'donation_id',
            'vname' => 'LBL_DONATION_NAME',
            'type' => 'relate',
            'table' => 'fr_donations',
            'module' => 'fr_Donations',
            'link' => 'fr_donations',
            'source' => 'non-db',
        ],
        'fr_donations' => [
            'name' => 'fr_donations',
            'type' => 'link',
            'relationship' => 'fr_donations_fr_memberships',
            'source' => 'non-db',
            'vname' => 'LBL_DONATION',
        ],
    ],
    'relationships' => [
        'contacts_fr_memberships' => [
            'lhs_module' => 'Contacts',
            'lhs_table' => 'contacts',
            'lhs_key' => 'id',
            'rhs_module' => 'fr_Memberships',
            'rhs_table' => 'fr_memberships',
            'rhs_key' => 'contact_id',
            'relationship_type' => 'one-to-many',
        ],
        'fr_donations_fr_memberships' => [
            'lhs_module' => 'fr_Donations',
            'lhs_table' => 'fr_donations',
            'lhs_key' => 'id',
            'rhs_module' => 'fr_Memberships',
            'rhs_table' => 'fr_memberships',
            'rhs_key' => 'donation_id',
            'relationship_type' => 'one-to-many',
        ],
    ],
    'indices' => [
        [
            'name' => 'idx_fr_memberships_contact',
            'type' => 'index',
            'fields' => ['contact_id', 'membership_status', 'deleted'],
        ],
        [
            'name' => 'idx_fr_memberships_expiry',
            'type' => 'index',
            'fields' => ['membership_status', 'expiration_date', 'deleted'],
        ],
    ],
    'optimistic_locking' => true,
    'unified_search' => true,
];

if (!class_exists('VardefManager')) {
    require_once 'include/SugarObjects/VardefManager.php';
}

VardefManager::createVardef(
    'fr_Memberships',
    'fr_Memberships',
    ['basic', 'assignable', 'security_groups']
);
