<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$mod_strings = array(
    'LBL_TAX_RECEIPT_TITLE' => 'Tax Receipt',
    'LBL_TAX_RECEIPT_FOR' => 'Generate a consolidated tax receipt for %s.',
    'LBL_TAX_RECEIPT_YEAR' => 'Tax Year',
    'LBL_TAX_RECEIPT_TEMPLATE' => 'PDF Template',
    'LBL_TAX_RECEIPT_DELIVERY' => 'Delivery',
    'LBL_TAX_RECEIPT_DELIVERY_DOWNLOAD' => 'Download PDF',
    'LBL_TAX_RECEIPT_DELIVERY_PRINT' => 'Open PDF in browser (print)',
    'LBL_TAX_RECEIPT_DELIVERY_EMAIL' => 'Email to donor (draft)',
    'LBL_TAX_RECEIPT_GENERATE' => 'Generate Receipt',
    'LBL_TAX_RECEIPT_HINT' => 'The receipt is always saved to Documents and linked to this contact.',
    'LBL_TAX_RECEIPT_NO_TEMPLATE' => 'No active Tax Receipt templates exist. Create one under PDF Templates (type: Tax Receipts).',
    'LBL_TAX_RECEIPT_INVALID_CONTACT' => 'Invalid or inaccessible contact record.',
    'LBL_TAX_RECEIPT_INVALID_YEAR' => 'Invalid tax year.',
    'LBL_TAX_RECEIPT_INVALID_TEMPLATE' => 'Invalid or inactive tax receipt template.',
    'LBL_TAX_RECEIPT_NO_DONATIONS' => 'No completed donations were found for %d. Nothing to receipt.',
    'LBL_TAX_RECEIPT_PDF_FAILED' => 'Unable to generate the receipt PDF.',
    'LBL_TAX_RECEIPT_SAVE_FAILED' => 'Unable to save the receipt to Documents.',
    'LBL_TAX_RECEIPT_NO_EMAIL' => 'This contact has no primary email address; the receipt was saved to Documents.',
    'LBL_TAX_RECEIPT_EMAIL_FAILED' => 'Unable to create the email draft; the receipt was saved to Documents.',
    'LBL_TAX_RECEIPT_EMAIL_SUBJECT' => 'Tax Receipt %d - %s',
    'LBL_TAX_RECEIPT_EMAIL_BODY' => 'Dear %s,<br><br>Please find attached your consolidated tax receipt for %d.',
);
