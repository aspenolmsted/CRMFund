<?php

namespace Alliance\CrmFund;

use Alliance\Library\CrmPayments\PaymentGatewayService;

defined('ABSPATH') || exit;

class CrmFundClient
{
    private const DONATION_MODULE = 'fr_Donations';
    private const SESSION_CACHE_TTL = 3600;
    private const PUBLIC_CACHE_TTL = 120;
    private const READ_METHODS = ['get_entry_list', 'get_entry', 'get_entries', 'search_by_module'];

    private ?string $sessionId = null;
    private bool $sessionFromCache = false;

    private function getBaseUrl(Params $params): string
    {
        $rawUrl  = trim((string) $params->get('suitecrm_url', ''));
        $baseUrl = preg_replace('#/(index\.php|service/v4_1/rest\.php)$#i', '', rtrim($rawUrl, '/'));
        if ($baseUrl === '') {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
            throw new \RuntimeException(__('SuiteCRM URL is not configured in CRMFund settings.', 'crmfund-donate'));
        }

        return $baseUrl;
    }

    private function call(Params $params, string $method, array $restData): array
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

    private function callOnce(Params $params, string $method, array $restData): array
    {
        $endpoint = $this->getBaseUrl($params) . '/service/v4_1/rest.php';
        $response = wp_remote_post($endpoint, [
            'timeout' => 30,
            'body'    => [
                'method'        => $method,
                'input_type'    => 'JSON',
                'response_type' => 'JSON',
                'rest_data'     => wp_json_encode($restData),
            ],
        ]);

        if (is_wp_error($response)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
            throw new \RuntimeException('SuiteCRM request failed: ' . $response->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            $snippet = trim((string) preg_replace('/\s+/', ' ', (string) wp_remote_retrieve_body($response)));
            if (strlen($snippet) > 300) {
                $snippet = substr($snippet, 0, 300) . '…';
            }
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
            throw new \RuntimeException('SuiteCRM API HTTP error ' . $code . ' at ' . $endpoint . ($snippet !== '' ? ' — ' . $snippet : ''));
        }

        $decoded = json_decode((string) wp_remote_retrieve_body($response), true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Invalid JSON response from SuiteCRM.');
        }

        if (isset($decoded['name'], $decoded['number']) && !isset($decoded['id']) && !isset($decoded['entry_list'])) {
            $mod = isset($restData['module_name']) ? ' [' . $restData['module_name'] . ']' : '';
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
            throw new \RuntimeException('SuiteCRM API error' . $mod . ': ' . ($decoded['description'] ?? $decoded['name']));
        }

        return $decoded;
    }

    /** Drops a possibly stale cached session and allows one retry for read-only calls. */
    private function retryWithFreshSession(Params $params, string $method, array $restData): bool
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

    private function login(Params $params): string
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

        $res = $this->call($params, 'login', [
            'user_auth' => [
                'user_name' => (string) $params->get('suitecrm_user', ''),
                'password'  => md5((string) $params->get('suitecrm_password', '')),
            ],
            'application_name' => 'WordPress_CRMFund_Donate',
        ]);

        if (empty($res['id'])) {
            throw new \RuntimeException('Failed to authenticate with SuiteCRM.');
        }

        $this->sessionId = (string) $res['id'];
        $this->storeCachedSession($params, $this->sessionId);

        return $this->sessionId;
    }

    private function sessionCacheKey(Params $params): string
    {
        return 'crmfund_sc_' . md5(
            $this->getBaseUrl($params) . '|'
            . (string) $params->get('suitecrm_user', '') . '|'
            . md5((string) $params->get('suitecrm_password', ''))
        );
    }

    private function getCachedSession(Params $params): ?string
    {
        if (!function_exists('get_transient')) {
            return null;
        }
        $data = get_transient($this->sessionCacheKey($params));

        return is_string($data) && $data !== '' ? $data : null;
    }

    private function storeCachedSession(Params $params, string $sessionId): void
    {
        if (function_exists('set_transient')) {
            set_transient($this->sessionCacheKey($params), $sessionId, self::SESSION_CACHE_TTL);
        }
    }

    private function forgetCachedSession(Params $params): void
    {
        if (function_exists('delete_transient')) {
            delete_transient($this->sessionCacheKey($params));
        }
    }

    /** Serves public read-only data from transients for a short TTL. */
    private function cachedPublic(Params $params, string $what, array $args, callable $callback): array
    {
        if (!function_exists('get_transient') || !function_exists('set_transient')) {
            return $callback();
        }
        $scope = md5($this->getBaseUrl($params) . '|' . (string) $params->get('suitecrm_user', ''));
        $key   = 'crmfund_pub_' . $what . '_' . $scope . '_' . md5((string) wp_json_encode($args));
        $hit   = get_transient($key);
        if (is_array($hit)) {
            return $hit;
        }

        $result = $callback();

        if (is_array($result)) {
            set_transient($key, $result, self::PUBLIC_CACHE_TTL);
        }

        return $result;
    }

    public static function cleanId(string $id): string
    {
        return preg_replace('/[^a-zA-Z0-9\-]/', '', $id);
    }

    public function fundName(Params $params): string
    {
        $name = trim((string) $params->get('fund_display_name', ''));

        return $name !== '' ? $name : __('Designated Fund', 'crmfund-donate');
    }

    public function findOrCreateDonor(Params $params, string $first, string $last, string $email, string $phone = ''): string
    {
        $session = $this->login($params);
        $email   = trim($email);

        $search = $this->call($params, 'search_by_module', [
            'session'             => $session,
            'search_string'       => $email,
            'modules'             => ['Contacts'],
            'offset'              => 0,
            'max_results'         => 5,
            'assigned_user_id'    => '',
            'select_fields'       => ['id', 'first_name', 'last_name', 'email1'],
            'unified_search_only' => false,
            'favorites'           => false,
        ]);

        foreach ($search['entry_list'] ?? [] as $block) {
            foreach ($block['records'] ?? [] as $rec) {
                $id = $rec['id']['value'] ?? '';
                if ($id !== '' && strcasecmp((string) ($rec['email1']['value'] ?? ''), $email) === 0) {
                    return (string) $id;
                }
            }
        }

        $created = $this->call($params, 'set_entry', [
            'session'         => $session,
            'module_name'     => 'Contacts',
            'name_value_list' => [
                ['name' => 'first_name', 'value' => trim($first)],
                ['name' => 'last_name', 'value' => trim($last)],
                ['name' => 'email1', 'value' => $email],
                ['name' => 'phone_work', 'value' => trim($phone)],
            ],
        ]);

        if (empty($created['id'])) {
            throw new \RuntimeException('Unable to create Donor Contact in SuiteCRM.');
        }

        return (string) $created['id'];
    }

    public function updateStatus(Params $params, string $donationId, string $status, string $txRef = '', string $note = ''): void
    {
        $fields = [
            ['name' => 'id', 'value' => $donationId],
            ['name' => 'status', 'value' => $status],
        ];
        if ($txRef !== '') {
            $fields[] = ['name' => 'transaction_id', 'value' => $txRef];
        }
        if ($note !== '') {
            $fields[] = ['name' => 'description', 'value' => $note];
        }

        $this->call($params, 'set_entry', [
            'session'         => $this->login($params),
            'module_name'     => self::DONATION_MODULE,
            'name_value_list' => $fields,
        ]);
    }

    /**
     * $urls: callable(string $donationId, string $freq, string $donor, float $amount, string $kind): string
     * returns the return/cancel callback URL for the given kind ('return'|'cancel').
     */
    public function submitDonation(Params $params, array $payload, callable $urls): array
    {
        $amount = round((float) ($payload['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new \RuntimeException(__('Please select or enter a valid donation amount.', 'crmfund-donate'));
        }

        $first = trim((string) ($payload['first_name'] ?? ''));
        $last  = trim((string) ($payload['last_name'] ?? ''));
        $email = trim((string) ($payload['email'] ?? ''));
        if ($first === '' || $last === '' || !is_email($email)) {
            throw new \RuntimeException(__('Please enter your first name, last name, and a valid email address.', 'crmfund-donate'));
        }

        $driver = (string) $params->get('payment_gateway', 'none');
        $token  = trim((string) ($payload['payment_method_token'] ?? ''));
        if ($driver === 'stripe' && $token === '') {
            throw new \RuntimeException(__('Please enter valid credit card details.', 'crmfund-donate'));
        }

        $fundName = $this->fundName($params);
        $fundId   = self::cleanId((string) $params->get('fund_id', ''));
        $contact  = $this->findOrCreateDonor($params, $first, $last, $email, (string) ($payload['phone'] ?? ''));

        $title     = $fundName . ' - ' . $first . ' ' . $last . ' ($' . number_format($amount, 2) . ')';
        $tribute   = trim((string) ($payload['tribute'] ?? ''));
        $recurring = !empty($payload['is_recurring']);
        $freqKey   = strtolower(trim((string) ($payload['recurring_frequency'] ?? 'monthly')));
        if (!in_array($freqKey, ['monthly', 'quarterly', 'yearly'], true)) {
            $freqKey = 'monthly';
        }
        $freq      = $recurring ? ucfirst($freqKey) . ' Recurring' : 'One-Time';
        $baseDesc  = 'Frequency: ' . $freq . ($tribute !== '' ? "\nTribute/Note: " . $tribute : '');
        $donor     = $first . ' ' . $last;

        // Gateway-managed recurring gift: Stripe creates a Subscription the
        // donor confirms inline; PayPal redirects to its hosted approval page.
        // The webhook records each billed cycle as a gift.
        if ($recurring && in_array($driver, ['stripe', 'paypal_express'], true)) {
            return $this->submitSubscription($params, $payload, $contact, $amount, $title, $fundId, $freqKey, $freq, $email, $driver);
        }

        $fields = [
            ['name' => 'name', 'value' => $title],
            ['name' => 'amount', 'value' => $amount],
            ['name' => 'date_received', 'value' => gmdate('Y-m-d')],
            ['name' => 'contact_id', 'value' => $contact],
            ['name' => 'status', 'value' => $driver === 'none' ? 'Completed' : 'Pending'],
            ['name' => 'is_recurring', 'value' => $recurring ? 1 : 0],
            ['name' => 'tribute', 'value' => $tribute],
            ['name' => 'description', 'value' => $baseDesc],
        ];
        if ($recurring) {
            $fields[] = ['name' => 'recurring_frequency', 'value' => ucfirst($freqKey)];
        }
        if ($fundId !== '') {
            $fields[] = ['name' => 'fund_id', 'value' => $fundId];
        }

        $res = $this->call($params, 'set_entry', [
            'session'         => $this->login($params),
            'module_name'     => self::DONATION_MODULE,
            'name_value_list' => $fields,
        ]);
        if (empty($res['id'])) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
            throw new \RuntimeException('SuiteCRM failed to record the donation in ' . self::DONATION_MODULE . '.');
        }

        $donationId = (string) $res['id'];
        $result     = [
            'id'           => $donationId,
            'fund_name'    => $fundName,
            'amount'       => $amount,
            'donor'        => $donor,
            'frequency'    => $freq,
            'redirect_url' => '',
        ];

        if ($driver === 'none') {
            return $result;
        }

        $pay = (new PaymentGatewayService())->purchase($params, [
            'amount'               => $amount,
            'currency'             => (string) $params->get('currency', 'USD'),
            'description'          => $title,
            'reference_id'         => $donationId,
            'payment_method_token' => $token,
            'return_url'           => $urls($donationId, $freq, $donor, $amount, 'return'),
            'cancel_url'           => $urls($donationId, $freq, $donor, $amount, 'cancel'),
        ]);

        if ($pay->isSuccessful) {
            $this->updateStatus($params, $donationId, 'Completed', $pay->transactionReference,
                $baseDesc . "\nGateway: " . $driver . ' | Ref: ' . $pay->transactionReference);
            $result['tx_ref'] = $pay->transactionReference;

            return $result;
        }

        if ($pay->isRedirect && $pay->redirectUrl !== '') {
            $result['redirect_url'] = $pay->redirectUrl;

            return $result;
        }

        $this->updateStatus($params, $donationId, 'Failed', $pay->transactionReference, $baseDesc . "\nPayment Failed: " . $pay->message);

        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
        throw new \RuntimeException(sprintf(__('Payment failed: %s', 'crmfund-donate'), $pay->message));
    }

    /**
     * Creates a Stripe subscription for a recurring gift and records the
     * subscription state on the donor's Contacts record. Returns result keys
     * including subscription_client_secret when the donor must confirm the
     * first invoice (3DS etc.).
     */
    private function submitSubscription(Params $params, array $payload, string $contactId, float $amount, string $title, string $fundId, string $freqKey, string $freq, string $email, string $driver = 'stripe'): array
    {
        $token = trim((string) ($payload['payment_method_token'] ?? ''));

        if ($driver === 'paypal_express') {
            return $this->submitPayPalSubscription($params, $payload, $contactId, $amount, $title, $fundId, $freqKey, $freq, $email);
        }

        $pay = (new PaymentGatewayService())->createSubscription($params, [
            'amount'               => $amount,
            'currency'             => (string) $params->get('currency', 'USD'),
            'description'          => $title,
            'reference_id'         => $contactId,
            'payment_method_token' => $token,
            'frequency'            => $freqKey,
            'customer_email'       => $email,
        ]);

        if ($pay->subscriptionId === '' || (!$pay->isSuccessful && $pay->clientSecret === '')) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
            throw new \RuntimeException(sprintf(__('Could not start the recurring gift: %s', 'crmfund-donate'), $pay->message));
        }

        $status = $pay->isSuccessful ? 'Active' : 'Pending';
        $this->updateRecurring($params, $contactId, [
            'recurring_status'         => $status,
            'recurring_frequency'      => ucfirst($freqKey),
            'recurring_amount'         => $amount,
            'recurring_fund_id'        => $fundId,
            'recurring_gateway'        => 'stripe',
            'gateway_subscription_id'  => $pay->subscriptionId,
            'gateway_customer_id'      => $pay->customerId,
            'recurring_started'        => gmdate('Y-m-d'),
            'recurring_end_date'       => '',
        ]);

        $first = trim((string) ($payload['first_name'] ?? ''));
        $last  = trim((string) ($payload['last_name'] ?? ''));

        $result = [
            'id'                       => $pay->subscriptionId,
            'contact_id'               => $contactId,
            'fund_name'                => $this->fundName($params),
            'amount'                   => $amount,
            'donor'                    => trim($first . ' ' . $last),
            'frequency'                => $freq,
            'tx_ref'                   => $pay->subscriptionId,
            'subscription_id'          => $pay->subscriptionId,
            'subscription_client_secret' => $pay->clientSecret,
            'redirect_url'             => '',
        ];

        return $result;
    }

    /**
     * Creates a PayPal Billing Subscription for a recurring gift, records the
     * pending state on the donor's Contacts record, and returns the hosted
     * approval URL for the donor to complete on paypal.com.
     */
    private function submitPayPalSubscription(Params $params, array $payload, string $contactId, float $amount, string $title, string $fundId, string $freqKey, string $freq, string $email): array
    {
        $pay = (new PaymentGatewayService())->createPayPalSubscription($params, [
            'amount'         => $amount,
            'currency'       => (string) $params->get('currency', 'USD'),
            'description'    => $title,
            'reference_id'   => $contactId,
            'customer_email' => $email,
            'frequency'      => $freqKey,
            'brand_name'     => (string) $params->get('fund_display_name', 'Recurring Gift'),
            'return_url'     => (string) ($payload['paypal_return_url'] ?? ''),
            'cancel_url'     => (string) ($payload['paypal_cancel_url'] ?? ''),
        ]);

        if ($pay->subscriptionId === '' || $pay->redirectUrl === '') {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
            throw new \RuntimeException(sprintf(__('Could not start the recurring gift: %s', 'crmfund-donate'), $pay->message));
        }

        $this->updateRecurring($params, $contactId, [
            'recurring_status'         => 'Pending',
            'recurring_frequency'      => ucfirst($freqKey),
            'recurring_amount'         => $amount,
            'recurring_fund_id'        => $fundId,
            'recurring_gateway'        => 'paypal',
            'gateway_subscription_id'  => $pay->subscriptionId,
            'gateway_customer_id'      => '',
            'recurring_started'        => gmdate('Y-m-d'),
            'recurring_end_date'       => '',
        ]);

        $first = trim((string) ($payload['first_name'] ?? ''));
        $last  = trim((string) ($payload['last_name'] ?? ''));

        // Stash the pending signup (keyed by the signed return URL's pending
        // key) so the return handler can verify the subscription without
        // depending on the contact field read-back.
        $pendingKey = preg_replace('/[^A-Za-z0-9]/', '', (string) ($payload['pending_key'] ?? ''));
        if ($pendingKey !== '') {
            set_transient('crmfund_ppsub_' . $pendingKey, [
                'contact_id'      => $contactId,
                'subscription_id' => $pay->subscriptionId,
                'amount'          => $amount,
                'donor'           => trim($first . ' ' . $last),
                'frequency'       => $freq,
                'fund_name'       => $this->fundName($params),
            ], HOUR_IN_SECONDS);
        }

        return [
            'id'             => $pay->subscriptionId,
            'contact_id'     => $contactId,
            'fund_name'      => $this->fundName($params),
            'amount'         => $amount,
            'donor'          => trim($first . ' ' . $last),
            'frequency'      => $freq,
            'tx_ref'         => $pay->subscriptionId,
            'subscription_id' => $pay->subscriptionId,
            'redirect_url'   => $pay->redirectUrl,
        ];
    }

    /**
     * Confirms a PayPal subscription after the donor returns from the hosted
     * approval page. Verifies the subscription id stored on the contact and
     * that PayPal reports it ACTIVE, then marks the recurring gift Active.
     */
    public function completePayPalSubscriptionReturn(Params $params, string $email, string $subscriptionId, array $meta, array $pending = []): array
    {
        $contactId = (string) ($pending['contact_id'] ?? '');
        if ($contactId === '') {
            $found = $this->findContactId($params, $email);
            if ($found === null) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
                throw new \RuntimeException(__('We could not find a donor record matching your account email.', 'crmfund-donate'));
            }
            $contactId = $found;
        }

        // The pending signup holds the subscription id we created; the
        // returning subscription_id must match it. Pending records without it
        // (older signups) fall back to the id stored on the contact.
        $expected = (string) ($pending['subscription_id'] ?? '');
        if ($expected !== '') {
            if ($expected !== $subscriptionId) {
                throw new \RuntimeException(__('This recurring gift could not be verified. Please contact us if you were charged.', 'crmfund-donate'));
            }
        } else {
            $recurring = $this->getRecurring($params, $contactId);
            $stored    = (string) ($recurring['gateway_subscription_id'] ?? '');
            if ($stored === '' || $stored !== $subscriptionId) {
                throw new \RuntimeException(__('This recurring gift could not be verified. Please contact us if you were charged.', 'crmfund-donate'));
            }
        }

        $sub    = (new PaymentGatewayService())->getPayPalSubscription($params, $subscriptionId);
        $status = (string) ($sub['status'] ?? '');
        if ($status !== 'ACTIVE') {
            throw new \RuntimeException(sprintf(
                /* translators: %s: PayPal subscription status */
                __('Your PayPal recurring gift is not active yet (status: %s). If you completed approval, it will activate shortly.', 'crmfund-donate'),
                $status !== '' ? $status : 'unknown'
            ));
        }

        $this->updateRecurring($params, $contactId, [
            'recurring_status'        => 'Active',
            'recurring_gateway'       => 'paypal',
            'gateway_subscription_id' => $subscriptionId,
            'recurring_end_date'      => '',
        ]);

        return [
            'id'         => $subscriptionId,
            'fund_name'  => (string) ($pending['fund_name'] ?? $this->fundName($params)),
            'amount'     => (float) ($pending['amount'] ?? $meta['amount'] ?? 0),
            'donor'      => (string) ($pending['donor'] ?? $meta['donor'] ?? ''),
            'frequency'  => (string) ($pending['frequency'] ?? $meta['frequency'] ?? 'Recurring'),
            'tx_ref'     => $subscriptionId,
            'recurring'  => true,
        ];
    }

    /** Marks an unapproved PayPal subscription as canceled after the donor abandons approval. */
    public function cancelPayPalSubscriptionReturn(Params $params, string $email, string $subscriptionId, array $pending = []): void
    {
        $contactId = (string) ($pending['contact_id'] ?? '');
        if ($contactId === '') {
            $found = $this->findContactId($params, $email);
            if ($found === null) {
                return;
            }
            $contactId = $found;
        }

        $expected = (string) ($pending['subscription_id'] ?? '');
        if ($expected !== '') {
            if ($expected !== $subscriptionId) {
                return;
            }
        } else {
            $recurring = $this->getRecurring($params, $contactId);
            if ((string) ($recurring['gateway_subscription_id'] ?? '') !== $subscriptionId) {
                return;
            }
        }

        $this->updateRecurring($params, $contactId, [
            'recurring_status'   => 'Canceled',
            'recurring_end_date' => gmdate('Y-m-d'),
        ]);
    }

    /** Recurring-gift fields stored on the donor's Contacts record. */
    public function getRecurring(Params $params, string $contactId): array
    {
        return $this->getEntry($params, 'Contacts', $contactId, [
            'id', 'recurring_status', 'recurring_frequency', 'recurring_amount',
            'recurring_fund_id', 'recurring_gateway', 'gateway_subscription_id',
            'gateway_customer_id', 'recurring_started', 'recurring_end_date',
        ]);
    }

    /** Writes recurring-gift fields onto a Contacts record. */
    public function updateRecurring(Params $params, string $contactId, array $fields): void
    {
        $nvl = [['name' => 'id', 'value' => self::cleanId($contactId)]];
        foreach ($fields as $name => $value) {
            $nvl[] = ['name' => $name, 'value' => $value];
        }
        $this->call($params, 'set_entry', [
            'session'         => $this->login($params),
            'module_name'     => 'Contacts',
            'name_value_list' => $nvl,
        ]);
    }

    public function completeRedirectDonation(Params $params, string $donationId, float $amount, string $donor, string $freq): array
    {
        $pay = (new PaymentGatewayService())->completePurchase($params, [
            'amount'       => $amount,
            'currency'     => (string) $params->get('currency', 'USD'),
            'reference_id' => $donationId,
        ]);

        if ($pay->isSuccessful) {
            $this->updateStatus($params, $donationId, 'Completed', $pay->transactionReference,
                'Completed via redirect gateway | Ref: ' . $pay->transactionReference);

            return [
                'id'        => $donationId,
                'fund_name' => $this->fundName($params),
                'amount'    => $amount,
                'donor'     => $donor,
                'frequency' => $freq,
                'tx_ref'    => $pay->transactionReference,
            ];
        }

        $this->updateStatus($params, $donationId, 'Failed', $pay->transactionReference, 'Redirect payment failed: ' . $pay->message);

        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
        throw new \RuntimeException(sprintf(__('Payment could not be completed: %s', 'crmfund-donate'), $pay->message));
    }

    // ---- Memberships -------------------------------------------------------

    /** @return array<int,array> */
    private function parseEntryRows(array $res): array
    {
        $rows = [];
        foreach ($res['entry_list'] ?? [] as $entry) {
            $row = ['id' => (string) ($entry['id'] ?? '')];
            foreach ($entry['name_value_list'] ?? [] as $key => $nv) {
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
    private function getEntries(Params $params, string $module, array $ids, array $fields): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn($id): string => self::cleanId((string) $id),
            $ids
        ))));
        if ($ids === []) {
            return [];
        }

        $res = $this->call($params, 'get_entries', [
            'session'                   => $this->login($params),
            'module_name'               => $module,
            'ids'                       => $ids,
            'select_fields'             => $fields,
            'link_name_to_fields_array' => [],
            'track_view'                => false,
        ]);

        return $this->parseEntryRows($res);
    }

    private function entryList(Params $params, string $module, string $query, array $fields, ?callable $rowFilter = null): array
    {
        try {
            $res = $this->call($params, 'get_entry_list', [
                'session'                   => $this->login($params),
                'module_name'               => $module,
                'query'                     => $query,
                'order_by'                  => '',
                'offset'                    => 0,
                'select_fields'             => $fields,
                'link_name_to_fields_array' => [],
                'max_results'               => 200,
                'deleted'                   => 0,
                'favorites'                 => false,
            ]);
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

    private function entryListFiltered(Params $params, string $module, array $fields, callable $rowFilter): array
    {
        $rows   = [];
        $offset = 0;
        $page   = 200;

        do {
            $res = $this->call($params, 'get_entry_list', [
                'session'                   => $this->login($params),
                'module_name'               => $module,
                'query'                     => '',
                'order_by'                  => '',
                'offset'                    => $offset,
                'select_fields'             => $fields,
                'link_name_to_fields_array' => [],
                'max_results'               => $page,
                'deleted'                   => 0,
                'favorites'                 => false,
            ]);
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

    private function getEntry(Params $params, string $module, string $id, array $fields): array
    {
        return $this->getEntries($params, $module, [$id], $fields)[0] ?? [];
    }

    public function findContactId(Params $params, string $email): ?string
    {
        $email = trim($email);
        $res   = $this->call($params, 'search_by_module', [
            'session'             => $this->login($params),
            'search_string'       => $email,
            'modules'             => ['Contacts'],
            'offset'              => 0,
            'max_results'         => 5,
            'assigned_user_id'    => '',
            'select_fields'       => ['id', 'email1'],
            'unified_search_only' => false,
            'favorites'           => false,
        ]);

        foreach ($res['entry_list'] ?? [] as $block) {
            foreach ($block['records'] ?? [] as $rec) {
                $id = $rec['id']['value'] ?? '';
                if ($id !== '' && strcasecmp((string) ($rec['email1']['value'] ?? ''), $email) === 0) {
                    return (string) $id;
                }
            }
        }

        return null;
    }

    /** @return array<string,array> Levels keyed by id, cheapest first */
    public function getLevels(Params $params, bool $activeOnly = true): array
    {
        return $this->cachedPublic($params, 'levels', [$activeOnly], function () use ($params, $activeOnly): array {
            return $this->loadLevels($params, $activeOnly);
        });
    }

    private function loadLevels(Params $params, bool $activeOnly = true): array
    {
        $levels = [];
        $query  = $activeOnly ? "fr_membership_levels.level_status = 'Active'" : '';
        $activeFilter = $activeOnly
            ? static fn(array $row): bool => (string) ($row['level_status'] ?? '') === 'Active'
            : null;
        foreach ($this->entryList($params, 'fr_MembershipLevels', $query, ['id', 'name', 'level_code', 'dues_amount', 'duration_months', 'description', 'level_status'], $activeFilter) as $row) {
            $levels[$row['id']] = $row;
        }
        uasort($levels, static fn($a, $b) => (float) ($a['dues_amount'] ?? 0) <=> (float) ($b['dues_amount'] ?? 0));

        return $levels;
    }

    public function getMemberships(Params $params, string $contactId): array
    {
        $cid  = self::cleanId($contactId);
        $rows = $this->entryList(
            $params,
            'fr_Memberships',
            "fr_memberships.contact_id = '" . $cid . "'",
            ['id', 'name', 'level_id', 'contact_id', 'start_date', 'expiration_date', 'membership_status'],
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
    public function getDonations(Params $params, string $contactId): array
    {
        $cid  = self::cleanId($contactId);
        $rows = $this->entryList(
            $params,
            'fr_Donations',
            "fr_donations.contact_id = '" . $cid . "'",
            ['id', 'name', 'amount', 'tax_deductible_amount', 'currency_id', 'date_received', 'date_entered', 'status', 'payment_method', 'gift_type', 'fund_id', 'contact_id'],
            static fn(array $row): bool => self::cleanId((string) ($row['contact_id'] ?? '')) === $cid
        );
        usort($rows, static function ($a, $b) {
            return strcmp((string) ($b['date_received'] ?: ($b['date_entered'] ?? '')), (string) ($a['date_received'] ?: ($a['date_entered'] ?? '')));
        });

        $fundIds = [];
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
    private function getFundNames(Params $params, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $names  = [];
        foreach ($this->getEntries($params, 'fr_Funds', $ids, ['id', 'name']) as $row) {
            $names[(string) ($row['id'] ?? '')] = (string) ($row['name'] ?? '');
        }

        return $names;
    }

    private function setMembershipStatus(Params $params, string $membershipId, string $status, string $transactionId = '', string $description = ''): void
    {
        $fields = [
            ['name' => 'id', 'value' => $membershipId],
            ['name' => 'membership_status', 'value' => $status],
        ];
        if ($transactionId !== '') {
            $fields[] = ['name' => 'transaction_id', 'value' => $transactionId];
        }
        if ($description !== '') {
            $fields[] = ['name' => 'description', 'value' => $description];
        }
        $response = $this->call($params, 'set_entry', [
            'session'         => $this->login($params),
            'module_name'     => 'fr_Memberships',
            'name_value_list' => $fields,
        ]);
        if (empty($response['id'])) {
            throw new \RuntimeException(__('SuiteCRM failed to record the membership.', 'crmfund-donate'));
        }
    }

    /**
     * Creates a Pending membership, then takes payment.
     * Amount and dates are always derived server-side from the level and the contact's current memberships.
     * $urls: callable(string $membershipId, string $kind): string ('return'|'cancel').
     */
    public function purchaseMembership(Params $params, array $member, string $levelId, string $token, callable $urls): array
    {
        $levelId = self::cleanId($levelId);
        $levels  = $this->getLevels($params);
        if (!isset($levels[$levelId])) {
            throw new \RuntimeException(__('Please choose an available membership level.', 'crmfund-donate'));
        }

        $driver = (string) $params->get('payment_gateway', 'none');
        if ($driver === 'stripe' && $token === '') {
            throw new \RuntimeException(__('Please enter valid credit card details.', 'crmfund-donate'));
        }

        $level  = $levels[$levelId];
        $amount = round((float) $level['dues_amount'], 2);
        $months = max(1, (int) $level['duration_months']);

        $contactId = $this->findOrCreateDonor($params, $member['first_name'], $member['last_name'], $member['email']);

        $today = gmdate('Y-m-d');
        $start = $today;
        foreach ($this->getMemberships($params, $contactId) as $existing) {
            if (($existing['membership_status'] ?? '') === 'Active' && ($existing['level_id'] ?? '') === $levelId
                && ($existing['expiration_date'] ?? '') >= $today && $existing['expiration_date'] > $start) {
                $start = $existing['expiration_date'];
            }
        }
        $expires = (new \DateTime($start))->modify('+' . $months . ' months')->format('Y-m-d');

        $memberName = $member['first_name'] . ' ' . $member['last_name'];
        $title      = $level['name'] . ' Membership - ' . $memberName;
        $currency   = (string) $params->get('currency', 'USD');

        $membership = $this->call($params, 'set_entry', [
            'session'         => $this->login($params),
            'module_name'     => 'fr_Memberships',
            'name_value_list' => [
                ['name' => 'name', 'value' => $title],
                ['name' => 'contact_id', 'value' => $contactId],
                ['name' => 'level_id', 'value' => $levelId],
                ['name' => 'start_date', 'value' => $start],
                ['name' => 'expiration_date', 'value' => $expires],
                ['name' => 'membership_status', 'value' => 'Pending'],
                ['name' => 'payment_method', 'value' => 'Credit Card'],
                ['name' => 'amount', 'value' => $amount],
                ['name' => 'payment_currency', 'value' => $currency],
                ['name' => 'payment_gateway', 'value' => $driver],
            ],
        ]);
        if (empty($membership['id'])) {
            throw new \RuntimeException(__('SuiteCRM failed to record the membership.', 'crmfund-donate'));
        }
        $membershipId = (string) $membership['id'];

        $result = [
            'id'              => $membershipId,
            'member'          => $memberName,
            'level_name'      => $level['name'],
            'amount'          => $amount,
            'start_date'      => $start,
            'expiration_date' => $expires,
            'status'          => 'Pending',
            'redirect_url'    => '',
        ];

        if ($driver === 'none') {
            return $result;
        }

        $pay = (new PaymentGatewayService())->purchase($params, [
            'amount'               => $amount,
            'currency'             => $currency,
            'description'          => $title,
            'reference_id'         => $membershipId,
            'payment_method_token' => $token,
            'return_url'           => $urls($membershipId, 'return'),
            'cancel_url'           => $urls($membershipId, 'cancel'),
        ]);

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

        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
        throw new \RuntimeException(sprintf(__('Payment failed: %s', 'crmfund-donate'), $pay->message));
    }

    public function cancelMembershipPurchase(Params $params, string $membershipId): void
    {
        $this->setMembershipStatus($params, self::cleanId($membershipId), 'Cancelled');
    }

    public function completeMembershipRedirect(Params $params, string $membershipId, string $memberName): array
    {
        $membershipId = self::cleanId($membershipId);
        $membership = $this->getEntry($params, 'fr_Memberships', $membershipId, ['id', 'level_id', 'membership_status', 'start_date', 'expiration_date', 'amount', 'payment_currency', 'payment_gateway']);
        if (!$membership || ($membership['membership_status'] ?? '') !== 'Pending') {
            throw new \RuntimeException(__('This membership payment has already been processed.', 'crmfund-donate'));
        }

        if (!isset($membership['amount']) || !is_numeric($membership['amount'])
            || empty($membership['payment_currency']) || empty($membership['payment_gateway'])
            || $membership['payment_gateway'] !== (string) $params->get('payment_gateway', 'none')) {
            throw new \RuntimeException(__('Membership payment details are missing or the configured gateway has changed. Contact the site administrator.', 'crmfund-donate'));
        }
        $amount = (float) $membership['amount'];
        $levels = $this->getLevels($params, false);

        $pay = (new PaymentGatewayService())->completePurchase($params, [
            'amount'       => $amount,
            'currency'     => $membership['payment_currency'],
            'reference_id' => $membershipId,
        ]);

        if ($pay->isSuccessful) {
            $this->setMembershipStatus($params, $membershipId, 'Active', $pay->transactionReference);

            return [
                'id'              => $membershipId,
                'member'          => $memberName,
                'level_name'      => $levels[$membership['level_id']]['name'] ?? '',
                'amount'          => $amount,
                'start_date'      => $membership['start_date'],
                'expiration_date' => $membership['expiration_date'],
                'status'          => 'Active',
            ];
        }

        $this->setMembershipStatus($params, $membershipId, 'Cancelled', $pay->transactionReference, 'Redirect payment failed: ' . $pay->message);

        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
        throw new \RuntimeException(sprintf(__('Payment could not be completed: %s', 'crmfund-donate'), $pay->message));
    }
}
