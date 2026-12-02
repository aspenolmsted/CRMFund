<?php

namespace Alliance\CrmFund;

defined('ABSPATH') || exit;

class Plugin
{
    private const OPTION = 'crmfund_donate_settings';

    private const SECRETS = ['suitecrm_password', 'stripe_secret_key', 'paypal_password', 'paypal_signature'];

    public static function init(): void
    {
        add_shortcode('crmfund_donate', [self::class, 'shortcode']);
        add_action('admin_menu', [self::class, 'adminMenu']);
        add_action('admin_init', [self::class, 'registerSettings']);
        add_filter('plugin_action_links_' . plugin_basename(CRMFUND_DONATE_PATH . 'crmfund-donate.php'), [self::class, 'actionLinks']);
        add_action('admin_notices', [self::class, 'dependencyNotice']);
        add_action('admin_post_nopriv_crmfund_donate', [self::class, 'handleSubmit']);
        add_action('admin_post_crmfund_donate', [self::class, 'handleSubmit']);
        add_action('admin_post_nopriv_crmfund_cb', [self::class, 'handleCallback']);
        add_action('admin_post_crmfund_cb', [self::class, 'handleCallback']);
    }

    public static function dependencyNotice(): void
    {
        if (!class_exists('Alliance\\Library\\CrmPayments\\PaymentGatewayService') && current_user_can('activate_plugins')) {
            echo '<div class="notice notice-warning"><p>CRMFund Donate needs the <strong>CRM Payments</strong> plugin active to take Stripe or PayPal payments.</p></div>';
        }
    }

    // ---- Settings ----------------------------------------------------------

    private static function fields(): array
    {
        return [
            'suitecrm_url'           => ['SuiteCRM Base URL', 'text'],
            'suitecrm_user'          => ['SuiteCRM API Username', 'text'],
            'suitecrm_password'      => ['SuiteCRM API Password', 'password'],
            'fund_id'                => ['Default Target Fund ID (fr_Funds UUID)', 'text'],
            'fund_display_name'      => ['Default Fund Display Title', 'text'],
            'fund_description'       => ['Default Fund Description', 'text'],
            'preset_amounts'         => ['Preset Amounts (comma-separated)', 'text'],
            'payment_gateway'        => ['Payment Processor', 'select', ['none' => 'None (Offline Pledge Only)', 'stripe' => 'Stripe (PaymentIntents)', 'paypal_express' => 'PayPal Express Checkout']],
            'gateway_test_mode'      => ['Sandbox / Test Mode', 'select', ['1' => 'Yes (Test)', '0' => 'No (Live)']],
            'currency'               => ['Currency Code', 'text'],
            'stripe_publishable_key' => ['Stripe Publishable Key (pk_...)', 'text'],
            'stripe_secret_key'      => ['Stripe Secret Key (sk_...)', 'password'],
            'paypal_username'        => ['PayPal API Username', 'text'],
            'paypal_password'        => ['PayPal API Password', 'password'],
            'paypal_signature'       => ['PayPal API Signature', 'password'],
        ];
    }

    private static function settings(): array
    {
        $saved = get_option(self::OPTION, []);

        return (is_array($saved) ? $saved : []) + [
            'preset_amounts'    => '25,50,100,250,500',
            'payment_gateway'   => 'none',
            'gateway_test_mode' => '1',
            'currency'          => 'USD',
        ];
    }

    public static function adminMenu(): void
    {
        add_menu_page('CRMFund Donate', 'CRMFund Donate', 'manage_options', 'crmfund-donate', [self::class, 'renderSettings'], 'dashicons-heart', 59);
    }

    public static function actionLinks(array $links): array
    {
        array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=crmfund-donate')) . '">Settings</a>');

        return $links;
    }

    public static function registerSettings(): void
    {
        register_setting('crmfund_donate', self::OPTION, ['sanitize_callback' => [self::class, 'sanitize']]);
    }

    public static function sanitize($input): array
    {
        $old = get_option(self::OPTION, []);
        $out = [];
        foreach (self::fields() as $key => $def) {
            $value = isset($input[$key]) ? trim(sanitize_text_field(wp_unslash((string) $input[$key]))) : '';
            if (in_array($key, self::SECRETS, true) && $value === '') {
                $value = (string) ($old[$key] ?? '');
            }
            if ($key === 'suitecrm_url') {
                $value = esc_url_raw($value);
            }
            if ($def[1] === 'select' && !isset($def[2][$value])) {
                $value = (string) array_key_first($def[2]);
            }
            $out[$key] = $value;
        }

        return $out;
    }

    public static function renderSettings(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $values = self::settings();
        echo '<div class="wrap"><h1>CRMFund Donate</h1><p>Place <code>[crmfund_donate]</code> on any page. Optional attributes: <code>fund_id</code>, <code>title</code>, <code>description</code>, <code>presets</code>.</p>';
        echo '<form method="post" action="options.php">';
        settings_fields('crmfund_donate');
        echo '<table class="form-table">';
        foreach (self::fields() as $key => $def) {
            $name = self::OPTION . '[' . $key . ']';
            echo '<tr><th><label for="' . esc_attr($key) . '">' . esc_html($def[0]) . '</label></th><td>';
            if ($def[1] === 'select') {
                echo '<select id="' . esc_attr($key) . '" name="' . esc_attr($name) . '">';
                foreach ($def[2] as $v => $label) {
                    echo '<option value="' . esc_attr((string) $v) . '"' . selected((string) ($values[$key] ?? ''), (string) $v, false) . '>' . esc_html($label) . '</option>';
                }
                echo '</select>';
            } elseif ($def[1] === 'password') {
                $set = !empty($values[$key]);
                echo '<input type="password" class="regular-text" autocomplete="new-password" id="' . esc_attr($key) . '" name="' . esc_attr($name) . '" value="" placeholder="' . ($set ? 'Saved - leave blank to keep' : '') . '">';
            } else {
                echo '<input type="text" class="regular-text" id="' . esc_attr($key) . '" name="' . esc_attr($name) . '" value="' . esc_attr((string) ($values[$key] ?? '')) . '">';
            }
            echo '</td></tr>';
        }
        echo '</table>';
        submit_button();
        echo '</form></div>';
    }

    // ---- Signing / params --------------------------------------------------

    private static function sign(string $data): string
    {
        return hash_hmac('sha256', $data, wp_salt('auth'));
    }

    private static function pack(array $data): array
    {
        $p = base64_encode(wp_json_encode($data));

        return ['p' => $p, 'sig' => self::sign($p)];
    }

    private static function unpack(string $p, string $sig): ?array
    {
        if (!hash_equals(self::sign($p), $sig)) {
            return null;
        }
        $data = json_decode((string) base64_decode($p, true), true);

        return is_array($data) ? $data : null;
    }

    private static function paramsFor(array $overrides): Params
    {
        $merged = self::settings();
        foreach (['fund_id', 'fund_display_name', 'fund_description', 'preset_amounts'] as $key) {
            if (isset($overrides[$key]) && $overrides[$key] !== '') {
                $merged[$key] = $overrides[$key];
            }
        }

        return new Params($merged);
    }

    // ---- Shortcode ---------------------------------------------------------

    public static function shortcode($atts): string
    {
        $atts = shortcode_atts(['fund_id' => '', 'title' => '', 'description' => '', 'presets' => ''], (array) $atts, 'crmfund_donate');

        $overrides = [
            'fund_id'           => CrmFundClient::cleanId((string) $atts['fund_id']),
            'fund_display_name' => (string) $atts['title'],
            'fund_description'  => (string) $atts['description'],
            'preset_amounts'    => (string) $atts['presets'],
        ];

        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }

        $params   = self::paramsFor($overrides);
        $packed   = self::pack(['cfg' => $overrides]);
        $inst     = substr(md5($packed['p']), 0, 8);
        $client   = new CrmFundClient();
        $gateway  = (string) $params->get('payment_gateway', 'none');
        $fundName = $client->fundName($params);
        $fundDesc = trim((string) $params->get('fund_description', ''));
        $stripePk = trim((string) $params->get('stripe_publishable_key', ''));
        $back     = get_permalink() ?: home_url('/');

        $presets = [];
        foreach (explode(',', (string) $params->get('preset_amounts', '25,50,100,250,500')) as $p) {
            if ((float) trim($p) > 0) {
                $presets[] = (float) trim($p);
            }
        }

        $confirmation = null;
        $errorMessage = null;
        $key          = isset($_GET['crmfund_r']) ? preg_replace('/[^a-zA-Z0-9]/', '', wp_unslash((string) $_GET['crmfund_r'])) : '';
        if ($key !== '') {
            $stored = get_transient('crmfund_r_' . $key);
            if (is_array($stored) && ($stored['inst'] ?? '') === $inst) {
                $confirmation = $stored['confirmation'] ?? null;
                $errorMessage = $stored['error'] ?? null;
            }
        }

        $currency = (string) $params->get('currency', 'USD');
        $symbol   = $currency === 'USD' ? '$' : $currency . ' ';

        ob_start();
        include CRMFUND_DONATE_PATH . 'tmpl/form.php';

        return (string) ob_get_clean();
    }

    // ---- Handlers ----------------------------------------------------------

    private static function finish(string $back, string $inst, array $result): void
    {
        $key = wp_generate_password(20, false);
        set_transient('crmfund_r_' . $key, ['inst' => $inst] + $result, 15 * MINUTE_IN_SECONDS);
        $target = add_query_arg('crmfund_r', $key, remove_query_arg('crmfund_r', $back));
        wp_safe_redirect($target, 303);
        exit;
    }

    private static function postBack(): string
    {
        $back = isset($_POST['back']) ? esc_url_raw(wp_unslash((string) $_POST['back'])) : '';

        return wp_validate_redirect($back, home_url('/'));
    }

    public static function handleSubmit(): void
    {
        $back = self::postBack();
        $inst = isset($_POST['inst']) ? preg_replace('/[^a-f0-9]/', '', wp_unslash((string) $_POST['inst'])) : '';

        if (!isset($_POST['_crmfund_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_crmfund_nonce'])), 'crmfund_donate')) {
            self::finish($back, $inst, ['error' => 'Invalid security token. Please refresh and try again.']);
        }

        $cfg = self::unpack((string) wp_unslash($_POST['p'] ?? ''), (string) wp_unslash($_POST['sig'] ?? ''));
        if ($cfg === null) {
            self::finish($back, $inst, ['error' => 'Invalid form configuration. Please refresh and try again.']);
        }

        $overrides = (array) ($cfg['cfg'] ?? []);
        $params    = self::paramsFor($overrides);
        $post      = static fn(string $k): string => sanitize_text_field(wp_unslash((string) ($_POST[$k] ?? '')));

        $amount = (float) $post('custom_amount');
        if ($amount <= 0) {
            $amount = (float) $post('preset_amount');
        }

        $payload = [
            'amount'               => $amount,
            'first_name'           => $post('first_name'),
            'last_name'            => $post('last_name'),
            'email'                => $post('email'),
            'phone'                => $post('phone'),
            'tribute'              => $post('tribute'),
            'is_recurring'         => (int) $post('is_recurring'),
            'payment_method_token' => $post('payment_method_token'),
        ];

        $urls = static function (string $donationId, string $freq, string $donor, float $amt, string $kind) use ($overrides, $back, $inst): string {
            $packed = self::pack(['cfg' => $overrides, 'd' => $donationId, 'a' => $amt, 'n' => $donor, 'f' => $freq, 'b' => $back, 'i' => $inst]);

            return add_query_arg(['action' => 'crmfund_cb', 'cb' => $kind, 'p' => rawurlencode($packed['p']), 'sig' => $packed['sig']], admin_url('admin-post.php'));
        };

        try {
            $result = (new CrmFundClient())->submitDonation($params, $payload, $urls);
        } catch (\Throwable $e) {
            self::finish($back, $inst, ['error' => $e->getMessage()]);
        }

        if (!empty($result['redirect_url'])) {
            wp_redirect($result['redirect_url']);
            exit;
        }

        self::finish($back, $inst, ['confirmation' => $result]);
    }

    public static function handleCallback(): void
    {
        $p    = isset($_GET['p']) ? (string) wp_unslash($_GET['p']) : '';
        $sig  = isset($_GET['sig']) ? (string) wp_unslash($_GET['sig']) : '';
        $data = self::unpack($p, $sig);
        if ($data === null) {
            wp_die('Invalid or expired donation link.', 'CRMFund Donate', ['response' => 400]);
        }

        $back       = wp_validate_redirect((string) ($data['b'] ?? ''), home_url('/'));
        $inst       = (string) ($data['i'] ?? '');
        $donationId = CrmFundClient::cleanId((string) ($data['d'] ?? ''));
        $params     = self::paramsFor((array) ($data['cfg'] ?? []));
        $client     = new CrmFundClient();
        $kind       = isset($_GET['cb']) ? sanitize_key(wp_unslash($_GET['cb'])) : '';
        $doneKey    = 'crmfund_done_' . md5($donationId);

        // Reloading a callback URL must not re-run (and overwrite) a settled donation.
        if ($donationId === '' || get_transient($doneKey) !== false) {
            self::finish($back, $inst, ['error' => 'This donation has already been processed.']);
        }
        set_transient($doneKey, 1, DAY_IN_SECONDS);

        if ($kind === 'cancel') {
            try {
                $client->updateStatus($params, $donationId, 'Cancelled', '', 'Donor cancelled checkout.');
            } catch (\Throwable $e) {
                // Status cleanup is best-effort.
            }
            self::finish($back, $inst, ['error' => 'Donation payment was cancelled.']);
        }

        try {
            $result = $client->completeRedirectDonation($params, $donationId, (float) ($data['a'] ?? 0), (string) ($data['n'] ?? 'Donor'), (string) ($data['f'] ?? 'One-Time'));
        } catch (\Throwable $e) {
            self::finish($back, $inst, ['error' => $e->getMessage()]);
        }

        self::finish($back, $inst, ['confirmation' => $result]);
    }
}
