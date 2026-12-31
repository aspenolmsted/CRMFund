<?php

namespace TestSupport {
    class Crm
    {
        public static $writes = [];
        public static $memberships = [];
        public static $renewal = false;

        public static function request($method, $data)
        {
            if ($method === 'login') {
                return ['id' => 'session'];
            }
            if ($method === 'search_by_module') {
                return ['entry_list' => [['records' => [[
                    'id' => ['value' => 'contact-id'],
                    'email1' => ['value' => 'member@example.test'],
                ]]]]];
            }
            if ($method === 'set_entry') {
                self::$writes[] = $data;
                $fields = array_column($data['name_value_list'], 'value', 'name');
                $id = $fields['id'] ?? 'membership-id';
                if ($data['module_name'] === 'fr_Memberships') {
                    self::$memberships[$id] = array_merge(self::$memberships[$id] ?? [], $fields, ['id' => $id]);
                }
                return ['id' => $id];
            }
            if ($method === 'get_entry_list') {
                $rows = [];
                if ($data['module_name'] === 'fr_MembershipLevels') {
                    $rows[] = ['id' => 'level-id', 'name' => 'Standard', 'dues_amount' => '25', 'duration_months' => '12'];
                } elseif ($data['module_name'] === 'fr_Memberships') {
                    if (strpos($data['query'], '.id =') !== false) {
                        $rows = array_values(self::$memberships);
                    } elseif (self::$renewal) {
                        $rows[] = ['id' => 'old-id', 'level_id' => 'level-id', 'membership_status' => 'Active', 'expiration_date' => date('Y-m-d', strtotime('+1 month'))];
                    }
                }
                return ['entry_list' => array_map(static function ($row) {
                    $values = [];
                    foreach ($row as $name => $value) {
                        $values[$name] = ['name' => $name, 'value' => $value];
                    }
                    return ['id' => $row['id'], 'name_value_list' => $values];
                }, $rows)];
            }
            if ($method === 'get_entries') {
                $rows = [];
                if ($data['module_name'] === 'fr_Memberships') {
                    foreach ((array) ($data['ids'] ?? []) as $want) {
                        if (isset(self::$memberships[$want])) {
                            $rows[] = self::$memberships[$want];
                        }
                    }
                }
                return ['entry_list' => array_map(static function ($row) {
                    $values = [];
                    foreach ($row as $name => $value) {
                        $values[$name] = ['name' => $name, 'value' => $value];
                    }
                    return ['id' => $row['id'], 'name_value_list' => $values];
                }, $rows)];
            }
            throw new \RuntimeException('Unexpected method: ' . $method);
        }
    }

    function check($condition, $message)
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }
}

namespace Joomla\Registry {
    class Registry
    {
        private $data;
        public function __construct($data) { $this->data = $data; }
        public function get($key, $default = null) { return $this->data[$key] ?? $default; }
    }
}

namespace Joomla\CMS\Http {
    class HttpFactory
    {
        public function getHttp() { return $this; }
        public function post($url, $request)
        {
            return (object) ['code' => 200, 'body' => json_encode(\TestSupport\Crm::request($request['method'], json_decode($request['rest_data'], true)))];
        }
    }
}

namespace Joomla\CMS\Language {
    class Text
    {
        public static function _($message) { return $message; }
        public static function sprintf($message, ...$args) { return $message . ': ' . implode(', ', $args); }
    }
}

namespace Joomla\CMS\Uri {
    class Uri
    {
        public static function getInstance() { return new self(); }
        public function toString($parts = []) { return 'https://example.test/'; }
    }
}

namespace Alliance\Library\CrmPayments {
    class PaymentGatewayService
    {
        public static $mode = 'success';
        public static $purchase;
        public static $completion;

        public function purchase($params, $data)
        {
            self::$purchase = $data;
            return self::result();
        }

        public function completePurchase($params, $data)
        {
            self::$completion = $data;
            return self::result();
        }

        private static function result()
        {
            return (object) [
                'isSuccessful' => self::$mode === 'success',
                'isRedirect' => self::$mode === 'redirect',
                'redirectUrl' => self::$mode === 'redirect' ? 'https://gateway.test/' : '',
                'transactionReference' => 'gateway-reference',
                'message' => 'declined',
            ];
        }
    }
}

namespace {
    use Alliance\CrmFund\CrmFundClient;
    use Alliance\CrmFund\Params;
    use Alliance\Library\CrmPayments\PaymentGatewayService;
    use Alliance\Module\CrmfundDonate\Site\Helper\CrmFundHelper;
    use Joomla\Registry\Registry;
    use TestSupport\Crm;
    use function TestSupport\check;

    define('_JEXEC', 1);
    define('ABSPATH', __DIR__);
    function __($text, $domain = '') { return $text; }
    function wp_json_encode($value) { return json_encode($value); }
    function is_wp_error($value) { return false; }
    function wp_remote_post($url, $options)
    {
        $request = $options['body'];
        return ['code' => 200, 'body' => json_encode(Crm::request($request['method'], json_decode($request['rest_data'], true)))];
    }
    function wp_remote_retrieve_response_code($response) { return $response['code']; }
    function wp_remote_retrieve_body($response) { return $response['body']; }

    require __DIR__ . '/../joomla/mod_crmfund_donate/src/Helper/CrmFundHelper.php';
    require __DIR__ . '/../wordpress/crmfund-donate/includes/Params.php';
    require __DIR__ . '/../wordpress/crmfund-donate/includes/CrmFundClient.php';

    $member = ['first_name' => 'Test', 'last_name' => 'Member', 'email' => 'member@example.test'];
    foreach (['joomla', 'wordpress'] as $platform) {
        foreach (['none', 'success', 'redirect', 'failure'] as $mode) {
            foreach ([false, true] as $renewal) {
                Crm::$writes = Crm::$memberships = [];
                Crm::$renewal = $renewal;
                PaymentGatewayService::$mode = $mode;
                PaymentGatewayService::$purchase = PaymentGatewayService::$completion = null;
                $settings = ['suitecrm_url' => 'https://example.test', 'payment_gateway' => $mode === 'none' ? 'none' : 'paypal_express', 'currency' => 'EUR'];
                $params = $platform === 'joomla' ? new Registry($settings) : new Params($settings);
                $client = $platform === 'joomla' ? new CrmFundHelper() : new CrmFundClient();
                try {
                    $result = $platform === 'joomla'
                        ? $client->purchaseMembership($params, $member, 'level-id', 'token', 1)
                        : $client->purchaseMembership($params, $member, 'level-id', 'token', static fn($id, $kind) => "https://example.test/$id/$kind");
                    check($mode !== 'failure', "$platform must report payment failure");
                } catch (\RuntimeException $e) {
                    if ($mode !== 'failure' || strpos($e->getMessage(), 'declined') === false) {
                        throw $e;
                    }
                }
                check(count(array_filter(Crm::$writes, static fn($write) => $write['module_name'] === 'fr_Donations')) === 0, "$platform must not create or update donations");
                $membership = Crm::$memberships['membership-id'];
                check((float) $membership['amount'] === 25.0 && $membership['payment_currency'] === 'EUR', "$platform must save the payment amount and currency");
                check($membership['payment_gateway'] === $settings['payment_gateway'], "$platform must save the gateway");
                check(!isset($membership['donation_id']), "$platform must not link a donation");
                $expectedStart = $renewal ? date('Y-m-d', strtotime('+1 month')) : date('Y-m-d');
                check($membership['start_date'] === $expectedStart, "$platform renewal start date");
                $expectedStatus = $mode === 'success' ? 'Active' : ($mode === 'failure' ? 'Cancelled' : 'Pending');
                check($membership['membership_status'] === $expectedStatus, "$platform $mode status");
                if ($mode !== 'none') {
                    check(PaymentGatewayService::$purchase['reference_id'] === 'membership-id', "$platform gateway reference");
                }
                if ($mode === 'success' || $mode === 'failure') {
                    check($membership['transaction_id'] === 'gateway-reference', "$platform transaction reference");
                }
                if ($mode === 'redirect') {
                    check(!empty($result['redirect_url']), "$platform redirect URL");
                    PaymentGatewayService::$mode = 'success';
                    $result = $platform === 'joomla'
                        ? $client->completeMembershipRedirect($params, 'membership-id', 'contact-id', 'Test Member')
                        : $client->completeMembershipRedirect($params, 'membership-id', 'Test Member');
                    check($result['status'] === 'Active', "$platform redirect activation");
                    check(PaymentGatewayService::$completion['amount'] === 25.0 && PaymentGatewayService::$completion['currency'] === 'EUR'
                        && PaymentGatewayService::$completion['reference_id'] === 'membership-id', "$platform redirect payment details");
                    check(Crm::$memberships['membership-id']['transaction_id'] === 'gateway-reference', "$platform redirect reference");
                    check(count(array_filter(Crm::$writes, static fn($write) => $write['module_name'] === 'fr_Donations')) === 0, "$platform redirect must not update donations");
                    try {
                        $platform === 'joomla'
                            ? $client->completeMembershipRedirect($params, 'membership-id', 'contact-id', 'Test Member')
                            : $client->completeMembershipRedirect($params, 'membership-id', 'Test Member');
                        throw new \RuntimeException("$platform accepted a repeated callback");
                    } catch (\RuntimeException $e) {
                        check(strpos($e->getMessage(), 'repeated callback') === false, $e->getMessage());
                    }
                }
            }
        }
        Crm::$memberships['membership-id']['membership_status'] = 'Pending';
        Crm::$memberships['membership-id']['amount'] = '';
        PaymentGatewayService::$completion = null;
        try {
            $platform === 'joomla'
                ? $client->completeMembershipRedirect($params, 'membership-id', 'contact-id', 'Test Member')
                : $client->completeMembershipRedirect($params, 'membership-id', 'Test Member');
            throw new \RuntimeException("$platform accepted missing payment details");
        } catch (\RuntimeException $e) {
            check(strpos($e->getMessage(), 'accepted missing') === false, $e->getMessage());
        }
        check(PaymentGatewayService::$completion === null, "$platform must reject missing details before capture");
        Crm::$memberships['membership-id']['amount'] = 25;
        Crm::$memberships['membership-id']['payment_gateway'] = 'stripe';
        try {
            $platform === 'joomla'
                ? $client->completeMembershipRedirect($params, 'membership-id', 'contact-id', 'Test Member')
                : $client->completeMembershipRedirect($params, 'membership-id', 'Test Member');
            throw new \RuntimeException("$platform accepted a different gateway");
        } catch (\RuntimeException $e) {
            check(strpos($e->getMessage(), 'accepted a different') === false, $e->getMessage());
        }
        check(PaymentGatewayService::$completion === null, "$platform must reject a changed gateway before capture");
        $platform === 'joomla'
            ? $client->cancelMembershipPurchase($params, 'membership-id', 'contact-id')
            : $client->cancelMembershipPurchase($params, 'membership-id');
        check(Crm::$memberships['membership-id']['membership_status'] === 'Cancelled', "$platform cancellation");
    }
    echo "Membership transaction tests passed.\n";
}
