<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Module\CrmfundDonate\Site\Helper;

defined('_JEXEC') or die;

use Alliance\Library\CrmPayments\PaymentGatewayService;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;

class CrmFundHelper
{
    private const DONATION_MODULE = 'fr_Donations';
    private const FUND_ID_FIELD   = 'fund_id';
    private const PAYMENT_METHOD  = 'Credit Card';
    private const SESSION_CACHE_TTL = 3600;
    private const PUBLIC_CACHE_TTL = 120;
    private const READ_METHODS = array('get_entry_list', 'get_entry', 'get_entries', 'search_by_module');

    private ?string $sessionId = null;
    private bool $sessionFromCache = false;

    private function getBaseUrl(Registry $params): string
    {
        $rawUrl = trim((string) $params->get('suitecrm_url', ''));
        $baseUrl = preg_replace('#/(index\.php|service/v4_1/rest\.php)$#i', '', rtrim($rawUrl, '/'));
        if ($baseUrl === '') {
            throw new \RuntimeException('SuiteCRM URL is not configured in the CRMFund module.');
        }

        return $baseUrl;
    }

    private function call(Registry $params, string $method, array $restData): array
    {
        try {
            return $this->callOnce($params, $method, $restData);
        } catch (\RuntimeException $e) {
            if (!$this->retryWithFreshSession($params, $method, $restData)) {
                throw $e;
            }
            $restData['session'] = $this->login($params);
            return $this->callOnce($params, $method, $restData);
        }
    }

    private function callOnce(Registry $params, string $method, array $restData): array
    {
        $endpoint = $this->getBaseUrl($params) . '/service/v4_1/rest.php';
        $http = (new HttpFactory())->getHttp();
        $response = $http->post($endpoint, array(
            'method'        => $method,
            'input_type'    => 'JSON',
            'response_type' => 'JSON',
            'rest_data'     => json_encode($restData),
        ));

        if ($response->code !== 200) {
            $snippet = trim((string) preg_replace('/\s+/', ' ', (string) $response->body));
            if (strlen($snippet) > 300) {
                $snippet = substr($snippet, 0, 300) . '…';
            }
            throw new \RuntimeException('SuiteCRM API HTTP error ' . $response->code . ' at ' . $endpoint . ($snippet !== '' ? ' — ' . $snippet : ''));
        }

        $decoded = json_decode((string) $response->body, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Invalid JSON response from SuiteCRM.');
        }

        if (isset($decoded['name'], $decoded['number']) && !isset($decoded['id']) && !isset($decoded['entry_list'])) {
            $mod = isset($restData['module_name']) ? ' [' . $restData['module_name'] . ']' : '';
            throw new \RuntimeException('SuiteCRM API error' . $mod . ': ' . ($decoded['description'] ?? $decoded['name']));
        }

        return $decoded;
    }

    /** Drops a possibly stale cached session and allows one retry for read-only calls. */
    private function retryWithFreshSession(Registry $params, string $method, array $restData): bool
    {
        if ($method === 'login' || !$this->sessionFromCache || empty($restData['session'])
            || !in_array($method, self::READ_METHODS, true)) {
            return false;
        }

        $this->sessionFromCache = false;
        $this->sessionId = null;
        $this->forgetCachedSession($params);

        return true;
    }

    private function login(Registry $params): string
    {
        if ($this->sessionId !== null) {
            return $this->sessionId;
        }

        $cached = $this->getCachedSession($params);
        if ($cached !== null) {
            $this->sessionId = $cached;
            $this->sessionFromCache = true;
            return $cached;
        }

        $res = $this->call($params, 'login', array(
            'user_auth' => array(
                'user_name' => (string) $params->get('suitecrm_user', ''),
                'password'  => md5((string) $params->get('suitecrm_password', '')),
            ),
            'application_name' => 'Joomla_CRMFund_Donate',
        ));

        if (empty($res['id'])) {
            throw new \RuntimeException('Failed to authenticate with SuiteCRM.');
        }

        $this->sessionId = (string) $res['id'];
        $this->storeCachedSession($params, $this->sessionId);
        return $this->sessionId;
    }

    private function sessionCacheKey(Registry $params): string
    {
        return 'crm_fund.session.' . md5(
            $this->getBaseUrl($params) . '|'
            . (string) $params->get('suitecrm_user', '') . '|'
            . md5((string) $params->get('suitecrm_password', ''))
        );
    }

    private function cache()
    {
        try {
            return Factory::getContainer()->get(CacheControllerFactoryInterface::class)->create();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function getCachedSession(Registry $params): ?string
    {
        try {
            $cache = $this->cache();
            if ($cache === null) {
                return null;
            }
            $data = $cache->get($this->sessionCacheKey($params));
            return is_string($data) && $data !== '' ? $data : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function storeCachedSession(Registry $params, string $sessionId): void
    {
        try {
            $cache = $this->cache();
            if ($cache === null) {
                return;
            }
            $cache->setLifeTime(self::SESSION_CACHE_TTL);
            $cache->store($sessionId, $this->sessionCacheKey($params));
        } catch (\Throwable $e) {
        }
    }

    private function forgetCachedSession(Registry $params): void
    {
        try {
            $cache = $this->cache();
            if ($cache !== null) {
                $cache->remove($this->sessionCacheKey($params));
            }
        } catch (\Throwable $e) {
        }
    }

    /** Serves public read-only data from the Joomla cache for a short TTL. */
    private function cachedPublic(Registry $params, string $what, array $args, callable $callback): array
    {
        $scope = md5($this->getBaseUrl($params) . '|' . (string) $params->get('suitecrm_user', ''));
        $key = 'crm_fund.public.' . $what . '.' . $scope . '.' . md5((string) json_encode($args));
        $cache = $this->cache();
        if ($cache !== null) {
            try {
                $hit = $cache->get($key);
                if (is_array($hit)) {
                    return $hit;
                }
            } catch (\Throwable $e) {
            }
        }

        $result = $callback();

        if ($cache !== null && is_array($result)) {
            try {
                $cache->setLifeTime(self::PUBLIC_CACHE_TTL);
                $cache->store($result, $key);
            } catch (\Throwable $e) {
            }
        }

        return $result;
    }

    public function getFundDisplayInfo(Registry $params): array
    {
        $fundId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $params->get('fund_id', ''));
        $fundName = trim((string) $params->get('fund_display_name', ''));
        $fundDesc = trim((string) $params->get('fund_description', ''));

        return array(
            'id'           => $fundId,
            'name'         => $fundName !== '' ? $fundName : Text::_('MOD_CRMFUND_DESIGNATED_FUND'),
            'description'  => $fundDesc,
            'goal_amount'  => 0,
            'total_raised' => 0,
        );
    }

    public function findOrCreateDonor(Registry $params, string $firstName, string $lastName, string $email, string $phone = ''): string
    {
        $session = $this->login($params);
        $cleanEmail = trim($email);

        $searchRes = $this->call($params, 'search_by_module', array(
            'session'             => $session,
            'search_string'       => $cleanEmail,
            'modules'             => array('Contacts'),
            'offset'              => 0,
            'max_results'         => 5,
            'assigned_user_id'    => '',
            'select_fields'       => array('id', 'first_name', 'last_name', 'email1'),
            'unified_search_only' => false,
            'favorites'           => false,
        ));

        $entryList = isset($searchRes['entry_list']) ? $searchRes['entry_list'] : array();
        foreach ($entryList as $modBlock) {
            $records = isset($modBlock['records']) ? $modBlock['records'] : array();
            foreach ($records as $rec) {
                $id = isset($rec['id']['value']) ? $rec['id']['value'] : '';
                $recEmail = isset($rec['email1']['value']) ? $rec['email1']['value'] : '';
                if ($id !== '' && strcasecmp($recEmail, $cleanEmail) === 0) {
                    return (string) $id;
                }
            }
        }

        $createRes = $this->call($params, 'set_entry', array(
            'session'         => $session,
            'module_name'     => 'Contacts',
            'name_value_list' => array(
                array('name' => 'first_name', 'value' => trim($firstName)),
                array('name' => 'last_name', 'value' => trim($lastName)),
                array('name' => 'email1', 'value' => $cleanEmail),
                array('name' => 'phone_work', 'value' => trim($phone)),
            ),
        ));

        if (empty($createRes['id'])) {
            throw new \RuntimeException('Unable to create Donor Contact in SuiteCRM.');
        }

        return (string) $createRes['id'];
    }

    public function updateDonationStatus(Registry $params, string $donationId, string $status, string $transactionRef = '', string $note = ''): void
    {
        $session = $this->login($params);
        $fields = array(
            array('name' => 'id', 'value' => $donationId),
            array('name' => 'status', 'value' => $status),
        );

        if ($transactionRef !== '') {
            $fields[] = array('name' => 'transaction_id', 'value' => $transactionRef);
        }

        if ($note !== '') {
            $fields[] = array('name' => 'description', 'value' => $note);
        }

        $this->call($params, 'set_entry', array(
            'session'         => $session,
            'module_name'     => self::DONATION_MODULE,
            'name_value_list' => $fields,
        ));
    }

    public function submitDonation(Registry $params, array $payload, int $moduleId): array
    {
        $amount = round((float) ($payload['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_AMOUNT'));
        }

        $firstName = trim((string) ($payload['first_name'] ?? ''));
        $lastName  = trim((string) ($payload['last_name'] ?? ''));
        $email     = trim((string) ($payload['email'] ?? ''));

        if ($firstName === '' || $lastName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_DONOR'));
        }

        $gatewayDriver = (string) $params->get('payment_gateway', 'none');
        $paymentToken  = trim((string) ($payload['payment_method_token'] ?? ''));
        if ($gatewayDriver === 'stripe' && $paymentToken === '') {
            throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_CARD'));
        }

        $fund = $this->getFundDisplayInfo($params);
        $fundId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $params->get('fund_id', ''));

        $contactId = $this->findOrCreateDonor($params, $firstName, $lastName, $email, (string) ($payload['phone'] ?? ''));
        $session = $this->login($params);

        $giftTitle = $fund['name'] . ' - ' . $firstName . ' ' . $lastName . ' ($' . number_format($amount, 2) . ')';
        $tributeNote = trim((string) ($payload['tribute'] ?? ''));
        $isRecurring = !empty($payload['is_recurring']);
        $freqKey = strtolower(trim((string) ($payload['recurring_frequency'] ?? 'monthly')));
        if (!in_array($freqKey, array('monthly', 'quarterly', 'yearly'), true)) {
            $freqKey = 'monthly';
        }
        $recurringLabel = $isRecurring ? ucfirst($freqKey) . ' Recurring' : 'One-Time';
        $baseDesc = 'Frequency: ' . $recurringLabel . ($tributeNote !== '' ? "\nTribute/Note: " . $tributeNote : '');

        // Gateway-managed recurring gift: Stripe creates a Subscription the
        // donor confirms inline; PayPal redirects to its hosted approval page.
        // The webhook records each billed cycle as a gift.
        if ($isRecurring && in_array($gatewayDriver, array('stripe', 'paypal_express'), true)) {
            return $this->submitSubscription($params, $payload, $contactId, $amount, $giftTitle, $fundId, $freqKey, $recurringLabel, $email, $gatewayDriver, $moduleId);
        }

        $initialStatus = ($gatewayDriver === 'none') ? 'Completed' : 'Pending';

        $fields = array(
            array('name' => 'name', 'value' => $giftTitle),
            array('name' => 'amount', 'value' => $amount),
            array('name' => 'date_received', 'value' => date('Y-m-d')),
            array('name' => 'contact_id', 'value' => $contactId),
            array('name' => 'status', 'value' => $initialStatus),
            array('name' => 'payment_method', 'value' => self::PAYMENT_METHOD),
            array('name' => 'is_recurring', 'value' => $isRecurring ? 1 : 0),
            array('name' => 'tribute', 'value' => $tributeNote),
            array('name' => 'description', 'value' => $baseDesc),
        );

        if ($isRecurring) {
            $fields[] = array('name' => 'recurring_frequency', 'value' => ucfirst($freqKey));
        }

        if ($fundId !== '') {
            $fields[] = array('name' => self::FUND_ID_FIELD, 'value' => $fundId);
        }

        // 1. Create Pending record in fr_Donations first
        $res = $this->call($params, 'set_entry', array(
            'session'         => $session,
            'module_name'     => self::DONATION_MODULE,
            'name_value_list' => $fields,
        ));

        if (empty($res['id'])) {
            throw new \RuntimeException('SuiteCRM failed to record the donation in ' . self::DONATION_MODULE . '.');
        }

        $donationId = (string) $res['id'];

        if ($gatewayDriver === 'none') {
            return array(
                'id'           => $donationId,
                'fund_name'    => $fund['name'],
                'amount'       => $amount,
                'donor'        => $firstName . ' ' . $lastName,
                'frequency'    => $recurringLabel,
                'redirect_url' => '',
            );
        }

        // 2. Process payment via shared Omnipay service
        $currentUri = Uri::getInstance();
        $returnUrl = $currentUri->toString(array('scheme', 'host', 'port', 'path'))
            . '?crmfund_cb=return&crmfund_mod=' . $moduleId
            . '&donation_id=' . urlencode($donationId)
            . '&amount=' . urlencode(number_format($amount, 2, '.', ''))
            . '&donor=' . urlencode($firstName . ' ' . $lastName)
            . '&freq=' . urlencode($recurringLabel);

        $cancelUrl = $currentUri->toString(array('scheme', 'host', 'port', 'path'))
            . '?crmfund_cb=cancel&crmfund_mod=' . $moduleId
            . '&donation_id=' . urlencode($donationId);

        $paymentService = new PaymentGatewayService();
        $payResult = $paymentService->purchase($params, array(
            'amount'               => $amount,
            'currency'             => (string) $params->get('currency', 'USD'),
            'description'          => $giftTitle,
            'reference_id'         => $donationId,
            'payment_method_token' => $paymentToken,
            'return_url'           => $returnUrl,
            'cancel_url'           => $cancelUrl,
        ));

        // 3. Handle gateway response
        if ($payResult->isSuccessful) {
            $this->updateDonationStatus(
                $params,
                $donationId,
                'Completed',
                $payResult->transactionReference,
                $baseDesc . "\nGateway: " . $gatewayDriver . ' | Ref: ' . $payResult->transactionReference
            );

            return array(
                'id'           => $donationId,
                'fund_name'    => $fund['name'],
                'amount'       => $amount,
                'donor'        => $firstName . ' ' . $lastName,
                'frequency'    => $recurringLabel,
                'tx_ref'       => $payResult->transactionReference,
                'redirect_url' => '',
            );
        }

        if ($payResult->isRedirect && $payResult->redirectUrl !== '') {
            return array(
                'id'           => $donationId,
                'fund_name'    => $fund['name'],
                'amount'       => $amount,
                'donor'        => $firstName . ' ' . $lastName,
                'frequency'    => $recurringLabel,
                'redirect_url' => $payResult->redirectUrl,
            );
        }

        $this->updateDonationStatus(
            $params,
            $donationId,
            'Failed',
            $payResult->transactionReference,
            $baseDesc . "\nPayment Failed: " . $payResult->message
        );

        throw new \RuntimeException(Text::sprintf('MOD_CRMFUND_ERR_PAYMENT_FAILED', $payResult->message));
    }

    /**
     * Creates a Stripe subscription for a recurring gift and records the
     * subscription state on the donor's Contacts record.
     */
    private function submitSubscription(Registry $params, array $payload, string $contactId, float $amount, string $title, string $fundId, string $freqKey, string $freq, string $email, string $driver = 'stripe', int $moduleId = 0): array
    {
        if ($driver === 'paypal_express') {
            return $this->submitPayPalSubscription($params, $payload, $contactId, $amount, $title, $fundId, $freqKey, $freq, $email, $moduleId);
        }

        $paymentToken = trim((string) ($payload['payment_method_token'] ?? ''));

        $pay = (new PaymentGatewayService())->createSubscription($params, array(
            'amount'               => $amount,
            'currency'             => (string) $params->get('currency', 'USD'),
            'description'          => $title,
            'reference_id'         => $contactId,
            'payment_method_token' => $paymentToken,
            'frequency'            => $freqKey,
            'customer_email'       => $email,
        ));

        if ($pay->subscriptionId === '' || (!$pay->isSuccessful && $pay->clientSecret === '')) {
            throw new \RuntimeException(Text::sprintf('MOD_CRMFUND_ERR_SUBSCRIPTION_START', $pay->message));
        }

        $this->updateRecurring($params, $contactId, array(
            'recurring_status'        => $pay->isSuccessful ? 'Active' : 'Pending',
            'recurring_frequency'     => ucfirst($freqKey),
            'recurring_amount'        => $amount,
            'recurring_fund_id'       => $fundId,
            'recurring_gateway'       => 'stripe',
            'gateway_subscription_id' => $pay->subscriptionId,
            'gateway_customer_id'     => $pay->customerId,
            'recurring_started'       => date('Y-m-d'),
            'recurring_end_date'      => '',
        ));

        $firstName = trim((string) ($payload['first_name'] ?? ''));
        $lastName  = trim((string) ($payload['last_name'] ?? ''));

        return array(
            'id'                         => $pay->subscriptionId,
            'contact_id'                 => $contactId,
            'fund_name'                  => $this->getFundDisplayInfo($params)['name'] ?? '',
            'amount'                     => $amount,
            'donor'                      => trim($firstName . ' ' . $lastName),
            'frequency'                  => $freq,
            'tx_ref'                     => $pay->subscriptionId,
            'subscription_id'            => $pay->subscriptionId,
            'subscription_client_secret' => $pay->clientSecret,
            'redirect_url'               => '',
        );
    }

    /**
     * Creates a PayPal Billing Subscription for a recurring gift, records the
     * pending state on the donor's Contacts record and in the session, and
     * returns the hosted approval URL for the donor to complete on paypal.com.
     */
    private function submitPayPalSubscription(Registry $params, array $payload, string $contactId, float $amount, string $title, string $fundId, string $freqKey, string $freq, string $email, int $moduleId): array
    {
        $base       = Uri::getInstance()->toString(array('scheme', 'host', 'port', 'path'));
        $returnUrl  = $base . '?crmfund_cb=sub_return&crmfund_mod=' . $moduleId;
        $cancelUrl  = $base . '?crmfund_cb=sub_cancel&crmfund_mod=' . $moduleId;
        $fundName   = $this->getFundDisplayInfo($params)['name'] ?? '';

        $pay = (new PaymentGatewayService())->createPayPalSubscription($params, array(
            'amount'         => $amount,
            'currency'       => (string) $params->get('currency', 'USD'),
            'description'    => $title,
            'reference_id'   => $contactId,
            'customer_email' => $email,
            'frequency'      => $freqKey,
            'brand_name'     => (string) $params->get('fund_display_name', 'Recurring Gift'),
            'return_url'     => $returnUrl,
            'cancel_url'     => $cancelUrl,
        ));

        if ($pay->subscriptionId === '' || $pay->redirectUrl === '') {
            throw new \RuntimeException(Text::sprintf('MOD_CRMFUND_ERR_SUBSCRIPTION_START', $pay->message));
        }

        $this->updateRecurring($params, $contactId, array(
            'recurring_status'        => 'Pending',
            'recurring_frequency'     => ucfirst($freqKey),
            'recurring_amount'        => $amount,
            'recurring_fund_id'       => $fundId,
            'recurring_gateway'       => 'paypal',
            'gateway_subscription_id' => $pay->subscriptionId,
            'gateway_customer_id'     => '',
            'recurring_started'       => date('Y-m-d'),
            'recurring_end_date'      => '',
        ));

        $firstName = trim((string) ($payload['first_name'] ?? ''));
        $lastName  = trim((string) ($payload['last_name'] ?? ''));

        // Stash the pending signup so the return handler can correlate it.
        Factory::getApplication()->getSession()->set('crmfund_sub_' . $moduleId, array(
            'contact_id'      => $contactId,
            'subscription_id' => $pay->subscriptionId,
            'amount'          => $amount,
            'donor'           => trim($firstName . ' ' . $lastName),
            'frequency'       => $freq,
            'fund_name'       => $fundName,
        ));

        return array(
            'id'               => $pay->subscriptionId,
            'contact_id'       => $contactId,
            'fund_name'        => $fundName,
            'amount'           => $amount,
            'donor'            => trim($firstName . ' ' . $lastName),
            'frequency'        => $freq,
            'tx_ref'           => $pay->subscriptionId,
            'subscription_id'  => $pay->subscriptionId,
            'redirect_url'     => $pay->redirectUrl,
        );
    }

    /**
     * Confirms a PayPal subscription after the donor returns from the hosted
     * approval page. Verifies the subscription id stored on the contact and
     * that PayPal reports it ACTIVE, then marks the recurring gift Active.
     */
    public function completePayPalSubscriptionReturn(Registry $params, array $pending, string $subscriptionId): array
    {
        $contactId = (string) ($pending['contact_id'] ?? '');
        if ($contactId === '') {
            throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_SUBSCRIPTION_EXPIRED'));
        }

        // The pending signup in the session holds the subscription id we
        // created; the returning subscription_id must match it. Older pending
        // payloads without it fall back to the id stored on the contact.
        $expected = (string) ($pending['subscription_id'] ?? '');
        if ($expected !== '') {
            if ($expected !== $subscriptionId) {
                throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_SUBSCRIPTION_MISMATCH'));
            }
        } else {
            $recurring = $this->getRecurring($params, $contactId);
            $stored    = (string) ($recurring['gateway_subscription_id'] ?? '');
            if ($stored === '' || $stored !== $subscriptionId) {
                throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_SUBSCRIPTION_MISMATCH'));
            }
        }

        $sub    = (new PaymentGatewayService())->getPayPalSubscription($params, $subscriptionId);
        $status = (string) ($sub['status'] ?? '');
        if ($status !== 'ACTIVE') {
            throw new \RuntimeException(Text::sprintf('MOD_CRMFUND_ERR_SUBSCRIPTION_PENDING', $status !== '' ? $status : 'unknown'));
        }

        $this->updateRecurring($params, $contactId, array(
            'recurring_status'        => 'Active',
            'recurring_gateway'       => 'paypal',
            'gateway_subscription_id' => $subscriptionId,
            'recurring_end_date'      => '',
        ));

        return array(
            'id'         => $subscriptionId,
            'fund_name'  => (string) ($pending['fund_name'] ?? ''),
            'amount'     => (float) ($pending['amount'] ?? 0),
            'donor'      => (string) ($pending['donor'] ?? ''),
            'frequency'  => (string) ($pending['frequency'] ?? 'Recurring'),
            'tx_ref'     => $subscriptionId,
            'recurring'  => true,
        );
    }

    /** Marks an unapproved PayPal subscription as canceled after the donor abandons approval. */
    public function cancelPayPalSubscriptionSignup(Registry $params, array $pending): void
    {
        $contactId = (string) ($pending['contact_id'] ?? '');
        $subId     = (string) ($pending['subscription_id'] ?? '');
        if ($contactId === '' || $subId === '') {
            return;
        }

        $recurring = $this->getRecurring($params, $contactId);
        if ((string) ($recurring['gateway_subscription_id'] ?? '') !== $subId) {
            return;
        }

        $this->updateRecurring($params, $contactId, array(
            'recurring_status'   => 'Canceled',
            'recurring_end_date' => date('Y-m-d'),
        ));
    }

    /** Recurring-gift fields stored on the donor's Contacts record. */
    public function getRecurring(Registry $params, string $contactId): array
    {
        return $this->getEntry($params, 'Contacts', $contactId, array(
            'id', 'recurring_status', 'recurring_frequency', 'recurring_amount',
            'recurring_fund_id', 'recurring_gateway', 'gateway_subscription_id',
            'gateway_customer_id', 'recurring_started', 'recurring_end_date',
        ));
    }

    /** Writes recurring-gift fields onto a Contacts record. */
    public function updateRecurring(Registry $params, string $contactId, array $fields): void
    {
        $nvl = array(array('name' => 'id', 'value' => self::cleanId($contactId)));
        foreach ($fields as $name => $value) {
            $nvl[] = array('name' => $name, 'value' => $value);
        }
        $this->call($params, 'set_entry', array(
            'session'         => $this->login($params),
            'module_name'     => 'Contacts',
            'name_value_list' => $nvl,
        ));
    }

    public function completeRedirectDonation(Registry $params, string $donationId, float $amount, string $donorName, string $frequency): array
    {
        $fund = $this->getFundDisplayInfo($params);
        $currentUri = Uri::getInstance();
        $returnUrl = $currentUri->toString();

        $paymentService = new PaymentGatewayService();
        $payResult = $paymentService->completePurchase($params, array(
            'amount'       => $amount,
            'currency'     => (string) $params->get('currency', 'USD'),
            'reference_id' => $donationId,
            'return_url'   => $returnUrl,
            'cancel_url'   => $returnUrl,
        ));

        if ($payResult->isSuccessful) {
            $this->updateDonationStatus(
                $params,
                $donationId,
                'Completed',
                $payResult->transactionReference,
                'Completed via redirect gateway | Ref: ' . $payResult->transactionReference
            );

            return array(
                'id'        => $donationId,
                'fund_name' => $fund['name'],
                'amount'    => $amount,
                'donor'     => $donorName,
                'frequency' => $frequency,
                'tx_ref'    => $payResult->transactionReference,
            );
        }

        $this->updateDonationStatus(
            $params,
            $donationId,
            'Failed',
            $payResult->transactionReference,
            'Redirect payment failed: ' . $payResult->message
        );

        throw new \RuntimeException(Text::sprintf('MOD_CRMFUND_ERR_PAYMENT_INCOMPLETE', $payResult->message));
    }

    // ---- Memberships -------------------------------------------------------

    private static function cleanId(string $id): string
    {
        return preg_replace('/[^a-zA-Z0-9\-]/', '', $id);
    }

    /** @return array<int,array> */
    private function parseEntryRows(array $res): array
    {
        $rows = array();
        foreach ($res['entry_list'] ?? array() as $entry) {
            $row = array('id' => (string) ($entry['id'] ?? ''));
            foreach ($entry['name_value_list'] ?? array() as $key => $nv) {
                $row[(string) ($nv['name'] ?? $key)] = $nv['value'] ?? '';
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Fetches records by id via get_entries. Uses no query WHERE clause, so it
     * works on SuiteCRM 8 where disable_v4_api_query_where blocks get_entry_list
     * queries.
     *
     * @return array<int,array>
     */
    private function getEntries(Registry $params, string $module, array $ids, array $fields): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn($id): string => self::cleanId((string) $id),
            $ids
        ))));
        if ($ids === array()) {
            return array();
        }

        $res = $this->call($params, 'get_entries', array(
            'session'                   => $this->login($params),
            'module_name'               => $module,
            'ids'                       => $ids,
            'select_fields'             => $fields,
            'link_name_to_fields_array' => array(),
            'track_view'                => false,
        ));

        return $this->parseEntryRows($res);
    }

    private function entryList(Registry $params, string $module, string $query, array $fields, ?callable $rowFilter = null): array
    {
        try {
            $res = $this->call($params, 'get_entry_list', array(
                'session'                   => $this->login($params),
                'module_name'               => $module,
                'query'                     => $query,
                'order_by'                  => '',
                'offset'                    => 0,
                'select_fields'             => $fields,
                'link_name_to_fields_array' => array(),
                'max_results'               => 200,
                'deleted'                   => 0,
                'favorites'                 => false,
            ));
        } catch (\Throwable $e) {
            if ($rowFilter === null || !$this->isQueryBlockedError($e)) {
                throw $e;
            }
            // SuiteCRM 8 blocks WHERE clauses in get_entry_list; fall back to
            // fetching all rows and filtering in PHP.
            return $this->entryListFiltered($params, $module, $fields, $rowFilter);
        }

        // The SQL query already filtered the rows; $rowFilter is only needed
        // for the WHERE-blocked fallback below.
        return $this->parseEntryRows($res);
    }

    /**
     * get_entry_list without a WHERE clause, paged through all records and
     * filtered in PHP. Used when SuiteCRM 8's disable_v4_api_query_where
     * blocks queries.
     *
     * @return array<int,array>
     */
    /** True when SuiteCRM rejected the query WHERE clause (SuiteCRM 8). */
    private function isQueryBlockedError(\Throwable $e): bool
    {
        return (bool) preg_match('/disable_v4_api_query_where|query parameter blocked|you do not have access/i', $e->getMessage());
    }

    private function entryListFiltered(Registry $params, string $module, array $fields, callable $rowFilter): array
    {
        $rows   = array();
        $offset = 0;
        $page   = 200;

        do {
            $res = $this->call($params, 'get_entry_list', array(
                'session'                   => $this->login($params),
                'module_name'               => $module,
                'query'                     => '',
                'order_by'                  => '',
                'offset'                    => $offset,
                'select_fields'             => $fields,
                'link_name_to_fields_array' => array(),
                'max_results'               => $page,
                'deleted'                   => 0,
                'favorites'                 => false,
            ));
            $batch = $this->parseEntryRows($res);
            foreach ($batch as $row) {
                if ($rowFilter($row)) {
                    $rows[] = $row;
                }
            }
            $offset += $page;
            $exhausted = count($batch) < $page;
        } while (!$exhausted && $offset < 10000);

        return $rows;
    }

    private function getEntry(Registry $params, string $module, string $id, array $fields): array
    {
        return $this->getEntries($params, $module, array($id), $fields)[0] ?? array();
    }

    public function findContactId(Registry $params, string $email): ?string
    {
        $res = $this->call($params, 'search_by_module', array(
            'session'             => $this->login($params),
            'search_string'       => trim($email),
            'modules'             => array('Contacts'),
            'offset'              => 0,
            'max_results'         => 5,
            'assigned_user_id'    => '',
            'select_fields'       => array('id', 'email1'),
            'unified_search_only' => false,
            'favorites'           => false,
        ));

        foreach ($res['entry_list'] ?? array() as $block) {
            foreach ($block['records'] ?? array() as $rec) {
                $id = $rec['id']['value'] ?? '';
                if ($id !== '' && strcasecmp((string) ($rec['email1']['value'] ?? ''), trim($email)) === 0) {
                    return (string) $id;
                }
            }
        }

        return null;
    }

    /** @return array<string,array> Levels keyed by id */
    public function getLevels(Registry $params, bool $activeOnly = true): array
    {
        return $this->cachedPublic($params, 'levels', array($activeOnly), function () use ($params, $activeOnly): array {
            return $this->loadLevels($params, $activeOnly);
        });
    }

    private function loadLevels(Registry $params, bool $activeOnly = true): array
    {
        $query = $activeOnly ? "fr_membership_levels.level_status = 'Active'" : '';
        $levels = array();
        $activeFilter = $activeOnly
            ? static fn(array $row): bool => (string) ($row['level_status'] ?? '') === 'Active'
            : null;
        foreach ($this->entryList($params, 'fr_MembershipLevels', $query, array('id', 'name', 'level_code', 'dues_amount', 'duration_months', 'description', 'level_status'), $activeFilter) as $row) {
            $levels[$row['id']] = $row;
        }
        uasort($levels, static fn($a, $b) => (float) ($a['dues_amount'] ?? 0) <=> (float) ($b['dues_amount'] ?? 0));

        return $levels;
    }

    public function getMemberships(Registry $params, string $contactId): array
    {
        $cid  = self::cleanId($contactId);
        $rows = $this->entryList(
            $params,
            'fr_Memberships',
            "fr_memberships.contact_id = '" . $cid . "'",
            array('id', 'name', 'level_id', 'contact_id', 'start_date', 'expiration_date', 'membership_status'),
            static fn(array $row): bool => self::cleanId((string) ($row['contact_id'] ?? '')) === $cid
        );
        usort($rows, static fn($a, $b) => strcmp((string) ($b['expiration_date'] ?? ''), (string) ($a['expiration_date'] ?? '')));

        return $rows;
    }

    /**
     * Donations for a contact, newest first, with fund_name resolved.
     *
     * @return array<int,array>
     */
    public function getDonations(Registry $params, string $contactId): array
    {
        $cid  = self::cleanId($contactId);
        $rows = $this->entryList(
            $params,
            'fr_Donations',
            "fr_donations.contact_id = '" . $cid . "'",
            array('id', 'name', 'amount', 'tax_deductible_amount', 'currency_id', 'date_received', 'date_entered', 'status', 'payment_method', 'gift_type', 'fund_id', 'contact_id'),
            static fn(array $row): bool => self::cleanId((string) ($row['contact_id'] ?? '')) === $cid
        );
        usort($rows, static function ($a, $b) {
            return strcmp(
                (string) ((string) ($b['date_received'] ?? '') !== '' ? $b['date_received'] : ($b['date_entered'] ?? '')),
                (string) ((string) ($a['date_received'] ?? '') !== '' ? $a['date_received'] : ($a['date_entered'] ?? ''))
            );
        });

        $fundIds = array();
        foreach ($rows as $row) {
            $fid = self::cleanId((string) ($row['fund_id'] ?? ''));
            if ($fid !== '') {
                $fundIds[$fid] = true;
            }
        }
        $fundNames = $this->getFundNames($params, array_keys($fundIds));
        foreach ($rows as &$row) {
            $row['fund_name'] = $fundNames[self::cleanId((string) ($row['fund_id'] ?? ''))] ?? '';
        }
        unset($row);

        return $rows;
    }

    /** @return array<string,string> fund id => name */
    private function getFundNames(Registry $params, array $ids): array
    {
        if ($ids === array()) {
            return array();
        }
        $names  = array();
        foreach ($this->getEntries($params, 'fr_Funds', $ids, array('id', 'name')) as $row) {
            $names[(string) ($row['id'] ?? '')] = (string) ($row['name'] ?? '');
        }

        return $names;
    }

    /**
     * Signed SuiteCRM tax-receipt download URL for the donor portal entry point,
     * or '' when no portal secret is configured.
     */
    public function receiptUrl(Registry $params, string $contactId, int $year): string
    {
        $secret = trim((string) $params->get('portal_secret', ''));
        if ($secret === '' || $contactId === '' || $year < 1990) {
            return '';
        }
        $exp   = time() + 86400;
        $token = hash_hmac('sha256', $contactId . '|' . $year . '|' . $exp, $secret);

        return $this->getBaseUrl($params) . '/index.php?' . http_build_query(array(
            'entryPoint' => 'frDonorPortal',
            'task'       => 'receipt',
            'cid'        => $contactId,
            'year'       => $year,
            'exp'        => $exp,
            'token'      => $token,
        ));
    }

    private function setMembershipStatus(Registry $params, string $membershipId, string $status, string $transactionId = '', string $description = ''): void
    {
        $fields = array(
            array('name' => 'id', 'value' => $membershipId),
            array('name' => 'membership_status', 'value' => $status),
        );
        if ($transactionId !== '') {
            $fields[] = array('name' => 'transaction_id', 'value' => $transactionId);
        }
        if ($description !== '') {
            $fields[] = array('name' => 'description', 'value' => $description);
        }
        $response = $this->call($params, 'set_entry', array(
            'session'         => $this->login($params),
            'module_name'     => 'fr_Memberships',
            'name_value_list' => $fields,
        ));
        if (empty($response['id'])) {
            throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_RECORD_MEMBERSHIP'));
        }
    }

    /**
     * Creates a Pending membership for a level, then takes payment.
     * Amount and dates are always derived server-side from the level and the contact's current memberships.
     */
    public function purchaseMembership(Registry $params, array $member, string $levelId, string $paymentToken, int $moduleId): array
    {
        $levelId = self::cleanId($levelId);
        $levels = $this->getLevels($params);
        if (!isset($levels[$levelId])) {
            throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_LEVEL'));
        }

        $gatewayDriver = (string) $params->get('payment_gateway', 'none');
        if ($gatewayDriver === 'stripe' && $paymentToken === '') {
            throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_CARD'));
        }

        $level  = $levels[$levelId];
        $amount = round((float) $level['dues_amount'], 2);
        $months = max(1, (int) $level['duration_months']);

        $contactId = $this->findOrCreateDonor($params, $member['first_name'], $member['last_name'], $member['email']);

        $today = date('Y-m-d');
        $start = $today;
        foreach ($this->getMemberships($params, $contactId) as $existing) {
            if (($existing['membership_status'] ?? '') === 'Active' && ($existing['level_id'] ?? '') === $levelId
                && ($existing['expiration_date'] ?? '') >= $today && $existing['expiration_date'] > $start) {
                $start = $existing['expiration_date'];
            }
        }
        $expires = (new \DateTime($start))->modify('+' . $months . ' months')->format('Y-m-d');

        $memberName = $member['first_name'] . ' ' . $member['last_name'];
        $title = $level['name'] . ' Membership - ' . $memberName;
        $currency = (string) $params->get('currency', 'USD');

        $membership = $this->call($params, 'set_entry', array(
            'session'         => $this->login($params),
            'module_name'     => 'fr_Memberships',
            'name_value_list' => array(
                array('name' => 'name', 'value' => $title),
                array('name' => 'contact_id', 'value' => $contactId),
                array('name' => 'level_id', 'value' => $levelId),
                array('name' => 'start_date', 'value' => $start),
                array('name' => 'expiration_date', 'value' => $expires),
                array('name' => 'membership_status', 'value' => 'Pending'),
                array('name' => 'payment_method', 'value' => self::PAYMENT_METHOD),
                array('name' => 'amount', 'value' => $amount),
                array('name' => 'payment_currency', 'value' => $currency),
                array('name' => 'payment_gateway', 'value' => $gatewayDriver),
            ),
        ));
        if (empty($membership['id'])) {
            throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_RECORD_MEMBERSHIP'));
        }
        $membershipId = (string) $membership['id'];

        $result = array(
            'id'              => $membershipId,
            'member'          => $memberName,
            'level_name'      => $level['name'],
            'amount'          => $amount,
            'start_date'      => $start,
            'expiration_date' => $expires,
            'status'          => 'Pending',
            'redirect_url'    => '',
        );

        if ($gatewayDriver === 'none') {
            return $result;
        }

        $base = Uri::getInstance()->toString(array('scheme', 'host', 'port', 'path'))
            . '?crmfund_mod=' . $moduleId . '&membership_id=' . urlencode($membershipId);

        $pay = (new PaymentGatewayService())->purchase($params, array(
            'amount'               => $amount,
            'currency'             => $currency,
            'description'          => $title,
            'reference_id'         => $membershipId,
            'payment_method_token' => $paymentToken,
            'return_url'           => $base . '&crmfund_cb=mreturn',
            'cancel_url'           => $base . '&crmfund_cb=mcancel',
        ));

        if ($pay->isSuccessful) {
            $this->setMembershipStatus($params, $membershipId, 'Active', $pay->transactionReference);
            $result['status'] = 'Active';

            return $result;
        }

        if ($pay->isRedirect && $pay->redirectUrl !== '') {
            $result['redirect_url'] = $pay->redirectUrl;

            return $result;
        }

        $this->setMembershipStatus($params, $membershipId, 'Cancelled', $pay->transactionReference, 'Payment failed: ' . $pay->message);

        throw new \RuntimeException(Text::sprintf('MOD_CRMFUND_ERR_PAYMENT_FAILED', $pay->message));
    }

    /** Returns the membership only if it is Pending and belongs to the given contact. */
    private function ownedPendingMembership(Registry $params, string $membershipId, string $contactId): array
    {
        $membership = $this->getEntry($params, 'fr_Memberships', $membershipId, array('id', 'name', 'level_id', 'contact_id', 'membership_status', 'start_date', 'expiration_date', 'amount', 'payment_currency', 'payment_gateway'));
        if (!$membership || ($membership['contact_id'] ?? '') !== $contactId || ($membership['membership_status'] ?? '') !== 'Pending') {
            throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_MEMBERSHIP_PROCESSED'));
        }

        return $membership;
    }

    public function cancelMembershipPurchase(Registry $params, string $membershipId, string $contactId): void
    {
        $membership = $this->ownedPendingMembership($params, self::cleanId($membershipId), $contactId);
        $this->setMembershipStatus($params, $membership['id'], 'Cancelled');
    }

    public function completeMembershipRedirect(Registry $params, string $membershipId, string $contactId, string $memberName): array
    {
        $membership = $this->ownedPendingMembership($params, self::cleanId($membershipId), $contactId);
        if (!isset($membership['amount']) || !is_numeric($membership['amount'])
            || empty($membership['payment_currency']) || empty($membership['payment_gateway'])
            || $membership['payment_gateway'] !== (string) $params->get('payment_gateway', 'none')) {
            throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_MEMBERSHIP_PAYMENT_DETAILS'));
        }
        $amount = (float) $membership['amount'];
        $levels = $this->getLevels($params, false);

        $returnUrl = Uri::getInstance()->toString();
        $pay = (new PaymentGatewayService())->completePurchase($params, array(
            'amount'       => $amount,
            'currency'     => $membership['payment_currency'],
            'reference_id' => $membership['id'],
            'return_url'   => $returnUrl,
            'cancel_url'   => $returnUrl,
        ));

        if ($pay->isSuccessful) {
            $this->setMembershipStatus($params, $membership['id'], 'Active', $pay->transactionReference);

            return array(
                'id'              => $membership['id'],
                'member'          => $memberName,
                'level_name'      => $levels[$membership['level_id']]['name'] ?? '',
                'amount'          => $amount,
                'start_date'      => $membership['start_date'],
                'expiration_date' => $membership['expiration_date'],
                'status'          => 'Active',
            );
        }

        $this->setMembershipStatus($params, $membership['id'], 'Cancelled', $pay->transactionReference, 'Redirect payment failed: ' . $pay->message);

        throw new \RuntimeException(Text::sprintf('MOD_CRMFUND_ERR_PAYMENT_INCOMPLETE', $pay->message));
    }
}