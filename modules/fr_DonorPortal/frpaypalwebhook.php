<?php
/**
 * CRMFund PayPal webhook endpoint.
 *
 * Receives PayPal webhook events for recurring (subscription) gifts and keeps
 * SuiteCRM in sync:
 *   PAYMENT.SALE.COMPLETED / PAYMENT.SALE.DENIED -> create the fr_Donations record
 *   BILLING.SUBSCRIPTION.ACTIVATED/CANCELLED/SUSPENDED/EXPIRED -> sync the
 *       contact's recurring status
 *
 * Configure in the PayPal Developer dashboard: webhook URL =
 *   <site_url>/index.php?entryPoint=frPayPalWebhook
 * Events: BILLING.SUBSCRIPTION.ACTIVATED, BILLING.SUBSCRIPTION.CANCELLED,
 *         BILLING.SUBSCRIPTION.SUSPENDED, BILLING.SUBSCRIPTION.EXPIRED,
 *         PAYMENT.SALE.COMPLETED, PAYMENT.SALE.DENIED
 *
 * Config ($sugar_config in config.php):
 *   crmfund_paypal_client_id  - REST app client id
 *   crmfund_paypal_secret     - REST app secret
 *   crmfund_paypal_webhook_id - webhook id shown in the developer dashboard
 *   crmfund_paypal_sandbox    - true for sandbox credentials
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

function frppRespond($code, array $payload)
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

function frppConfig($key)
{
    global $sugar_config;

    return $sugar_config[$key] ?? '';
}

function frppApiBase()
{
    return !empty(frppConfig('crmfund_paypal_sandbox'))
        ? 'https://api-m.sandbox.paypal.com'
        : 'https://api-m.paypal.com';
}

function frppHttp($method, $url, $headers = [], $body = null)
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
    $hdrs = ['Accept: application/json'];
    foreach ($headers as $k => $v) {
        $hdrs[] = $k . ': ' . $v;
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $hdrs);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body));
        if (!is_string($body)) {
            $hasJsonType = false;
            foreach ($hdrs as $h) {
                if (stripos($h, 'Content-Type:') === 0) {
                    $hasJsonType = true;
                    break;
                }
            }
            if (!$hasJsonType) {
                $hdrs[] = 'Content-Type: application/json';
            }
            curl_setopt($ch, CURLOPT_HTTPHEADER, $hdrs);
        }
    }
    $raw  = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [$code, json_decode((string) $raw, true)];
}

function frppAccessToken()
{
    static $token = null;
    if ($token !== null) {
        return $token;
    }

    [$code, $data] = frppHttp('POST', frppApiBase() . '/v1/oauth2/token', [
        'Authorization' => 'Basic ' . base64_encode(
            trim((string) frppConfig('crmfund_paypal_client_id')) . ':' . trim((string) frppConfig('crmfund_paypal_secret'))
        ),
        'Content-Type'  => 'application/x-www-form-urlencoded',
    ], 'grant_type=client_credentials');

    $token = (string) ($data['access_token'] ?? '');

    return $token;
}

/** Verifies the webhook transmission via PayPal's verify-webhook-signature API. */
function frppVerify(array $event)
{
    global $log;

    $webhookId = trim((string) frppConfig('crmfund_paypal_webhook_id'));
    if ($webhookId === '') {
        if (isset($log)) {
            $log->fatal('frPayPalWebhook: crmfund_paypal_webhook_id is not configured.');
        }
        return false;
    }
    if ($event === []) {
        return false;
    }

    $token = frppAccessToken();
    if ($token === '') {
        if (isset($log)) {
            $log->fatal('frPayPalWebhook: could not obtain a PayPal access token for signature verification.');
        }
        return false;
    }

    [$code, $data] = frppHttp('POST', frppApiBase() . '/v1/notifications/verify-webhook-signature', [
        'Authorization' => 'Bearer ' . $token,
        'Content-Type'  => 'application/json',
    ], [
        'auth_algo'         => $_SERVER['HTTP_PAYPAL_AUTH_ALGO'] ?? '',
        'cert_url'          => $_SERVER['HTTP_PAYPAL_CERT_URL'] ?? '',
        'transmission_id'   => $_SERVER['HTTP_PAYPAL_TRANSMISSION_ID'] ?? '',
        'transmission_time' => $_SERVER['HTTP_PAYPAL_TRANSMISSION_TIME'] ?? '',
        'transmission_sig'  => $_SERVER['HTTP_PAYPAL_TRANSMISSION_SIG'] ?? '',
        'webhook_id'        => $webhookId,
        'webhook_event'     => $event,
    ]);

    $status = (string) ($data['verification_status'] ?? '');
    if ($status !== 'SUCCESS' && isset($log)) {
        $detail = isset($data['name'], $data['message'])
            ? ' ' . $data['name'] . ': ' . $data['message']
            : ' ' . substr((string) json_encode($data), 0, 300);
        $headersOk = !empty($_SERVER['HTTP_PAYPAL_TRANSMISSION_SIG'])
            && !empty($_SERVER['HTTP_PAYPAL_TRANSMISSION_ID'])
            && !empty($_SERVER['HTTP_PAYPAL_CERT_URL'])
            && !empty($_SERVER['HTTP_PAYPAL_TRANSMISSION_TIME'])
            && !empty($_SERVER['HTTP_PAYPAL_AUTH_ALGO']);
        $received = array();
        foreach ($_SERVER as $k => $v) {
            if (stripos($k, 'PAYPAL') !== false || stripos($k, 'HTTP_') === 0) {
                $received[] = $k;
            }
        }
        sort($received);
        $log->fatal('frPayPalWebhook: signature verification returned '
            . ($status !== '' ? $status : 'no status')
            . ' (HTTP ' . $code . ')' . $detail
            . ' for ' . (string) ($event['event_type'] ?? 'unknown')
            . '; transmission headers ' . ($headersOk ? 'present' : 'MISSING')
            . '; server vars: ' . implode(',', $received)
            . '; check crmfund_paypal_client_id/secret/webhook_id and the sandbox flag.');
    }

    return $status === 'SUCCESS';
}

function frppFindContactBySubscription($subscriptionId)
{
    global $db;

    $sub = $db->quote($subscriptionId);
    $id = $db->getOne(
        "SELECT id FROM contacts WHERE gateway_subscription_id = '$sub' AND deleted = 0 LIMIT 1"
    );
    if (!$id) {
        return null;
    }

    $contact = BeanFactory::getBean('Contacts', $id);
    return ($contact && empty($contact->deleted)) ? $contact : null;
}

function frppCurrencyId($code)
{
    global $db;

    $code = strtoupper(trim((string) $code));
    if ($code === '') {
        return '';
    }
    $quoted = $db->quote($code);
    $id = $db->getOne("SELECT id FROM currencies WHERE UPPER(iso4217) = '$quoted' AND deleted = 0 LIMIT 1");
    if (!$id) {
        global $sugar_config;
        $default = strtoupper(trim((string) ($sugar_config['default_currency_iso4217'] ?? '')));
        if ($default !== '') {
            $id = $db->getOne("SELECT id FROM currencies WHERE UPPER(iso4217) = '" . $db->quote($default) . "' AND deleted = 0 LIMIT 1");
        }
    }

    return (string) $id;
}

function frppDonationExists($transactionId)
{
    global $db;

    $tx = $db->quote($transactionId);

    return (bool) $db->getOne(
        "SELECT id FROM fr_donations WHERE transaction_id = '$tx' AND deleted = 0 LIMIT 1"
    );
}

function frppRecordDonation($contact, array $resource, $status)
{
    global $log;

    $saleId = (string) ($resource['id'] ?? '');
    $agreementId = (string) ($resource['billing_agreement_id'] ?? '');
    if ($saleId === '' || $agreementId === '') {
        return;
    }

    if (frppDonationExists($saleId)) {
        return; // PayPal retry or duplicate delivery
    }

    $amount = round((float) ($resource['amount']['total'] ?? 0), 2);
    if ($amount <= 0) {
        return;
    }
    $currency = (string) ($resource['amount']['currency'] ?? '');

    $frequency = (string) ($contact->recurring_frequency ?? '') !== ''
        ? (string) $contact->recurring_frequency
        : 'Monthly';

    $donation = BeanFactory::newBean('fr_Donations');
    $donation->name = 'Recurring gift - ' . (string) $contact->name
        . ' (' . strtoupper($currency) . ' ' . number_format($amount, 2) . ')';
    $donation->amount = $amount;
    $donation->currency_id = frppCurrencyId($currency);
    $donation->date_received = date('Y-m-d');
    $donation->contact_id = (string) $contact->id;
    if (!empty($contact->recurring_fund_id)) {
        $donation->fund_id = (string) $contact->recurring_fund_id;
    }
    $donation->status = $status;
    $donation->is_recurring = 1;
    $donation->recurring_frequency = $frequency;
    $donation->subscription_id = $agreementId;
    $donation->transaction_id = $saleId;
    $donation->payment_method = 'PayPal';
    $donation->payment_gateway = 'paypal';
    $donation->gift_type = 'Recurring Installment';
    $donation->description = 'Recurring donation via PayPal | Subscription: ' . $agreementId
        . ' | Sale: ' . $saleId
        . ($status === 'Failed' ? ' | Payment failed' : '');

    if (!$donation->save()) {
        $log->fatal('frPayPalWebhook: failed to save donation for sale ' . $saleId);
    }
}

function frppSyncStatus($contact, $status, $endDate = null)
{
    if ((string) ($contact->recurring_status ?? '') === $status
        && ($endDate === null || (string) ($contact->recurring_end_date ?? '') === $endDate)) {
        return;
    }

    $contact->recurring_status = $status;
    if ($endDate !== null) {
        $contact->recurring_end_date = $endDate;
    }
    $contact->save();
}

$payload = file_get_contents('php://input');
$event = json_decode((string) $payload, true);

if (!is_array($event) || empty($event['event_type'])) {
    frppRespond(400, ['error' => 'Invalid payload']);
}

if (!frppVerify($event)) {
    frppRespond(400, ['error' => 'Invalid signature']);
}

$type     = (string) $event['event_type'];
$resource = $event['resource'] ?? [];
if (!is_array($resource)) {
    frppRespond(200, ['received' => true]);
}

if (isset($log)) {
    $log->info('frPayPalWebhook: verified ' . $type);
}

switch ($type) {
    case 'BILLING.SUBSCRIPTION.ACTIVATED':
        $subId   = (string) ($resource['id'] ?? '');
        $contact = $subId !== '' ? frppFindContactBySubscription($subId) : null;
        if ($contact) {
            frppSyncStatus($contact, 'Active', '');
            if (empty($contact->recurring_started)) {
                $contact->recurring_started = date('Y-m-d');
                $contact->save();
            }
        }
        break;

    case 'BILLING.SUBSCRIPTION.CANCELLED':
    case 'BILLING.SUBSCRIPTION.EXPIRED':
        $subId   = (string) ($resource['id'] ?? '');
        $contact = $subId !== '' ? frppFindContactBySubscription($subId) : null;
        if ($contact) {
            frppSyncStatus($contact, 'Canceled', date('Y-m-d'));
        }
        break;

    case 'BILLING.SUBSCRIPTION.SUSPENDED':
        $subId   = (string) ($resource['id'] ?? '');
        $contact = $subId !== '' ? frppFindContactBySubscription($subId) : null;
        if ($contact) {
            frppSyncStatus($contact, 'Paused');
        }
        break;

    case 'PAYMENT.SALE.COMPLETED':
    case 'PAYMENT.SALE.DENIED':
        $agreementId = (string) ($resource['billing_agreement_id'] ?? '');
        $contact = $agreementId !== '' ? frppFindContactBySubscription($agreementId) : null;
        if ($contact) {
            frppRecordDonation($contact, $resource, $type === 'PAYMENT.SALE.COMPLETED' ? 'Completed' : 'Failed');
        }
        break;
}

frppRespond(200, ['received' => true]);
