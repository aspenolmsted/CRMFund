<?php

namespace Joomla\Registry {
    class Registry
    {
        private $values;

        public function __construct(array $values)
        {
            $this->values = $values;
        }

        public function get($name, $default = null)
        {
            return $this->values[$name] ?? $default;
        }
    }
}

namespace Joomla\CMS\Http {
    class HttpFactory
    {
        public static $writes = [];
        public static $renewal = false;

        public function getHttp()
        {
            return $this;
        }

        public function post($url, $request)
        {
            $data = json_decode($request['rest_data'], true);
            if ($request['method'] === 'login') {
                $response = ['id' => 'session'];
            } elseif ($request['method'] === 'search_by_module') {
                $response = ['entry_list' => [['records' => [[
                    'id' => ['value' => 'contact-id'],
                    'email1' => ['value' => 'member@example.test'],
                ]]]]];
            } elseif ($request['method'] === 'get_entry_list') {
                $entries = [];
                if ($data['module_name'] === 'fr_MembershipLevels') {
                    $entries[] = [
                        'id' => 'level-id',
                        'name_value_list' => [
                            'name' => ['value' => 'Standard'],
                            'dues_amount' => ['value' => '25'],
                            'duration_months' => ['value' => '12'],
                        ],
                    ];
                } elseif (self::$renewal) {
                    $entries[] = [
                        'id' => 'existing-id',
                        'name_value_list' => [
                            'level_id' => ['value' => 'level-id'],
                            'membership_status' => ['value' => 'Active'],
                            'expiration_date' => ['value' => date('Y-m-d', strtotime('+1 month'))],
                        ],
                    ];
                }
                $response = ['entry_list' => $entries];
            } elseif ($request['method'] === 'set_entry') {
                self::$writes[] = $data;
                $response = ['id' => $data['module_name'] . '-id'];
            } else {
                throw new \RuntimeException('Unexpected SuiteCRM method: ' . $request['method']);
            }

            return (object) ['code' => 200, 'body' => json_encode($response)];
        }
    }
}

namespace Joomla\CMS\Language {
    class Text
    {
        public static function _($key, ...$args)
        {
            return (string) $key;
        }

        public static function sprintf($key, ...$args)
        {
            return (string) $key;
        }
    }
}

namespace Joomla\CMS\Uri {
    class Uri
    {
        public static function getInstance()
        {
            return new self();
        }

        public function toString($parts = [])
        {
            return 'https://example.test/';
        }
    }
}

namespace Alliance\Library\CrmPayments {
    class PaymentGatewayService
    {
        public function purchase($params, $data)
        {
            return (object) ['isSuccessful' => true, 'transactionReference' => 'test-reference'];
        }
    }
}

namespace {
    use Alliance\Module\CrmfundDonate\Site\Helper\CrmFundHelper;
    use Joomla\CMS\Http\HttpFactory;
    use Joomla\Registry\Registry;

    define('_JEXEC', 1);
    require __DIR__ . '/../joomla/mod_crmfund_donate/src/Helper/CrmFundHelper.php';

    function checkCreatedPaymentMethod($module, $expectedCount)
    {
        $created = array_filter(HttpFactory::$writes, static function ($write) use ($module) {
            if ($write['module_name'] !== $module) {
                return false;
            }
            return !in_array('id', array_column($write['name_value_list'], 'name'), true);
        });
        if (count($created) !== $expectedCount) {
            throw new \RuntimeException("Expected $expectedCount new $module records");
        }
        foreach ($created as $write) {
            $fields = array_column($write['name_value_list'], 'value', 'name');
            if (($fields['payment_method'] ?? null) !== 'Credit Card') {
                throw new \RuntimeException("$module must be created with Credit Card payment method");
            }
        }
    }

    $member = ['first_name' => 'Test', 'last_name' => 'Member', 'email' => 'member@example.test'];
    foreach (['none', 'stripe', 'paypal_express'] as $gateway) {
        $params = new Registry(['suitecrm_url' => 'https://example.test', 'payment_gateway' => $gateway]);
        $helper = new CrmFundHelper();

        HttpFactory::$writes = [];
        $helper->submitDonation($params, $member + ['amount' => 25, 'payment_method_token' => 'token'], 1);
        checkCreatedPaymentMethod('fr_Donations', 1);

        foreach ([false, true] as $renewal) {
            HttpFactory::$renewal = $renewal;
            HttpFactory::$writes = [];
            $helper->purchaseMembership($params, $member, 'level-id', 'token', 1);
            checkCreatedPaymentMethod('fr_Donations', 0);
            checkCreatedPaymentMethod('fr_Memberships', 1);
        }
    }

    echo "Joomla payment method tests passed.\n";
}
