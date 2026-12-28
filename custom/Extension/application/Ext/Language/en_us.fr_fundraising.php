<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

// Module Navigation & Plural Display Labels
$app_list_strings['moduleList']['fr_Funds'] = 'Funds';
$app_list_strings['moduleList']['fr_Pledges'] = 'Pledges';
$app_list_strings['moduleList']['fr_Donations'] = 'Donations';

// Module Singular Display Labels (used in Create menus, Subpanels, and Dashlets)
$app_list_strings['moduleListSingular']['fr_Funds'] = 'Fund';
$app_list_strings['moduleListSingular']['fr_Pledges'] = 'Pledge';
$app_list_strings['moduleListSingular']['fr_Donations'] = 'Donation';

$app_list_strings['moduleList']['fr_MembershipLevels'] = 'Membership Levels';
$app_list_strings['moduleList']['fr_Memberships'] = 'Memberships';
$app_list_strings['moduleListSingular']['fr_MembershipLevels'] = 'Membership Level';
$app_list_strings['moduleListSingular']['fr_Memberships'] = 'Membership';
$app_strings['LBL_GROUPTAB_CRMFUND'] = 'CRMFund';

$app_list_strings['fr_membership_level_status_list'] = [
    'Active' => 'Active',
    'Inactive' => 'Inactive',
];

$app_list_strings['fr_membership_status_list'] = [
    'Pending' => 'Pending',
    'Active' => 'Active',
    'Expired' => 'Expired',
    'Cancelled' => 'Cancelled',
];

// fr_Funds: Status Dropdown
$app_list_strings['fr_fund_status_list'] = [
    'Active' => 'Active',
    'Inactive' => 'Inactive',
    'Closed' => 'Closed',
];

// fr_Pledges: Frequency Dropdown
$app_list_strings['fr_pledge_frequency_list'] = [
    'Monthly' => 'Monthly',
    'Quarterly' => 'Quarterly',
    'Semi-Annually' => 'Semi-Annually',
    'Annually' => 'Annually',
];

// fr_Pledges: Status Dropdown
$app_list_strings['fr_pledge_status_list'] = [
    'Active' => 'Active',
    'Paused' => 'Paused',
    'Completed' => 'Completed',
    'Cancelled' => 'Cancelled',
    'Defaulted' => 'Defaulted',
];

// fr_Donations: Status Dropdown
$app_list_strings['fr_donation_status_list'] = [
    'Pending' => 'Pending',
    'Completed' => 'Completed',
    'Failed' => 'Failed',
    'Refunded' => 'Refunded',
    'Voided' => 'Voided',
];

// Recurring gift frequency (fr_Donations + Contacts)
$app_list_strings['fr_recurring_frequency_list'] = [
    'Monthly' => 'Monthly',
    'Quarterly' => 'Quarterly',
    'Yearly' => 'Yearly',
];

// Contacts: recurring subscription status
$app_list_strings['fr_recurring_status_list'] = [
    '' => '',
    'Pending' => 'Pending Confirmation',
    'Active' => 'Active',
    'Paused' => 'Paused',
    'Canceling' => 'Canceling',
    'Canceled' => 'Canceled',
];

// fr_Donations: Gift Type Dropdown
$app_list_strings['fr_gift_type_list'] = [
    'One-Time' => 'One-Time',
    'Recurring Installment' => 'Recurring Installment',
    'Pledge Payment' => 'Pledge Payment',
    'Matching' => 'Matching Gift',
    'In-Kind' => 'In-Kind',
];

// Donations and Memberships: Payment Method Dropdown
$app_list_strings['fr_payment_method_list'] = [
    'Credit Card' => 'Credit Card',
    'ACH' => 'ACH / Bank Transfer',
    'Check' => 'Check',
    'Cash' => 'Cash',
    'Split Tender' => 'Split Tender',
    'In-Kind' => 'In-Kind / Ticket Donation',
    'DAF' => 'Donor-Advised Fund (DAF)',
    'Stock' => 'Stock / Securities',
    'Wire' => 'Wire Transfer',
];

// Contacts: Donor Status Dropdown
$app_list_strings['fr_donor_status_list'] = [
    'Prospect' => 'Prospect',
    'Active' => 'Active',
    'Lapsed' => 'Lapsed',
    'Major' => 'Major Donor',
    'Do Not Solicit' => 'Do Not Solicit',
];

// Contacts: Tax Receipt Preference Dropdown
$app_list_strings['fr_tax_receipt_pref_list'] = [
    'Email' => 'Email (Per Gift)',
    'Annual Summary' => 'Annual Consolidated Summary',
    'Mail' => 'Postal Mail',
    'None' => 'None',
];

// Accounts: Organization Type Dropdown
$app_list_strings['fr_org_type_list'] = [
    'Household' => 'Household',
    'Foundation' => 'Foundation',
    'Corporate' => 'Corporate Sponsor',
    'DAF' => 'Donor-Advised Fund',
    'Government' => 'Government / Municipal',
];
// PDF Template types
$app_list_strings['pdf_template_type_dom']['fr_Donations'] = 'Donation Acknowledgements';
$app_list_strings['pdf_template_type_dom']['fr_Pledges'] = 'Pledge Acknowledgements';
$app_list_strings['pdf_template_type_dom']['fr_Memberships'] = 'Membership Renewals';
$app_list_strings['pdf_template_type_dom']['fr_TaxReceipts'] = 'Tax Receipts';
