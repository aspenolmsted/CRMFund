<?php

namespace Alliance\CrmFund;

use Alliance\Library\CrmPayments\PaymentGatewayService;

defined('ABSPATH') || exit;

class CrmFundClient
{
    private const DONATION_MODULE = 'fr_Donations';

    private ?string $sessionId = null;

    private function call(Params $params, string $method, array $restData): array
    {
        $rawUrl  = trim((string) $params->get('suitecrm_url', ''));
        $baseUrl = preg_replace('#/(index\.php|service/v4_1/rest\.php)$#i', '', rtrim($rawUrl, '/'));
        if ($baseUrl === '') {
            throw new \RuntimeException('SuiteCRM URL is not configured in CRMFund Donate settings.');
        }

        $endpoint = $baseUrl . '/service/v4_1/rest.php';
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
            throw new \RuntimeException('SuiteCRM request failed: ' . $response->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            throw new \RuntimeException('SuiteCRM API HTTP error ' . $code . ' at ' . $endpoint);
        }

        $decoded = json_decode((string) wp_remote_retrieve_body($response), true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Invalid JSON response from SuiteCRM.');
        }

        if (isset($decoded['name'], $decoded['number']) && !isset($decoded['id']) && !isset($decoded['entry_list'])) {
            $mod = isset($restData['module_name']) ? ' [' . $restData['module_name'] . ']' : '';
            throw new \RuntimeException('SuiteCRM API error' . $mod . ': ' . ($decoded['description'] ?? $decoded['name']));
        }

        return $decoded;
    }

    private function login(Params $params): string
    {
        if ($this->sessionId !== null) {
            return $this->sessionId;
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

        return $this->sessionId = (string) $res['id'];
    }

    public static function cleanId(string $id): string
    {
        return preg_replace('/[^a-zA-Z0-9\-]/', '', $id);
    }

    public function fundName(Params $params): string
    {
        $name = trim((string) $params->get('fund_display_name', ''));

        return $name !== '' ? $name : 'Designated Fund';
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
            throw new \RuntimeException('Please select or enter a valid donation amount.');
        }

        $first = trim((string) ($payload['first_name'] ?? ''));
        $last  = trim((string) ($payload['last_name'] ?? ''));
        $email = trim((string) ($payload['email'] ?? ''));
        if ($first === '' || $last === '' || !is_email($email)) {
            throw new \RuntimeException('Please enter your first name, last name, and a valid email address.');
        }

        $driver = (string) $params->get('payment_gateway', 'none');
        $token  = trim((string) ($payload['payment_method_token'] ?? ''));
        if ($driver === 'stripe' && $token === '') {
            throw new \RuntimeException('Please enter valid credit card details.');
        }

        $fundName = $this->fundName($params);
        $fundId   = self::cleanId((string) $params->get('fund_id', ''));
        $contact  = $this->findOrCreateDonor($params, $first, $last, $email, (string) ($payload['phone'] ?? ''));

        $title     = $fundName . ' - ' . $first . ' ' . $last . ' ($' . number_format($amount, 2) . ')';
        $tribute   = trim((string) ($payload['tribute'] ?? ''));
        $recurring = !empty($payload['is_recurring']);
        $freq      = $recurring ? 'Monthly Recurring' : 'One-Time';
        $baseDesc  = 'Frequency: ' . $freq . ($tribute !== '' ? "\nTribute/Note: " . $tribute : '');
        $donor     = $first . ' ' . $last;

        $fields = [
            ['name' => 'name', 'value' => $title],
            ['name' => 'amount', 'value' => $amount],
            ['name' => 'donation_date', 'value' => gmdate('Y-m-d')],
            ['name' => 'contact_id', 'value' => $contact],
            ['name' => 'status', 'value' => $driver === 'none' ? 'Completed' : 'Pending'],
            ['name' => 'is_recurring', 'value' => $recurring ? 1 : 0],
            ['name' => 'tribute', 'value' => $tribute],
            ['name' => 'description', 'value' => $baseDesc],
        ];
        if ($fundId !== '') {
            $fields[] = ['name' => 'fund_id', 'value' => $fundId];
        }

        $res = $this->call($params, 'set_entry', [
            'session'         => $this->login($params),
            'module_name'     => self::DONATION_MODULE,
            'name_value_list' => $fields,
        ]);
        if (empty($res['id'])) {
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

        throw new \RuntimeException('Payment failed: ' . $pay->message);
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

        throw new \RuntimeException('Payment could not be completed: ' . $pay->message);
    }
}
