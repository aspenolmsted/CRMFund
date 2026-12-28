<?php
/**
 * CRMFund Tax Receipts entry point.
 *
 * task=form     - render the year/template/delivery chooser for a contact
 * task=generate - build the PDF, archive it as a Document linked to the
 *                 contact, and optionally attach it to an email draft
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'modules/fr_TaxReceipts/TaxReceiptService.php';
require_once 'modules/fr_TaxReceipts/language/en_us.lang.php';

$service = new TaxReceiptService();
$task = isset($_REQUEST['task']) ? (string) $_REQUEST['task'] : 'form';
$contactId = isset($_REQUEST['contact_id']) ? (string) $_REQUEST['contact_id'] : '';

$contact = $service->findContact($contactId);
if (!$contact) {
    sugar_die($mod_strings['LBL_TAX_RECEIPT_INVALID_CONTACT']);
}

if ($task === 'generate') {
    frTaxReceiptGenerate($service, $contact, $mod_strings);
} else {
    frTaxReceiptForm($service, $contact, $mod_strings);
}

function frTaxReceiptForm(TaxReceiptService $service, $contact, array $mod_strings)
{
    global $app_strings, $sugar_config;

    $templates = $service->getTemplates();
    $years = $service->getYearOptions($contact->id);
    $latestGiftYear = $service->getLatestGiftYear($contact->id);
    $selectedYear = isset($_REQUEST['year']) && $service->isValidYear($_REQUEST['year'])
        ? (int) $_REQUEST['year']
        : ($latestGiftYear ? min($latestGiftYear, (int) date('Y')) : (int) date('Y'));
    $selectedTemplate = isset($_REQUEST['template_id']) ? (string) $_REQUEST['template_id'] : '';
    $delivery = isset($_REQUEST['delivery']) ? (string) $_REQUEST['delivery'] : 'download';

    $contactId = htmlspecialchars($contact->id, ENT_QUOTES, 'UTF-8');
    $contactName = (string) $contact->name;
    $siteUrl = htmlspecialchars($sugar_config['site_url'], ENT_QUOTES, 'UTF-8');

    $yearOptions = '';
    foreach ($years as $y) {
        $sel = $y === $selectedYear ? ' selected' : '';
        $yearOptions .= '<option value="' . $y . '"' . $sel . '>' . $y . '</option>';
    }

    $templateOptions = '';
    foreach ($templates as $id => $name) {
        $sel = $id === $selectedTemplate ? ' selected' : '';
        $templateOptions .= '<option value="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '"' . $sel . '>'
            . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</option>';
    }

    $deliveries = array('download', 'print', 'email');
    $deliveryRadios = '';
    foreach ($deliveries as $d) {
        $checked = $d === $delivery ? ' checked' : '';
        $label = isset($mod_strings['LBL_TAX_RECEIPT_DELIVERY_' . strtoupper($d)])
            ? $mod_strings['LBL_TAX_RECEIPT_DELIVERY_' . strtoupper($d)]
            : ucfirst($d);
        $deliveryRadios .= '<label><input type="radio" name="delivery" value="' . $d . '"' . $checked . '> '
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</label><br>';
    }

    $noTemplates = !$templates;
    $templateWarning = '';
    if ($noTemplates) {
        $templateWarning = '<p style="color:#b00;">' . htmlspecialchars($mod_strings['LBL_TAX_RECEIPT_NO_TEMPLATE'], ENT_QUOTES, 'UTF-8') . '</p>';
    }

    $backUrl = 'index.php?module=Contacts&action=DetailView&record=' . $contactId;

    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>'
        . htmlspecialchars($mod_strings['LBL_TAX_RECEIPT_TITLE'], ENT_QUOTES, 'UTF-8') . '</title>'
        . '<style>'
        . 'body{font-family:Arial,Helvetica,sans-serif;margin:2em;color:#333;}'
        . 'h1{font-size:1.4em;} .box{border:1px solid #ccc;padding:1em 1.5em;max-width:40em;background:#fafafa;}'
        . 'label{display:block;margin:.8em 0 .2em;font-weight:bold;} select,input[type=text]{padding:.3em;width:100%;max-width:30em;}'
        . '.actions{margin-top:1.2em;} .button{padding:.4em 1em;cursor:pointer;} .hint{color:#666;font-size:.9em;}'
        . '</style></head><body>'
        . '<h1>' . htmlspecialchars($mod_strings['LBL_TAX_RECEIPT_TITLE'], ENT_QUOTES, 'UTF-8') . '</h1>'
        . '<p>' . htmlspecialchars(sprintf($mod_strings['LBL_TAX_RECEIPT_FOR'], $contactName), ENT_QUOTES, 'UTF-8') . '</p>'
        . '<div class="box">'
        . '<form method="post" action="' . $siteUrl . '/index.php?entryPoint=frTaxReceipt">'
        . '<input type="hidden" name="task" value="generate">'
        . '<input type="hidden" name="contact_id" value="' . $contactId . '">'
        . '<label for="year">' . htmlspecialchars($mod_strings['LBL_TAX_RECEIPT_YEAR'], ENT_QUOTES, 'UTF-8') . '</label>'
        . '<select id="year" name="year">' . $yearOptions . '</select>'
        . '<label for="template_id">' . htmlspecialchars($mod_strings['LBL_TAX_RECEIPT_TEMPLATE'], ENT_QUOTES, 'UTF-8') . '</label>'
        . '<select id="template_id" name="template_id"' . ($noTemplates ? ' disabled' : '') . '>' . $templateOptions . '</select>'
        . $templateWarning
        . '<label>' . htmlspecialchars($mod_strings['LBL_TAX_RECEIPT_DELIVERY'], ENT_QUOTES, 'UTF-8') . '</label>'
        . $deliveryRadios
        . '<p class="hint">' . htmlspecialchars($mod_strings['LBL_TAX_RECEIPT_HINT'], ENT_QUOTES, 'UTF-8') . '</p>'
        . '<div class="actions">'
        . '<button type="submit" class="button"' . ($noTemplates ? ' disabled' : '') . '>'
        . htmlspecialchars($mod_strings['LBL_TAX_RECEIPT_GENERATE'], ENT_QUOTES, 'UTF-8') . '</button> '
        . '<a href="' . $backUrl . '">' . htmlspecialchars($app_strings['LBL_CANCEL_BUTTON'] ?? 'Cancel', ENT_QUOTES, 'UTF-8') . '</a>'
        . '</div></form></div></body></html>';
}

function frTaxReceiptGenerate(TaxReceiptService $service, $contact, array $mod_strings)
{
    global $sugar_config;

    $year = isset($_REQUEST['year']) ? (int) $_REQUEST['year'] : 0;
    $templateId = isset($_REQUEST['template_id']) ? (string) $_REQUEST['template_id'] : '';
    $delivery = isset($_REQUEST['delivery']) ? (string) $_REQUEST['delivery'] : 'download';

    $fail = function ($message) use ($contact) {
        sugar_die(htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
            . '<br><br><a href="index.php?module=Contacts&action=DetailView&record=' . htmlspecialchars($contact->id, ENT_QUOTES) . '">'
            . 'Back to contact</a>');
    };

    if (!$service->isValidYear($year)) {
        $fail($mod_strings['LBL_TAX_RECEIPT_INVALID_YEAR']);
    }
    $template = $service->findTemplate($templateId);
    if (!$template) {
        $fail($mod_strings['LBL_TAX_RECEIPT_INVALID_TEMPLATE']);
    }
    if (!in_array($delivery, array('download', 'print', 'email'), true)) {
        $delivery = 'download';
    }

    $rows = $service->getDonations($contact->id, $year);
    if (!$rows) {
        $fail(sprintf($mod_strings['LBL_TAX_RECEIPT_NO_DONATIONS'], $year));
    }

    $fileName = $service->receiptFileName($contact, $year);

    // Always archive the receipt as a Document linked to the contact.
    $tmpName = 'fr_tax_receipt_' . create_guid() . '.pdf';
    $tmpPath = rtrim(str_replace('\\', '/', $sugar_config['upload_dir']), '/') . '/' . $tmpName;
    $service->generatePdf($template, $contact, $year, $rows, $tmpPath, 'F');
    if (!is_file($tmpPath)) {
        $fail($mod_strings['LBL_TAX_RECEIPT_PDF_FAILED']);
    }

    $document = $service->saveDocument($contact, $year, $fileName, $tmpPath);
    if (!$document) {
        @unlink($tmpPath);
        $fail($mod_strings['LBL_TAX_RECEIPT_SAVE_FAILED']);
    }

    if ($delivery === 'email') {
        if (empty($contact->email1)) {
            @unlink($tmpPath);
            $fail($mod_strings['LBL_TAX_RECEIPT_NO_EMAIL']);
        }
        $subject = sprintf($mod_strings['LBL_TAX_RECEIPT_EMAIL_SUBJECT'], $year, $contact->name);
        $body = '<p>' . sprintf($mod_strings['LBL_TAX_RECEIPT_EMAIL_BODY'], htmlspecialchars((string) $contact->name, ENT_QUOTES, 'UTF-8'), (int) $year) . '</p>';
        $email = $service->createEmailDraft($contact, $subject, $body, $tmpPath, $fileName);
        if (!$email) {
            @unlink($tmpPath);
            $fail($mod_strings['LBL_TAX_RECEIPT_EMAIL_FAILED']);
        }
        @unlink($tmpPath);
        header('Location: index.php?action=ComposeViewWithPdfTemplate&module=Emails&return_module=Contacts&return_action=DetailView&return_id=' . urlencode($contact->id) . '&record=' . urlencode($email->id));
        exit;
    }

    // download or inline print
    $disposition = $delivery === 'print' ? 'inline' : 'attachment';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . $disposition . '; filename="' . str_replace('"', '', $fileName) . '"');
    header('Content-Length: ' . filesize($tmpPath));
    readfile($tmpPath);
    @unlink($tmpPath);
    exit;
}
