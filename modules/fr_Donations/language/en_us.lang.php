<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$mod_strings = [
    // Module & Navigation Titles
    'LBL_MODULE_NAME' => 'Donations',
    'LBL_MODULE_TITLE' => 'Donations: Home',
    'LBL_SEARCH_FORM_TITLE' => 'Donation Search',
    'LBL_LIST_FORM_TITLE' => 'Donation List',
    'LBL_NEW_FORM_TITLE' => 'New Donation',
    'LNK_NEW_RECORD' => 'Record Donation',
    'LNK_LIST' => 'View Donations',
    'LNK_IMPORT_FR_DONATIONS' => 'Import Donations',
    'LBL_LIST_NAME' => 'Donation Reference',

    // Gift & Transaction Fields
    'LBL_AMOUNT' => 'Amount',
    'LBL_TAX_DEDUCTIBLE_AMOUNT' => 'Tax-Deductible Amount',
    'LBL_CURRENCY' => 'Currency',
    'LBL_DATE_RECEIVED' => 'Date Received',
    'LBL_STATUS' => 'Status',
    'LBL_GIFT_TYPE' => 'Gift Type',
    'LBL_PAYMENT_METHOD' => 'Payment Method',
    'LBL_TRANSACTION_ID' => 'Transaction ID',
    'LBL_IS_ANONYMOUS' => 'Anonymous Gift',
    'LBL_RECEIPT_SENT_DATE' => 'Tax Receipt Sent Date',

    // Relationships & Relate Fields
    'LBL_CONTACT_ID' => 'Donor Contact ID',
    'LBL_CONTACT_NAME' => 'Donor',
    'LBL_CONTACT' => 'Donor',
    'LBL_SOFT_CREDIT_CONTACT_ID' => 'Soft Credit Contact ID',
    'LBL_SOFT_CREDIT_CONTACT' => 'Soft Credit Donor',
    'LBL_ACCOUNT_ID' => 'Household / Organization ID',
    'LBL_ACCOUNT_NAME' => 'Household / Organization',
    'LBL_ACCOUNT' => 'Household / Organization',
    'LBL_FUND_ID' => 'Fund ID',
    'LBL_FUND_NAME' => 'Fund Designation',
    'LBL_FUND' => 'Fund',
    'LBL_PLEDGE_ID' => 'Pledge ID',
    'LBL_PLEDGE_NAME' => 'Pledge Schedule',
    'LBL_PLEDGE' => 'Pledge',
    'LBL_CAMPAIGN_ID' => 'Campaign ID',
    'LBL_CAMPAIGN_NAME' => 'Campaign',
    'LBL_CAMPAIGN' => 'Campaign',
    'LBL_OPPORTUNITY_ID' => 'Opportunity ID',
    'LBL_OPPORTUNITY_NAME' => 'Major Gift / Grant Opportunity',
    'LBL_OPPORTUNITY' => 'Opportunity',
    'fr_donation_status_list' => array(
        'Pending'   => 'Pending',
        'Completed' => 'Completed',
        'Failed'    => 'Failed',
        'Cancelled' => 'Cancelled',
    ),

    'LBL_DONATION_STATUS' => 'Donation Status',
    'LBL_PAYMENT_GATEWAY' => 'Payment Gateway',
    'LBL_IS_RECURRING' => 'Recurring Gift',
    'LBL_RECURRING_FREQUENCY' => 'Recurring Frequency',
    'LBL_SUBSCRIPTION_ID' => 'Subscription ID',
];

$mod_strings['LBL_PRINT_AS_PDF'] = 'Print as PDF';
$mod_strings['LBL_EMAIL_PDF'] = 'Email PDF';
$mod_strings['LBL_NO_TEMPLATE'] = 'No active PDF templates exist for this module. Create one under PDF Templates (type: fr_Donations).';
