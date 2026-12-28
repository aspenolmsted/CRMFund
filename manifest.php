<?php

$manifest = array(
    'acceptable_sugar_versions' => array(
        'regex_matches' => array(
            '^6\.5\.[0-9]+$',
            '^7\.[0-9]+\.[0-9]+$',
            '^8\.[0-9]+\.[0-9]+$',
        ),
    ),
    'acceptable_sugar_flavors' => array(
        'CE',
        'PRO',
        'ENT',
    ),
    'readme' => 'README.md',
    'key' => 'fr_fundraising_ext',
    'author' => 'Aspen Olmsted',
    'description' => 'Fundraising and donor management extension for SuiteCRM adding Donations (fr_Donations), Funds (fr_Funds), and Pledges (fr_Pledges) along with native module relationships, payment tracking, and status-aware donor rollups.',
    'icon' => '',
    'is_uninstallable' => true,
    'name' => 'SuiteCRM Fundraising Extension',
    'published_date' => '2026-12-22 12:00:00',
    'type' => 'module',
    'version' => '1.5.0',
    'remove_tables' => 'prompt',
);

$installdefs = array(
    'id' => 'fr_fundraising_ext',

    // 1. Register Custom Beans & Modules
    'beans' => array(
        array(
            'module' => 'fr_MembershipLevels',
            'class' => 'fr_MembershipLevels',
            'path' => 'modules/fr_MembershipLevels/fr_MembershipLevels.php',
            'tab' => true,
        ),
        array(
            'module' => 'fr_Memberships',
            'class' => 'fr_Memberships',
            'path' => 'modules/fr_Memberships/fr_Memberships.php',
            'tab' => true,
        ),
        array(
            'module' => 'fr_Funds',
            'class' => 'fr_Funds',
            'path' => 'modules/fr_Funds/fr_Funds.php',
            'tab' => true,
        ),
        array(
            'module' => 'fr_Pledges',
            'class' => 'fr_Pledges',
            'path' => 'modules/fr_Pledges/fr_Pledges.php',
            'tab' => true,
        ),
        array(
            'module' => 'fr_Donations',
            'class' => 'fr_Donations',
            'path' => 'modules/fr_Donations/fr_Donations.php',
            'tab' => true,
        ),
    ),

    // 2. Copy Module Directories & Custom Extensions
    'copy' => array(
        array(
            'from' => '<basepath>/modules/fr_MembershipLevels',
            'to' => 'modules/fr_MembershipLevels',
        ),
        array(
            'from' => '<basepath>/modules/fr_Memberships',
            'to' => 'modules/fr_Memberships',
        ),
        array(
            'from' => '<basepath>/modules/fr_Funds',
            'to' => 'modules/fr_Funds',
        ),
        array(
            'from' => '<basepath>/modules/fr_Pledges',
            'to' => 'modules/fr_Pledges',
        ),
        array(
            'from' => '<basepath>/modules/fr_Donations',
            'to' => 'modules/fr_Donations',
        ),
        array(
            'from' => '<basepath>/modules/fr_TaxReceipts',
            'to' => 'modules/fr_TaxReceipts',
        ),
        array(
            'from' => '<basepath>/modules/fr_DonorPortal',
            'to' => 'modules/fr_DonorPortal',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Contacts',
            'to' => 'custom/Extension/modules/Contacts',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Accounts',
            'to' => 'custom/Extension/modules/Accounts',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Campaigns',
            'to' => 'custom/Extension/modules/Campaigns',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Opportunities',
            'to' => 'custom/Extension/modules/Opportunities',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Schedulers',
            'to' => 'custom/Extension/modules/Schedulers',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Administration',
            'to' => 'custom/Extension/modules/Administration',
        ),
        array(
            'from' => '<basepath>/custom/Extension/application/Ext/EntryPointRegistry',
            'to' => 'custom/Extension/application/Ext/EntryPointRegistry',
        ),
    ),

    'post_execute' => array(
        '<basepath>/scripts/post_install.php',
    ),

    // 3. Language Strings & Dropdown Lists
    'language' => array(
        array(
            'from' => '<basepath>/custom/Extension/application/Ext/Language/en_us.fr_fundraising.php',
            'to_module' => 'application',
            'language' => 'en_us',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Administration/Ext/Language/en_us.crmfund_license.php',
            'to_module' => 'Administration',
            'language' => 'en_us',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Schedulers/Ext/Language/en_us.crmfund_license.php',
            'to_module' => 'Schedulers',
            'language' => 'en_us',
        ),
    ),

    // 4. Logic Hooks (Donor, Account, Campaign, Fund, and Pledge Rollups)
    'logic_hooks' => array(
        array(
            'module' => 'fr_Donations',
            'hook' => 'before_save',
            'order' => 10,
            'description' => 'Default donation name to donor and date received',
            'file' => 'modules/fr_Donations/DonationDefaultsHook.php',
            'class' => 'DonationDefaultsHook',
            'function' => 'beforeSave',
        ),
        array(
            'module' => 'fr_Memberships',
            'hook' => 'before_save',
            'order' => 10,
            'description' => 'Default membership expiration date and name from the selected level',
            'file' => 'modules/fr_Memberships/MembershipHook.php',
            'class' => 'MembershipHook',
            'function' => 'beforeSave',
        ),
        array(
            'module' => 'fr_Donations',
            'hook' => 'after_save',
            'order' => 10,
            'description' => 'Recalculate donor, account, campaign, fund, and pledge totals for completed donations on save',
            'file' => 'modules/fr_Donations/DonorRollupHook.php',
            'class' => 'DonorRollupHook',
            'function' => 'updateRollupsOnSave',
        ),
        array(
            'module' => 'fr_Donations',
            'hook' => 'after_retrieve',
            'order' => 10,
            'description' => 'Expose donor contact/account to PDF templates',
            'file' => 'modules/fr_Funds/PdfContextHook.php',
            'class' => 'PdfContextHook',
            'function' => 'afterRetrieve',
        ),
        array(
            'module' => 'fr_Pledges',
            'hook' => 'after_retrieve',
            'order' => 10,
            'description' => 'Expose donor contact/account to PDF templates',
            'file' => 'modules/fr_Funds/PdfContextHook.php',
            'class' => 'PdfContextHook',
            'function' => 'afterRetrieve',
        ),
        array(
            'module' => 'fr_Memberships',
            'hook' => 'after_retrieve',
            'order' => 10,
            'description' => 'Expose member contact to PDF templates',
            'file' => 'modules/fr_Funds/PdfContextHook.php',
            'class' => 'PdfContextHook',
            'function' => 'afterRetrieve',
        ),
        array(
            'module' => 'fr_Donations',
            'hook' => 'after_delete',
            'order' => 10,
            'description' => 'Recalculate donor, account, campaign, fund, and pledge totals on donation delete',
            'file' => 'modules/fr_Donations/DonorRollupHook.php',
            'class' => 'DonorRollupHook',
            'function' => 'updateRollupsOnDelete',
        ),
    ),

    // 5. Custom Fields on Native Modules (Contacts, Accounts, Campaigns, Opportunities)
    'custom_fields' => array(
        // Contacts
        array(
            'name' => 'donor_status_c',
            'label' => 'LBL_DONOR_STATUS',
            'type' => 'enum',
            'module' => 'Contacts',
            'ext1' => 'fr_donor_status_list',
            'default_value' => 'Prospect',
            'audited' => true,
        ),
        array(
            'name' => 'lifetime_giving_c',
            'label' => 'LBL_LIFETIME_GIVING',
            'type' => 'currency',
            'module' => 'Contacts',
            'default_value' => '0.00',
            'readonly' => true,
        ),
        array(
            'name' => 'largest_gift_c',
            'label' => 'LBL_LARGEST_GIFT',
            'type' => 'currency',
            'module' => 'Contacts',
            'default_value' => '0.00',
            'readonly' => true,
        ),
        array(
            'name' => 'last_gift_date_c',
            'label' => 'LBL_LAST_GIFT_DATE',
            'type' => 'date',
            'module' => 'Contacts',
            'readonly' => true,
        ),
        array(
            'name' => 'tax_receipt_pref_c',
            'label' => 'LBL_TAX_RECEIPT_PREF',
            'type' => 'enum',
            'module' => 'Contacts',
            'ext1' => 'fr_tax_receipt_pref_list',
            'default_value' => 'Email',
        ),
        array(
            'name' => 'anonymous_donor_c',
            'label' => 'LBL_ANONYMOUS_DONOR',
            'type' => 'bool',
            'module' => 'Contacts',
            'default_value' => '0',
        ),

        // Accounts
        array(
            'name' => 'org_type_c',
            'label' => 'LBL_ORG_TYPE',
            'type' => 'enum',
            'module' => 'Accounts',
            'ext1' => 'fr_org_type_list',
            'default_value' => 'Household',
        ),
        array(
            'name' => 'matching_gift_ratio_c',
            'label' => 'LBL_MATCHING_GIFT_RATIO',
            'type' => 'decimal',
            'len' => '5,2',
            'module' => 'Accounts',
            'default_value' => '1.00',
        ),
        array(
            'name' => 'grant_cycle_c',
            'label' => 'LBL_GRANT_CYCLE',
            'type' => 'varchar',
            'len' => 100,
            'module' => 'Accounts',
        ),
        array(
            'name' => 'lifetime_giving_c',
            'label' => 'LBL_LIFETIME_GIVING',
            'type' => 'currency',
            'module' => 'Accounts',
            'default_value' => '0.00',
            'readonly' => true,
        ),

        // Campaigns
        array(
            'name' => 'fundraising_goal_c',
            'label' => 'LBL_FUNDRAISING_GOAL',
            'type' => 'currency',
            'module' => 'Campaigns',
            'default_value' => '0.00',
        ),
        array(
            'name' => 'total_pledged_c',
            'label' => 'LBL_TOTAL_PLEDGED',
            'type' => 'currency',
            'module' => 'Campaigns',
            'default_value' => '0.00',
            'readonly' => true,
        ),
        array(
            'name' => 'total_received_c',
            'label' => 'LBL_TOTAL_RECEIVED',
            'type' => 'currency',
            'module' => 'Campaigns',
            'default_value' => '0.00',
            'readonly' => true,
        ),
        array(
            'name' => 'appeal_code_c',
            'label' => 'LBL_APPEAL_CODE',
            'type' => 'varchar',
            'len' => 50,
            'module' => 'Campaigns',
        ),

        // Opportunities
        array(
            'name' => 'grant_deadline_c',
            'label' => 'LBL_GRANT_DEADLINE',
            'type' => 'date',
            'module' => 'Opportunities',
        ),
        array(
            'name' => 'installment_count_c',
            'label' => 'LBL_INSTALLMENT_COUNT',
            'type' => 'int',
            'module' => 'Opportunities',
            'default_value' => '1',
        ),
    ),
);