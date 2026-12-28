<?php
/**
 * CRMFund Donor Portal entry point.
 *
 * Token-secured endpoint used by the WordPress and Joomla donation
 * extensions so logged-in donors can download their own tax receipts
 * without a SuiteCRM login.
 *
 * task=receipt - stream a tax receipt PDF for a contact + tax year
 *
 * Authorization is purely by HMAC token:
 *   token = hash_hmac('sha256', "<contact_id>|<year>|<expires>", <key>)
 *   key   = $sugar_config['crmfund_donor_secret'] ?? $sugar_config['unique_key']
 * The site extension must be configured with the same key.
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'modules/fr_TaxReceipts/TaxReceiptService.php';

function frDonorPortalFail($message)
{
    header('Content-Type: text/plain; charset=utf-8');
    http_response_code(403);
    echo $message . "\n";
    exit;
}

function frDonorPortalKey()
{
    global $sugar_config;

    if (!empty($sugar_config['crmfund_donor_secret'])) {
        return (string) $sugar_config['crmfund_donor_secret'];
    }
    return (string) ($sugar_config['unique_key'] ?? '');
}

function frDonorPortalFirstTemplate()
{
    $service = new TaxReceiptService();
    $templates = $service->getTemplates();
    foreach ($templates as $id => $name) {
        $template = BeanFactory::newBean('AOS_PDF_Templates');
        if ($template->retrieve($id) && empty($template->deleted)
            && $template->type === TaxReceiptService::TEMPLATE_TYPE && !empty($template->active)) {
            return $template;
        }
    }
    return null;
}

$task = isset($_REQUEST['task']) ? (string) $_REQUEST['task'] : '';

if ($task !== 'receipt') {
    frDonorPortalFail('Unknown task.');
}

$contactId = isset($_REQUEST['cid']) ? (string) $_REQUEST['cid'] : '';
$year = isset($_REQUEST['year']) ? (int) $_REQUEST['year'] : 0;
$expires = isset($_REQUEST['exp']) ? (int) $_REQUEST['exp'] : 0;
$token = isset($_REQUEST['token']) ? (string) $_REQUEST['token'] : '';

$key = frDonorPortalKey();
if ($key === '' || $contactId === '' || $year < 1990 || $expires <= 0 || $token === '') {
    frDonorPortalFail('Invalid request.');
}

if ($expires < time()) {
    frDonorPortalFail('This download link has expired. Please reload the page and try again.');
}

$expected = hash_hmac('sha256', $contactId . '|' . $year . '|' . $expires, $key);
if (!hash_equals($expected, $token)) {
    frDonorPortalFail('Invalid download link.');
}

$service = new TaxReceiptService();

// The HMAC token is the authorization; the donor has no SuiteCRM session,
// so load the contact without an ACL check.
$contact = BeanFactory::newBean('Contacts');
if (!$contact->retrieve($contactId) || !empty($contact->deleted)) {
    frDonorPortalFail('Contact not found.');
}

$rows = $service->getDonations($contact->id, $year);
if (!$rows) {
    frDonorPortalFail('No completed donations were found for ' . $year . '.');
}

$template = frDonorPortalFirstTemplate();
if (!$template) {
    frDonorPortalFail('No active tax receipt template is configured.');
}

$fileName = $service->receiptFileName($contact, $year);

$tmpName = 'fr_donor_receipt_' . create_guid() . '.pdf';
$tmpPath = rtrim(str_replace('\\', '/', $sugar_config['upload_dir']), '/') . '/' . $tmpName;
$service->generatePdf($template, $contact, $year, $rows, $tmpPath, 'F');
if (!is_file($tmpPath)) {
    frDonorPortalFail('Could not generate the receipt PDF.');
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $fileName) . '"');
header('Content-Length: ' . filesize($tmpPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
readfile($tmpPath);
@unlink($tmpPath);
exit;
