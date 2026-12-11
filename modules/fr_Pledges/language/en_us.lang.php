<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$mod_strings = [
    // Module & Navigation Titles
    'LBL_MODULE_NAME' => 'Pledges',
    'LBL_MODULE_TITLE' => 'Pledges: Home',
    'LBL_SEARCH_FORM_TITLE' => 'Pledge Search',
    'LBL_LIST_FORM_TITLE' => 'Pledge List',
    'LBL_NEW_FORM_TITLE' => 'New Pledge',
    'LNK_NEW_RECORD' => 'Create Pledge',
    'LNK_LIST' => 'View Pledges',
    'LNK_IMPORT_FR_PLEDGES' => 'Import Pledges',
    'LBL_LIST_NAME' => 'Pledge Name',

    // Commitment & Financial Fields
    'LBL_TOTAL_COMMITMENT' => 'Total Commitment',
    'LBL_INSTALLMENT_AMOUNT' => 'Installment Amount',
    'LBL_AMOUNT_PAID' => 'Amount Paid',
    'LBL_BALANCE_REMAINING' => 'Balance Remaining',
    'LBL_CURRENCY' => 'Currency',

    // Schedule & Status Fields
    'LBL_FREQUENCY' => 'Frequency',
    'LBL_STATUS' => 'Status',
    'LBL_START_DATE' => 'Start Date',
    'LBL_NEXT_BILLING_DATE' => 'Next Billing Date',
    'LBL_END_DATE' => 'End Date',
    'LBL_GATEWAY_SUBSCRIPTION_ID' => 'Gateway Subscription ID',

    // Relationships & Relate Fields
    'LBL_CONTACT_ID' => 'Donor Contact ID',
    'LBL_CONTACT_NAME' => 'Donor',
    'LBL_CONTACT' => 'Donor',
    'LBL_ACCOUNT_ID' => 'Household / Organization ID',
    'LBL_ACCOUNT_NAME' => 'Household / Organization',
    'LBL_ACCOUNT' => 'Household / Organization',
    'LBL_FUND_ID' => 'Fund ID',
    'LBL_FUND_NAME' => 'Fund Designation',
    'LBL_FUND' => 'Fund',
    'LBL_CAMPAIGN_ID' => 'Campaign ID',
    'LBL_CAMPAIGN_NAME' => 'Campaign',
    'LBL_CAMPAIGN' => 'Campaign',

    // Subpanels
    'LBL_DONATIONS' => 'Donations',
    'LBL_DONATIONS_SUBPANEL_TITLE' => 'Donations',

    // Standard Inherited Fields ('basic' & 'assignable' templates)
    'LBL_ID' => 'ID',
    'LBL_NAME' => 'Pledge Name',
    'LBL_DATE_ENTERED' => 'Date Created',
    'LBL_DATE_MODIFIED' => 'Date Modified',
    'LBL_MODIFIED' => 'Modified By',
    'LBL_MODIFIED_ID' => 'Modified By Id',
    'LBL_MODIFIED_NAME' => 'Modified By Name',
    'LBL_CREATED' => 'Created By',
    'LBL_CREATED_ID' => 'Created By Id',
    'LBL_DESCRIPTION' => 'Description',
    'LBL_DELETED' => 'Deleted',
    'LBL_ASSIGNED_TO_ID' => 'Assigned User Id',
    'LBL_ASSIGNED_TO_NAME' => 'Assigned to',
];
$mod_strings['LBL_PRINT_AS_PDF'] = 'Print as PDF';
$mod_strings['LBL_EMAIL_PDF'] = 'Email PDF';
$mod_strings['LBL_NO_TEMPLATE'] = 'No active PDF templates exist for this module. Create one under PDF Templates (type: fr_Pledges).';
