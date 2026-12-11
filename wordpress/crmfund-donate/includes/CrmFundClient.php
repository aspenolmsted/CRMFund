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
            throw new \RuntimeException(__('SuiteCRM URL is not configured in CRMFund settings.', 'crmfund-donate'));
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
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
            throw new \RuntimeException('SuiteCRM request failed: ' . $response->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
            throw new \RuntimeException('SuiteCRM API HTTP error ' . $code . ' at ' . $endpoint);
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
        $freq      = $recurring ? 'Monthly Recurring' : 'One-Time';
        $baseDesc  = 'Frequency: ' . $freq . ($tribute !== '' ? "\nTribute/Note: " . $tribute : '');
        $donor     = $first . ' ' . $last;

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

    private function entryList(Params $params, string $module, string $query, array $fields): array
    {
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

    private function getEntry(Params $params, string $module, string $id, array $fields): array
    {
        return $this->entryList($params, $module, strtolower($module) . ".id = '" . self::cleanId($id) . "'", $fields)[0] ?? [];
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
        $levels = [];
        $query  = $activeOnly ? "fr_membership_levels.level_status = 'Active'" : '';
        foreach ($this->entryList($params, 'fr_MembershipLevels', $query, ['id', 'name', 'level_code', 'dues_amount', 'duration_months', 'description', 'level_status']) as $row) {
            $levels[$row['id']] = $row;
        }
        uasort($levels, static fn($a, $b) => (float) ($a['dues_amount'] ?? 0) <=> (float) ($b['dues_amount'] ?? 0));

        return $levels;
    }

    public function getMemberships(Params $params, string $contactId): array
    {
        $rows = $this->entryList(
            $params,
            'fr_Memberships',
            "fr_memberships.contact_id = '" . self::cleanId($contactId) . "'",
            ['id', 'name', 'level_id', 'start_date', 'expiration_date', 'membership_status']
        );
        usort($rows, static fn($a, $b) => strcmp((string) ($b['expiration_date'] ?? ''), (string) ($a['expiration_date'] ?? '')));

        return $rows;
    }

    private function setMembershipStatus(Params $params, string $membershipId, string $status): void
    {
        $this->call($params, 'set_entry', [
            'session'         => $this->login($params),
            'module_name'     => 'fr_Memberships',
            'name_value_list' => [
                ['name' => 'id', 'value' => $membershipId],
                ['name' => 'membership_status', 'value' => $status],
            ],
        ]);
    }

    /**
     * Creates a Pending dues donation and membership, then takes payment.
     * Amount and dates are always derived server-side from the level and the contact's current memberships.
     * $urls: callable(string $membershipId, string $donationId, string $kind): string ('return'|'cancel').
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
        $fundId     = self::cleanId((string) $params->get('fund_id', ''));

        $donationFields = [
            ['name' => 'name', 'value' => $title . ' dues'],
            ['name' => 'amount', 'value' => $amount],
            ['name' => 'date_received', 'value' => $today],
            ['name' => 'contact_id', 'value' => $contactId],
            ['name' => 'status', 'value' => 'Pending'],
            ['name' => 'gift_type', 'value' => 'Membership Dues'],
            ['name' => 'description', 'value' => 'Membership dues: ' . $level['name'] . ' (' . $start . ' to ' . $expires . ')'],
        ];
        if ($fundId !== '') {
            $donationFields[] = ['name' => 'fund_id', 'value' => $fundId];
        }

        $donation = $this->call($params, 'set_entry', [
            'session'         => $this->login($params),
            'module_name'     => self::DONATION_MODULE,
            'name_value_list' => $donationFields,
        ]);
        if (empty($donation['id'])) {
            throw new \RuntimeException(__('SuiteCRM failed to record the dues payment.', 'crmfund-donate'));
        }
        $donationId = (string) $donation['id'];

        $membership = $this->call($params, 'set_entry', [
            'session'         => $this->login($params),
            'module_name'     => 'fr_Memberships',
            'name_value_list' => [
                ['name' => 'name', 'value' => $title],
                ['name' => 'contact_id', 'value' => $contactId],
                ['name' => 'level_id', 'value' => $levelId],
                ['name' => 'donation_id', 'value' => $donationId],
                ['name' => 'start_date', 'value' => $start],
                ['name' => 'expiration_date', 'value' => $expires],
                ['name' => 'membership_status', 'value' => 'Pending'],
            ],
        ]);
        if (empty($membership['id'])) {
            $this->updateStatus($params, $donationId, 'Cancelled', '', 'Membership record could not be created.');
            throw new \RuntimeException(__('SuiteCRM failed to record the membership.', 'crmfund-donate'));
        }
        $membershipId = (string) $membership['id'];

        $result = [
            'id'              => $membershipId,
            'donation_id'     => $donationId,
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
            'currency'             => (string) $params->get('currency', 'USD'),
            'description'          => $title,
            'reference_id'         => $donationId,
            'payment_method_token' => $token,
            'return_url'           => $urls($membershipId, $donationId, 'return'),
            'cancel_url'           => $urls($membershipId, $donationId, 'cancel'),
        ]);

        if ($pay->isSuccessful) {
            $this->updateStatus($params, $donationId, 'Completed', $pay->transactionReference, 'Membership dues | Ref: ' . $pay->transactionReference);
            $this->setMembershipStatus($params, $membershipId, 'Active');
            $result['status'] = 'Active';

            return $result;
        }

        if ($pay->isRedirect && $pay->redirectUrl !== '') {
            $result['redirect_url'] = $pay->redirectUrl;

            return $result;
        }

        $this->updateStatus($params, $donationId, 'Failed', $pay->transactionReference, 'Payment Failed: ' . $pay->message);
        $this->setMembershipStatus($params, $membershipId, 'Cancelled');

        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
        throw new \RuntimeException(sprintf(__('Payment failed: %s', 'crmfund-donate'), $pay->message));
    }

    public function cancelMembershipPurchase(Params $params, string $membershipId, string $donationId): void
    {
        $this->setMembershipStatus($params, self::cleanId($membershipId), 'Cancelled');
        $this->updateStatus($params, self::cleanId($donationId), 'Cancelled', '', 'Member cancelled checkout.');
    }

    public function completeMembershipRedirect(Params $params, string $membershipId, string $donationId, string $memberName): array
    {
        $membershipId = self::cleanId($membershipId);
        $donationId   = self::cleanId($donationId);

        $membership = $this->getEntry($params, 'fr_Memberships', $membershipId, ['id', 'level_id', 'membership_status', 'start_date', 'expiration_date']);
        if (!$membership || ($membership['membership_status'] ?? '') !== 'Pending') {
            throw new \RuntimeException(__('This membership payment has already been processed.', 'crmfund-donate'));
        }

        $amount = (float) ($this->getEntry($params, self::DONATION_MODULE, $donationId, ['id', 'amount'])['amount'] ?? 0);
        $levels = $this->getLevels($params, false);

        $pay = (new PaymentGatewayService())->completePurchase($params, [
            'amount'       => $amount,
            'currency'     => (string) $params->get('currency', 'USD'),
            'reference_id' => $donationId,
        ]);

        if ($pay->isSuccessful) {
            $this->updateStatus($params, $donationId, 'Completed', $pay->transactionReference, 'Membership dues via redirect gateway | Ref: ' . $pay->transactionReference);
            $this->setMembershipStatus($params, $membershipId, 'Active');

            return [
                'id'              => $membershipId,
                'donation_id'     => $donationId,
                'member'          => $memberName,
                'level_name'      => $levels[$membership['level_id']]['name'] ?? '',
                'amount'          => $amount,
                'start_date'      => $membership['start_date'],
                'expiration_date' => $membership['expiration_date'],
                'status'          => 'Active',
            ];
        }

        $this->updateStatus($params, $donationId, 'Failed', $pay->transactionReference, 'Redirect payment failed: ' . $pay->message);
        $this->setMembershipStatus($params, $membershipId, 'Cancelled');

        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The handler escapes exception messages when displaying them.
        throw new \RuntimeException(sprintf(__('Payment could not be completed: %s', 'crmfund-donate'), $pay->message));
    }
}
