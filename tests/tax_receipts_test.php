<?php

define('sugarEntry', true);

require __DIR__ . '/../manifest.php';
require __DIR__ . '/../custom/Extension/application/Ext/Language/en_us.fr_fundraising.php';
require __DIR__ . '/../custom/Extension/modules/Contacts/Ext/Language/en_us.fr_fundraising.php';
require __DIR__ . '/../modules/fr_TaxReceipts/TaxReceiptService.php';

function checkTaxReceipt($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// Manifest wiring
$copyTargets = array_column($installdefs['copy'], 'to');
checkTaxReceipt(
    in_array('modules/fr_TaxReceipts', $copyTargets, true),
    'manifest must copy modules/fr_TaxReceipts into the SuiteCRM instance'
);
checkTaxReceipt(
    in_array('<basepath>/scripts/post_install.php', $installdefs['post_execute'] ?? array(), true),
    'post-install script must be registered in the manifest'
);

// Entry point registration
$registry = file_get_contents(__DIR__ . '/../custom/Extension/application/Ext/EntryPointRegistry/fr_tax_receipt.php');
checkTaxReceipt(
    strpos($registry, "entry_point_registry['frTaxReceipt']") !== false
        && strpos($registry, 'modules/fr_TaxReceipts/frtaxreceipt.php') !== false,
    'frTaxReceipt entry point must be registered'
);

// PDF template type must be selectable in the AOS template editor
checkTaxReceipt(
    ($app_list_strings['pdf_template_type_dom']['fr_TaxReceipts'] ?? '') === 'Tax Receipts',
    'pdf_template_type_dom must include the fr_TaxReceipts type'
);

// Contacts button label
checkTaxReceipt(
    ($mod_strings['LBL_TAX_RECEIPTS'] ?? '') === 'Tax Receipts',
    'Contacts language pack must define LBL_TAX_RECEIPTS for the detail view button'
);

// Post-install must install the starter template and the detail view button
$postInstall = file_get_contents(__DIR__ . '/../scripts/post_install.php');
checkTaxReceipt(
    strpos($postInstall, "'fr_TaxReceipts'") !== false,
    'post-install must create a starter Tax Receipts PDF template'
);
checkTaxReceipt(
    strpos($postInstall, 'fr_install_tax_receipt_button') !== false
        && strpos($postInstall, 'FR_TAX_RECEIPTS') !== false,
    'post-install must merge the Tax Receipts button into the Contacts detail view'
);

// Service constants and pure helpers
$service = new TaxReceiptService();
checkTaxReceipt(
    TaxReceiptService::TEMPLATE_TYPE === 'fr_TaxReceipts',
    'TaxReceiptService template type must be fr_TaxReceipts'
);
checkTaxReceipt($service->isValidYear((int) date('Y')), 'current year must be valid');
checkTaxReceipt(!$service->isValidYear((int) date('Y') + 1), 'future years must be rejected');
checkTaxReceipt(!$service->isValidYear('abcd'), 'non-numeric years must be rejected');

$contact = new stdClass();
$contact->name = 'José O\'Brien <script>';
$fileName = $service->receiptFileName($contact, 2025);
checkTaxReceipt(strpos($fileName, '<') === false && strpos($fileName, '>') === false, 'receipt file name must be filesystem safe');
checkTaxReceipt(substr($fileName, -4) === '.pdf', 'receipt file name must end in .pdf');
checkTaxReceipt(strpos($fileName, '2025') !== false, 'receipt file name must contain the tax year');

echo "tax_receipts_test: all checks passed\n";
