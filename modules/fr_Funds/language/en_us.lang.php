<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$mod_strings = [
    // Module & Navigation Titles
    'LBL_MODULE_NAME' => 'Funds',
    'LBL_MODULE_TITLE' => 'Funds: Home',
    'LBL_SEARCH_FORM_TITLE' => 'Fund Search',
    'LBL_LIST_FORM_TITLE' => 'Fund List',
    'LBL_NEW_FORM_TITLE' => 'New Fund',
    'LNK_NEW_RECORD' => 'Create Fund',
    'LNK_LIST' => 'View Funds',
    'LNK_IMPORT_FR_FUNDS' => 'Import Funds',
    'LBL_LIST_NAME' => 'Fund Name',

    // Standard Inherited Fields ('basic' & 'assignable' templates)
    'LBL_ID' => 'ID',
    'LBL_NAME' => 'Fund Name',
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

    // Custom Fund Fields
    'LBL_FUND_CODE' => 'Fund Code',
    'LBL_GL_ACCOUNT_NUMBER' => 'GL Account Number',
    'LBL_IS_RESTRICTED' => 'Is Restricted',
    'LBL_FUND_STATUS' => 'Status',
    'LBL_IS_TAX_DEDUCTIBLE' => 'Tax Deductible',
    'LBL_TAX_DEDUCTIBLE_PERCENT' => 'Tax Deductible Percent',
    'LBL_TAX_BENEFIT_AMOUNT' => 'Benefit Amount (FMV)',
    'LBL_TARGET_AMOUNT' => 'Target Amount',
    'LBL_TOTAL_RECEIVED' => 'Total Received',
    'LBL_CURRENCY' => 'Currency',

    // Subpanels
    'LBL_DONATIONS' => 'Donations',
    'LBL_PLEDGES' => 'Pledges',

    // License Settings
    'LBL_LICENSE_TITLE' => 'CRMFund License',
    'LBL_LICENSE_FORBIDDEN' => 'Only SuiteCRM administrators can manage the CRMFund license.',
    'LBL_LICENSE_TOKEN' => 'The form has expired. Reload the page and try again.',
    'LBL_LICENSE_HELP' => 'License validation sends your customer key, active user count, site URL, SuiteCRM version, and CRMFund version to the SuiteCRM Store. License status does not block CRMFund features.',
    'LBL_LICENSE_SCHEDULER_HELP' => 'The CRMFund license validation scheduled job runs daily at 3:00 AM. Keep it active for ongoing checks.',
    'LBL_LICENSE_KEY' => 'Customer license key',
    'LBL_LICENSE_ACTIVATE' => 'Save and validate',
    'LBL_LICENSE_REFRESH' => 'Check saved license',
    'LBL_LICENSE_STATUS' => 'Status',
    'LBL_LICENSE_USERS' => 'Active users',
    'LBL_LICENSE_ALLOWED' => 'Licensed users',
    'LBL_LICENSE_LAST_CHECK' => 'Last checked (UTC)',
    'LBL_LICENSE_NOT_CONFIGURED' => 'Not configured',
    'LBL_LICENSE_ACTIVE' => 'Active',
    'LBL_LICENSE_OVER_LIMIT' => 'Valid key, but the active user count exceeds the license',
    'LBL_LICENSE_INVALID' => 'Invalid or inactive license',
    'LBL_LICENSE_UNAVAILABLE' => 'License validation is unavailable',
    'LBL_LICENSE_GRACE' => 'Store unavailable; last valid license is within the seven-day grace period',
    'LBL_LICENSE_VERIFICATION_DUE' => 'License verification is overdue',
    'LBL_LICENSE_SAVED' => 'License key saved and checked.',
    'LBL_LICENSE_NOT_SAVED' => 'The key was not saved. Check it or try again when the Store is available.',
    'LBL_LICENSE_CHECKED' => 'License status checked.',
    'LBL_LICENSE_ERROR' => 'The license could not be checked. Contact your SuiteCRM administrator.',
];