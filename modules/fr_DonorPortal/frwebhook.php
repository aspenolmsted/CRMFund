<?php
/**
 * CRMFund donor webhook endpoint.
 *
 * Receives Stripe webhook events for recurring (subscription) gifts and keeps
 * SuiteCRM in sync:
 *   invoice.paid / invoice.payment_failed -> create the fr_Donations record
 *   customer.subscription.updated/deleted -> sync the contact's recurring status
 *
 * Configure in Stripe: endpoint = <site_url>/index.php?entryPoint=frDonorWebhook
 * Events: invoice.paid, invoice.payment_failed, customer.subscription.updated,
 *         customer.subscription.deleted
 *
 * Signature secret: $sugar_config['crmfund_stripe_webhook_secret'].
 */

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

function frWebhookRespond($code, array $payload)
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

function frWebhookSecret()
{
    global $sugar_config;

    return (string) ($sugar_config['crmfund_stripe_webhook_secret'] ?? '');
}

function frWebhookVerify($payload, $sigHeader)
{
    $secret = frWebhookSecret();
    if ($secret === '' || $sigHeader === '') {
        return false;
    }

    $timestamp = null;
    $signatures = [];
    foreach (explode(',', $sigHeader) as $part) {
        [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
        if ($k === 't') {
            $timestamp = $v;
        } elseif ($k === 'v1') {
            $signatures[] = $v;
        }
    }

    if ($timestamp === null || abs(time() - (int) $timestamp) > 300) {
        return false;
    }

    $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    foreach ($signatures as $sig) {
        if (hash_equals($expected, $sig)) {
            return true;
        }
    }

    return false;
}

function frWebhookFindContactBySubscription($subscriptionId)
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

function frWebhookCurrencyId($code)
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

function frWebhookDonationExists($transactionId)
{
    global $db;

    $tx = $db->quote($transactionId);

    return (bool) $db->getOne(
        "SELECT id FROM fr_donations WHERE transaction_id = '$tx' AND deleted = 0 LIMIT 1"
    );
}

function frWebhookRecordDonation($contact, array $invoice, $status)
{
    global $log;

    // Newer Stripe API nests the subscription under parent.subscription_details.
    $subscriptionId = (string) ($invoice['subscription']
        ?? $invoice['parent']['subscription_details']['subscription']
        ?? '');
    $invoiceId = (string) ($invoice['id'] ?? '');
    if ($subscriptionId === '' || $invoiceId === '') {
        return;
    }

    if (frWebhookDonationExists($invoiceId)) {
        return; // Stripe retry or duplicate delivery
    }

    $amountCents = (int) ($invoice['amount_paid'] ?? $invoice['amount_due'] ?? 0);
    if ($status === 'Failed') {
        $amountCents = (int) ($invoice['amount_due'] ?? $invoice['amount_paid'] ?? 0);
    }
    if ($amountCents <= 0) {
        return;
    }

    $frequency = (string) ($contact->recurring_frequency ?? '') !== ''
        ? (string) $contact->recurring_frequency
        : 'Monthly';
    $amount = round($amountCents / 100, 2);
    $currency = (string) ($invoice['currency'] ?? '');
    $billingReason = (string) ($invoice['billing_reason'] ?? '');

    $donation = BeanFactory::newBean('fr_Donations');
    $donation->name = 'Recurring gift - ' . (string) $contact->name
        . ' (' . strtoupper($currency) . ' ' . number_format($amount, 2) . ')';
    $donation->amount = $amount;
    $donation->currency_id = frWebhookCurrencyId($currency);
    $donation->date_received = date('Y-m-d');
    $donation->contact_id = (string) $contact->id;
    if (!empty($contact->recurring_fund_id)) {
        $donation->fund_id = (string) $contact->recurring_fund_id;
    }
    $donation->status = $status;
    $donation->is_recurring = 1;
    $donation->recurring_frequency = $frequency;
    $donation->subscription_id = $subscriptionId;
    $donation->transaction_id = $invoiceId;
    $donation->payment_method = 'Credit Card';
    $donation->payment_gateway = 'stripe';
    $donation->gift_type = 'Recurring Installment';
    $donation->description = 'Recurring donation via Stripe | Subscription: ' . $subscriptionId
        . ' | Invoice: ' . $invoiceId
        . ' | Billing reason: ' . $billingReason
        . ($status === 'Failed' ? ' | Payment failed' : '');

    if (!$donation->save()) {
        $log->fatal('frDonorWebhook: failed to save donation for invoice ' . $invoiceId);
    }
}

function frWebhookSyncContact($contact, array $sub)
{
    $changed = false;

    if (!empty($sub['cancel_at_period_end'])) {
        $status = 'Canceling';
        $end = !empty($sub['cancel_at']) ? date('Y-m-d', (int) $sub['cancel_at']) : date('Y-m-d', (int) ($sub['current_period_end'] ?? time()));
    } elseif (!empty($sub['pause_collection'])) {
        $status = 'Paused';
        $end = '';
    } else {
        $status = 'Active';
        $end = '';
    }

    if ((string) ($contact->recurring_status ?? '') !== $status) {
        $contact->recurring_status = $status;
        $changed = true;
    }
    if ((string) ($contact->recurring_end_date ?? '') !== $end) {
        $contact->recurring_end_date = $end;
        $changed = true;
    }

    if ($changed) {
        $contact->save();
    }
}

$payload = file_get_contents('php://input');
$sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

if (!frWebhookVerify($payload, $sigHeader)) {
    frWebhookRespond(400, ['error' => 'Invalid signature']);
}

$event = json_decode($payload, true);
if (!is_array($event) || empty($event['type'])) {
    frWebhookRespond(400, ['error' => 'Invalid payload']);
}

$type = (string) $event['type'];
$obj  = $event['data']['object'] ?? [];
if (!is_array($obj)) {
    frWebhookRespond(200, ['received' => true]);
}

switch ($type) {
    case 'invoice.paid':
        $billingReason = (string) ($obj['billing_reason'] ?? '');
        if (in_array($billingReason, ['subscription_create', 'subscription_cycle'], true)) {
            $subId = (string) ($obj['subscription']
                ?? $obj['parent']['subscription_details']['subscription']
                ?? '');
            $contact = $subId !== '' ? frWebhookFindContactBySubscription($subId) : null;
            if ($contact) {
                frWebhookRecordDonation($contact, $obj, 'Completed');
            }
        }
        break;

    case 'invoice.payment_failed':
        $subId = (string) ($obj['subscription']
            ?? $obj['parent']['subscription_details']['subscription']
            ?? '');
        $contact = $subId !== '' ? frWebhookFindContactBySubscription($subId) : null;
        if ($contact) {
            frWebhookRecordDonation($contact, $obj, 'Failed');
        }
        break;

    case 'customer.subscription.updated':
        $subId = (string) ($obj['id'] ?? '');
        $contact = $subId !== '' ? frWebhookFindContactBySubscription($subId) : null;
        if ($contact) {
            frWebhookSyncContact($contact, $obj);
        }
        break;

    case 'customer.subscription.deleted':
        $subId = (string) ($obj['id'] ?? '');
        $contact = $subId !== '' ? frWebhookFindContactBySubscription($subId) : null;
        if ($contact) {
            $contact->recurring_status = 'Canceled';
            $contact->recurring_end_date = date('Y-m-d');
            $contact->save();
        }
        break;
}

frWebhookRespond(200, ['received' => true]);
