<?php

namespace Alliance\CrmFund;

defined('ABSPATH') || exit;

class Plugin
{
    private const OPTION = 'crmfund_donate_settings';

    private const SECRETS = ['suitecrm_password', 'stripe_secret_key', 'paypal_password', 'paypal_signature', 'paypal_secret', 'portal_secret'];

    public static function init(): void
    {
        load_plugin_textdomain('crmfund-donate', false, dirname(plugin_basename(CRMFUND_DONATE_PATH . 'crmfund-donate.php')) . '/languages');
        add_shortcode('crmfund_donate', [self::class, 'shortcode']);
        add_action('admin_menu', [self::class, 'adminMenu']);
        add_action('admin_init', [self::class, 'registerSettings']);
        add_filter('plugin_action_links_' . plugin_basename(CRMFUND_DONATE_PATH . 'crmfund-donate.php'), [self::class, 'actionLinks']);
        add_action('admin_notices', [self::class, 'dependencyNotice']);
        add_action('admin_post_nopriv_crmfund_donate', [self::class, 'handleSubmit']);
        add_action('admin_post_crmfund_donate', [self::class, 'handleSubmit']);
        add_action('admin_post_nopriv_crmfund_cb', [self::class, 'handleCallback']);
        add_action('admin_post_crmfund_cb', [self::class, 'handleCallback']);
        add_shortcode('crmfund_memberships', [self::class, 'membershipsShortcode']);
        add_shortcode('crmfund_mygiving', [self::class, 'myGivingShortcode']);
        add_action('admin_post_crmfund_membership', [self::class, 'handleMembershipSubmit']);
        add_action('admin_post_crmfund_mcb', [self::class, 'handleMembershipCallback']);
        add_action('admin_post_nopriv_crmfund_mcb', [self::class, 'handleMembershipCallback']);
        add_action('admin_post_crmfund_sub_auth', [self::class, 'handleSubscriptionAuth']);
        add_action('admin_post_nopriv_crmfund_sub_auth', [self::class, 'handleSubscriptionAuth']);
        add_action('admin_post_crmfund_sub_done', [self::class, 'handleSubscriptionDone']);
        add_action('admin_post_nopriv_crmfund_sub_done', [self::class, 'handleSubscriptionDone']);
        add_action('admin_post_crmfund_recurring', [self::class, 'handleRecurringAction']);
    }

    public static function dependencyNotice(): void
    {
        if (!class_exists('Alliance\\Library\\CrmPayments\\PaymentGatewayService') && current_user_can('activate_plugins')) {
            echo '<div class="notice notice-warning"><p>' . wp_kses(
                __('CRMFund needs the <strong>CRM Payments</strong> plugin active to take Stripe or PayPal payments.', 'crmfund-donate'),
                ['strong' => []]
            ) . '</p></div>';
        }
    }

    // ---- Settings ----------------------------------------------------------

    private static function fields(): array
    {
        return [
            'suitecrm_url'           => [__('SuiteCRM Base URL', 'crmfund-donate'), 'text'],
            'suitecrm_user'          => [__('SuiteCRM API Username', 'crmfund-donate'), 'text'],
            'suitecrm_password'      => [__('SuiteCRM API Password', 'crmfund-donate'), 'password'],
            'fund_id'                => [__('Default Target Fund ID (fr_Funds UUID)', 'crmfund-donate'), 'text'],
            'fund_display_name'      => [__('Default Fund Display Title', 'crmfund-donate'), 'text'],
            'fund_description'       => [__('Default Fund Description', 'crmfund-donate'), 'text'],
            'preset_amounts'         => [__('Preset Amounts (comma-separated)', 'crmfund-donate'), 'text'],
            'payment_gateway'        => [__('Payment Processor', 'crmfund-donate'), 'select', ['none' => __('None (Offline Pledge Only)', 'crmfund-donate'), 'stripe' => __('Stripe (PaymentIntents)', 'crmfund-donate'), 'paypal_express' => __('PayPal Express Checkout', 'crmfund-donate')]],
            'gateway_test_mode'      => [__('Sandbox / Test Mode', 'crmfund-donate'), 'select', ['1' => __('Yes (Test)', 'crmfund-donate'), '0' => __('No (Live)', 'crmfund-donate')]],
            'currency'               => [__('Currency Code', 'crmfund-donate'), 'text'],
            'stripe_publishable_key' => [__('Stripe Publishable Key (pk_...)', 'crmfund-donate'), 'text'],
            'stripe_secret_key'      => [__('Stripe Secret Key (sk_...)', 'crmfund-donate'), 'password'],
            'paypal_username'        => [__('PayPal API Username', 'crmfund-donate'), 'text'],
            'paypal_password'        => [__('PayPal API Password', 'crmfund-donate'), 'password'],
            'paypal_signature'       => [__('PayPal API Signature', 'crmfund-donate'), 'password'],
            'paypal_client_id'       => [__('PayPal REST Client ID (for recurring gifts)', 'crmfund-donate'), 'text'],
            'paypal_secret'          => [__('PayPal REST Secret (for recurring gifts)', 'crmfund-donate'), 'password'],
            'portal_secret'          => [__('Donor Portal Secret', 'crmfund-donate'), 'password'],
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
        add_menu_page('CRMFund', 'CRMFund', 'manage_options', 'crmfund-donate', [self::class, 'renderSettings'], 'dashicons-heart', 59);
    }

    public static function actionLinks(array $links): array
    {
        array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=crmfund-donate')) . '">' . esc_html__('Settings', 'crmfund-donate') . '</a>');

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
        echo '<div class="wrap"><h1>CRMFund</h1><p>' . wp_kses(
            __('Place <code>[crmfund_donate]</code> on any page. Optional attributes: <code>fund_id</code>, <code>title</code>, <code>description</code>, <code>presets</code>.', 'crmfund-donate'),
            ['code' => []]
        ) . '</p>';
        echo '<p>' . wp_kses(
            __('Place <code>[crmfund_memberships]</code> on a page for logged-in members to view, renew or join a membership. The member\'s WordPress email is matched to a SuiteCRM contact; dues are recorded on the membership.', 'crmfund-donate'),
            ['code' => []]
        ) . '</p>';
        echo '<p>' . wp_kses(
            __('Place <code>[crmfund_mygiving]</code> on a page for logged-in donors to view their giving history, memberships and download tax receipts. Set the Donor Portal Secret to match SuiteCRM\'s <code>crmfund_donor_secret</code> (or <code>unique_key</code>) to enable receipt downloads.', 'crmfund-donate'),
            ['code' => []]
        ) . '</p>';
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
                echo '<input type="password" class="regular-text" autocomplete="new-password" id="' . esc_attr($key) . '" name="' . esc_attr($name) . '" value="" placeholder="' . ($set ? esc_attr__('Saved - leave blank to keep', 'crmfund-donate') : '') . '">';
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
        if (!preg_match('/\A[A-Za-z0-9+\/]*={0,2}\z/', $p) || !preg_match('/\A[a-f0-9]{64}\z/', $sig) || !hash_equals(self::sign($p), $sig)) {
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
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard cache-plugin interoperability constant.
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

        if ($gateway === 'stripe' && $stripePk !== '') {
            wp_enqueue_script('crmfund-stripe', 'https://js.stripe.com/v3/', [], null, true);
            wp_enqueue_script('crmfund-donate-form', plugin_dir_url(CRMFUND_DONATE_PATH . 'crmfund-donate.php') . 'assets/form.js', ['crmfund-stripe'], CRMFUND_DONATE_VERSION, true);
        }

        $presets = [];
        foreach (explode(',', (string) $params->get('preset_amounts', '25,50,100,250,500')) as $p) {
            if ((float) trim($p) > 0) {
                $presets[] = (float) trim($p);
            }
        }

        $confirmation = null;
        $errorMessage = null;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This read-only key selects a temporary result for display.
        $key = isset($_GET['crmfund_r']) && is_string($_GET['crmfund_r']) ? preg_replace('/[^a-zA-Z0-9]/', '', sanitize_text_field(wp_unslash($_GET['crmfund_r']))) : '';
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
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- A validated local URL is needed to report a failed nonce.
        $back = isset($_POST['back']) && is_string($_POST['back']) ? esc_url_raw(wp_unslash($_POST['back'])) : '';

        return wp_validate_redirect($back, home_url('/'));
    }

    public static function handleSubmit(): void
    {
        $back = self::postBack();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The sanitized form identifier is needed to report a failed nonce.
        $inst = isset($_POST['inst']) && is_string($_POST['inst']) ? preg_replace('/[^a-f0-9]/', '', sanitize_text_field(wp_unslash($_POST['inst']))) : '';

        if (!isset($_POST['_crmfund_nonce']) || !is_string($_POST['_crmfund_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_crmfund_nonce'])), 'crmfund_donate')) {
                    self::finish($back, $inst, ['error' => __('Invalid security token. Please refresh and try again.', 'crmfund-donate')]);
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- unpack validates and authenticates the unchanged signed values.
        $p = isset($_POST['p']) && is_string($_POST['p']) ? wp_unslash($_POST['p']) : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- unpack validates and authenticates the unchanged signed values.
        $sig = isset($_POST['sig']) && is_string($_POST['sig']) ? wp_unslash($_POST['sig']) : '';
        $cfg = self::unpack($p, $sig);
        if ($cfg === null) {
            self::finish($back, $inst, ['error' => __('Invalid form configuration. Please refresh and try again.', 'crmfund-donate')]);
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
            'recurring_frequency'  => $post('recurring_frequency'),
            'payment_method_token' => $post('payment_method_token'),
        ];

        $urls = static function (string $donationId, string $freq, string $donor, float $amt, string $kind) use ($overrides, $back, $inst): string {
            $packed = self::pack(['cfg' => $overrides, 'd' => $donationId, 'a' => $amt, 'n' => $donor, 'f' => $freq, 'b' => $back, 'i' => $inst]);

            return add_query_arg(['action' => 'crmfund_cb', 'cb' => $kind, 'p' => rawurlencode($packed['p']), 'sig' => $packed['sig']], admin_url('admin-post.php'));
        };

        // PayPal subscription approval return/cancel URLs (correlated by donor
        // email + the subscription_id PayPal appends to the return URL). The
        // pending key lets the client stash the created subscription server-
        // side so the return handler can verify it without trusting SuiteCRM
        // field reads alone.
        $freqKeyPost = strtolower($post('recurring_frequency'));
        $freqLabel   = in_array($freqKeyPost, ['monthly', 'quarterly', 'yearly'], true)
            ? ucfirst($freqKeyPost) . ' Recurring' : 'Recurring';
        $pendingKey  = wp_generate_password(20, false, false);
        $subPacked   = self::pack([
            'e'  => $post('email'),
            'b'  => $back,
            'i'  => $inst,
            'n'  => trim($post('first_name') . ' ' . $post('last_name')),
            'a'  => $amount,
            'fq' => $freqLabel,
            'pk' => $pendingKey,
        ]);
        $payload['pending_key'] = $pendingKey;
        $payload['paypal_return_url'] = add_query_arg(
            ['action' => 'crmfund_cb', 'cb' => 'sub_return', 'p' => rawurlencode($subPacked['p']), 'sig' => $subPacked['sig']],
            admin_url('admin-post.php')
        );
        $payload['paypal_cancel_url'] = add_query_arg(
            ['action' => 'crmfund_cb', 'cb' => 'sub_cancel', 'p' => rawurlencode($subPacked['p']), 'sig' => $subPacked['sig']],
            admin_url('admin-post.php')
        );

        try {
            $result = (new CrmFundClient())->submitDonation($params, $payload, $urls);
        } catch (\Throwable $e) {
            self::finish($back, $inst, ['error' => $e->getMessage()]);
        }

        if (!empty($result['redirect_url'])) {
            // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The payment gateway returns an external hosted checkout URL.
            wp_redirect($result['redirect_url']);
            exit;
        }

        // Recurring gift awaiting card confirmation (e.g. 3DS) — send the donor
        // to the signed confirmation page which runs confirmCardPayment.
        if (!empty($result['subscription_client_secret'])) {
            $packed = self::pack([
                'cs'  => (string) $result['subscription_client_secret'],
                'sid' => (string) $result['subscription_id'],
                'cid' => (string) ($result['contact_id'] ?? ''),
                'b'   => $back,
                'i'   => $inst,
                'n'   => (string) ($result['donor'] ?? ''),
                'a'   => (float) ($result['amount'] ?? 0),
                'fn'  => (string) ($result['fund_name'] ?? ''),
                'fq'  => (string) ($result['frequency'] ?? ''),
            ]);
            // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Local admin-post URL.
            wp_redirect(add_query_arg(['action' => 'crmfund_sub_auth', 'p' => rawurlencode($packed['p']), 'sig' => $packed['sig']], admin_url('admin-post.php')));
            exit;
        }

        self::finish($back, $inst, ['confirmation' => $result]);
    }

    public static function handleCallback(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Gateway callbacks use HMAC authentication; unpack validates the exact payload.
        $p = isset($_GET['p']) && is_string($_GET['p']) ? wp_unslash($_GET['p']) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Gateway callbacks use HMAC authentication; unpack validates the exact signature.
        $sig = isset($_GET['sig']) && is_string($_GET['sig']) ? wp_unslash($_GET['sig']) : '';
        $data = self::unpack($p, $sig);
        if ($data === null) {
            wp_die(esc_html__('Invalid or expired donation link.', 'crmfund-donate'), 'CRMFund', ['response' => 400]);
        }

        $back       = wp_validate_redirect((string) ($data['b'] ?? ''), home_url('/'));
        $inst       = (string) ($data['i'] ?? '');
        $donationId = CrmFundClient::cleanId((string) ($data['d'] ?? ''));
        $params     = self::paramsFor((array) ($data['cfg'] ?? []));
        $client     = new CrmFundClient();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This gateway callback is authenticated by the signed payload above.
        $kind       = isset($_GET['cb']) && is_string($_GET['cb']) ? sanitize_key(wp_unslash($_GET['cb'])) : '';

        // PayPal subscription approval return/cancel (no donation record yet).
        if (in_array($kind, ['sub_return', 'sub_cancel'], true)) {
            self::handleSubscriptionReturn($data, $kind);
        }

        $doneKey    = 'crmfund_done_' . md5($donationId);

        // Reloading a callback URL must not re-run (and overwrite) a settled donation.
        if ($donationId === '' || get_transient($doneKey) !== false) {
            self::finish($back, $inst, ['error' => __('This donation has already been processed.', 'crmfund-donate')]);
        }
        set_transient($doneKey, 1, DAY_IN_SECONDS);

        if ($kind === 'cancel') {
            try {
                $client->updateStatus($params, $donationId, 'Cancelled', '', 'Donor cancelled checkout.');
            } catch (\Throwable $e) {
                // Status cleanup is best-effort.
            }
            self::finish($back, $inst, ['error' => __('Donation payment was cancelled.', 'crmfund-donate')]);
        }

        try {
            $result = $client->completeRedirectDonation($params, $donationId, (float) ($data['a'] ?? 0), (string) ($data['n'] ?? 'Donor'), (string) ($data['f'] ?? 'One-Time'));
        } catch (\Throwable $e) {
            self::finish($back, $inst, ['error' => $e->getMessage()]);
        }

        self::finish($back, $inst, ['confirmation' => $result]);
    }

    /** Handles the PayPal subscription approval redirect back to the site. */
    private static function handleSubscriptionReturn(array $data, string $kind): void
    {
        $back  = wp_validate_redirect((string) ($data['b'] ?? ''), home_url('/'));
        $inst  = (string) ($data['i'] ?? '');
        $email = sanitize_email((string) ($data['e'] ?? ''));

        // PayPal appends the subscription id to the return URL.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External gateway return; the id is verified against the stored subscription.
        $rawSub = isset($_GET['subscription_id']) && is_string($_GET['subscription_id']) ? wp_unslash($_GET['subscription_id']) : '';
        if ($rawSub === '') {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External gateway return.
            $rawSub = isset($_GET['token']) && is_string($_GET['token']) ? wp_unslash($_GET['token']) : '';
        }
        $subId = preg_replace('/[^A-Za-z0-9\-]/', '', sanitize_text_field($rawSub));

        // Pending signup stashed when the subscription was created (falls back
        // to the contact record for signups started before this mechanism).
        $pk      = preg_replace('/[^A-Za-z0-9]/', '', (string) ($data['pk'] ?? ''));
        $pending = $pk !== '' ? get_transient('crmfund_ppsub_' . $pk) : false;
        if (!is_array($pending)) {
            $pending = [];
        }
        if ($pk !== '') {
            delete_transient('crmfund_ppsub_' . $pk);
        }

        $params = self::paramsFor([]);
        $client = new CrmFundClient();

        try {
            if ($kind === 'sub_cancel' || $subId === '') {
                if ($email !== '' && $subId !== '') {
                    $client->cancelPayPalSubscriptionReturn($params, $email, $subId, $pending);
                }
                self::finish($back, $inst, ['error' => __('Recurring gift signup was cancelled.', 'crmfund-donate')]);
            }

            $result = $client->completePayPalSubscriptionReturn($params, $email, $subId, [
                'donor'     => (string) ($data['n'] ?? ''),
                'amount'    => (float) ($data['a'] ?? 0),
                'frequency' => (string) ($data['fq'] ?? 'Recurring'),
            ], $pending);

            self::finish($back, $inst, ['confirmation' => $result]);
        } catch (\Throwable $e) {
            self::finish($back, $inst, ['error' => $e->getMessage()]);
        }
    }

    // ---- Memberships -------------------------------------------------------

    private static function currentMember(): ?array
    {
        if (!is_user_logged_in()) {
            return null;
        }

        $user  = wp_get_current_user();
        $first = trim((string) $user->first_name);
        $last  = trim((string) $user->last_name);
        if ($first === '' && $last === '') {
            $parts = preg_split('/\s+/', trim((string) $user->display_name), 2);
            $first = (string) ($parts[0] ?? '');
            $last  = (string) ($parts[1] ?? $first);
        }

        return [
            'first_name' => $first !== '' ? $first : 'Member',
            'last_name'  => $last !== '' ? $last : $first,
            'email'      => (string) $user->user_email,
        ];
    }

    public static function membershipsShortcode($atts): string
    {
        if (!defined('DONOTCACHEPAGE')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard cache-plugin interoperability constant.
            define('DONOTCACHEPAGE', true);
        }

        $params   = self::paramsFor([]);
        $inst     = 'memberships';
        $member   = self::currentMember();
        $gateway  = (string) $params->get('payment_gateway', 'none');
        $stripePk = trim((string) $params->get('stripe_publishable_key', ''));
        $currency = (string) $params->get('currency', 'USD');
        $symbol   = $currency === 'USD' ? '$' : $currency . ' ';
        $back     = get_permalink() ?: home_url('/');

        $levels = [];
        $allLevels = [];
        $memberships = [];
        $confirmation = null;
        $errorMessage = null;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This read-only key selects a temporary result for display.
        $key = isset($_GET['crmfund_r']) && is_string($_GET['crmfund_r']) ? preg_replace('/[^a-zA-Z0-9]/', '', sanitize_text_field(wp_unslash($_GET['crmfund_r']))) : '';
        if ($key !== '') {
            $stored = get_transient('crmfund_r_' . $key);
            if (is_array($stored) && ($stored['inst'] ?? '') === $inst) {
                $confirmation = $stored['confirmation'] ?? null;
                $errorMessage = $stored['error'] ?? null;
            }
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preselection of a level in the form.
        $renew = isset($_GET['crmfund_renew']) && is_string($_GET['crmfund_renew']) ? CrmFundClient::cleanId(sanitize_text_field(wp_unslash($_GET['crmfund_renew']))) : '';

        if ($member !== null) {
            if ($gateway === 'stripe' && $stripePk !== '') {
                wp_enqueue_script('crmfund-stripe', 'https://js.stripe.com/v3/', [], null, true);
                wp_enqueue_script('crmfund-donate-form', plugin_dir_url(CRMFUND_DONATE_PATH . 'crmfund-donate.php') . 'assets/form.js', ['crmfund-stripe'], CRMFUND_DONATE_VERSION, true);
            }

            try {
                $client    = new CrmFundClient();
                $contactId = $client->findContactId($params, $member['email']);
                $allLevels = $client->getLevels($params, false);
                $levels    = array_filter($allLevels, static fn($l) => ($l['level_status'] ?? '') === 'Active');
                if ($contactId !== null) {
                    $memberships = $client->getMemberships($params, $contactId);
                }
            } catch (\Throwable $e) {
                $errorMessage = $errorMessage ?? $e->getMessage();
            }
        }

        $selected = isset($levels[$renew]) ? $renew : (string) array_key_first($levels);

        ob_start();
        include CRMFUND_DONATE_PATH . 'tmpl/memberships.php';

        return (string) ob_get_clean();
    }

    public static function handleMembershipSubmit(): void
    {
        $back = self::postBack();
        $inst = 'memberships';

        if (!isset($_POST['_crmfund_nonce']) || !is_string($_POST['_crmfund_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_crmfund_nonce'])), 'crmfund_membership')) {
                    self::finish($back, $inst, ['error' => __('Invalid security token. Please refresh and try again.', 'crmfund-donate')]);
        }

        $member = self::currentMember();
        if ($member === null) {
            self::finish($back, $inst, ['error' => __('Please log in to join or renew a membership.', 'crmfund-donate')]);
        }

        $post   = static fn(string $k): string => sanitize_text_field(wp_unslash((string) ($_POST[$k] ?? '')));
        $params = self::paramsFor([]);

        $urls = static function (string $membershipId, string $kind) use ($member, $back, $inst): string {
            $packed = self::pack(['m' => $membershipId, 'n' => $member['first_name'] . ' ' . $member['last_name'], 'b' => $back, 'i' => $inst]);

            return add_query_arg(['action' => 'crmfund_mcb', 'cb' => $kind, 'p' => rawurlencode($packed['p']), 'sig' => $packed['sig']], admin_url('admin-post.php'));
        };

        try {
            $result = (new CrmFundClient())->purchaseMembership($params, $member, $post('level_id'), $post('payment_method_token'), $urls);
        } catch (\Throwable $e) {
            self::finish($back, $inst, ['error' => $e->getMessage()]);
        }

        if (!empty($result['redirect_url'])) {
            // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The payment gateway returns an external hosted checkout URL.
            wp_redirect($result['redirect_url']);
            exit;
        }

        self::finish($back, $inst, ['confirmation' => $result]);
    }

    public static function handleMembershipCallback(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Gateway callbacks use HMAC authentication; unpack validates the exact payload.
        $p = isset($_GET['p']) && is_string($_GET['p']) ? wp_unslash($_GET['p']) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Gateway callbacks use HMAC authentication; unpack validates the exact signature.
        $sig  = isset($_GET['sig']) && is_string($_GET['sig']) ? wp_unslash($_GET['sig']) : '';
        $data = self::unpack($p, $sig);
        if ($data === null) {
            wp_die(esc_html__('Invalid or expired membership link.', 'crmfund-donate'), 'CRMFund', ['response' => 400]);
        }

        $back         = wp_validate_redirect((string) ($data['b'] ?? ''), home_url('/'));
        $inst         = (string) ($data['i'] ?? '');
        $membershipId = CrmFundClient::cleanId((string) ($data['m'] ?? ''));
        $params       = self::paramsFor([]);
        $client       = new CrmFundClient();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This gateway callback is authenticated by the signed payload above.
        $kind    = isset($_GET['cb']) && is_string($_GET['cb']) ? sanitize_key(wp_unslash($_GET['cb'])) : '';
        $doneKey = 'crmfund_done_' . md5($membershipId);

        // Reloading a callback URL must not re-run a settled payment.
        if ($membershipId === '' || get_transient($doneKey) !== false) {
            self::finish($back, $inst, ['error' => __('This membership payment has already been processed.', 'crmfund-donate')]);
        }
        set_transient($doneKey, 1, DAY_IN_SECONDS);

        if ($kind === 'cancel') {
            try {
                $client->cancelMembershipPurchase($params, $membershipId);
            } catch (\Throwable $e) {
                // Status cleanup is best-effort.
            }
            self::finish($back, $inst, ['error' => __('Membership payment was cancelled.', 'crmfund-donate')]);
        }

        try {
            $result = $client->completeMembershipRedirect($params, $membershipId, (string) ($data['n'] ?? 'Member'));
        } catch (\Throwable $e) {
            self::finish($back, $inst, ['error' => $e->getMessage()]);
        }

        self::finish($back, $inst, ['confirmation' => $result]);
    }

    // ---- Donor self-service ------------------------------------------------

    /** Signed SuiteCRM receipt URL, or '' when no portal secret is configured. */
    private static function receiptUrl(Params $params, string $contactId, int $year): string
    {
        $secret = trim((string) $params->get('portal_secret', ''));
        if ($secret === '' || $contactId === '' || $year < 1990) {
            return '';
        }
        $exp   = time() + DAY_IN_SECONDS;
        $token = hash_hmac('sha256', $contactId . '|' . $year . '|' . $exp, $secret);
        $base  = rtrim((string) $params->get('suitecrm_url', ''), '/');
        if ($base === '') {
            return '';
        }

        return add_query_arg([
            'entryPoint' => 'frDonorPortal',
            'task'       => 'receipt',
            'cid'        => $contactId,
            'year'       => $year,
            'exp'        => $exp,
            'token'      => $token,
        ], $base . '/index.php');
    }

    public static function myGivingShortcode($atts): string
    {
        if (!defined('DONOTCACHEPAGE')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard cache-plugin interoperability constant.
            define('DONOTCACHEPAGE', true);
        }

        $params       = self::paramsFor([]);
        $member       = self::currentMember();
        $errorMessage = null;
        $notice       = null;
        $contactId    = null;
        $donations    = [];
        $memberships  = [];
        $levels       = [];
        $receiptYears = [];
        $recurring    = [];
        $billingPortalUrl = '';

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This read-only key selects a temporary result for display.
        $key = isset($_GET['crmfund_r']) && is_string($_GET['crmfund_r']) ? preg_replace('/[^a-zA-Z0-9]/', '', sanitize_text_field(wp_unslash($_GET['crmfund_r']))) : '';
        if ($key !== '') {
            $stored = get_transient('crmfund_r_' . $key);
            if (is_array($stored) && ($stored['inst'] ?? '') === 'mygiving') {
                $errorMessage = $stored['error'] ?? null;
                $notice       = $stored['notice'] ?? null;
            }
        }

        if ($member !== null) {
            try {
                $client    = new CrmFundClient();
                $contactId = $client->findContactId($params, $member['email']);
                if ($contactId !== null) {
                    $donations   = $client->getDonations($params, $contactId);
                    $memberships = $client->getMemberships($params, $contactId);
                    $levels      = $client->getLevels($params, false);
                    $recurring   = $client->getRecurring($params, $contactId);

                    $subStatus = (string) ($recurring['recurring_status'] ?? '');
                    if ($subStatus !== '' && $subStatus !== 'Canceled'
                        && (string) ($recurring['recurring_gateway'] ?? '') === 'stripe'
                        && (string) ($recurring['gateway_customer_id'] ?? '') !== '') {
                        $cacheKey = 'crmfund_bpu_' . md5($contactId);
                        $billingPortalUrl = (string) get_transient($cacheKey);
                        if ($billingPortalUrl === '') {
                            try {
                                $billingPortalUrl = (new \Alliance\Library\CrmPayments\PaymentGatewayService())
                                    ->billingPortalUrl($params, (string) $recurring['gateway_customer_id'], get_permalink() ?: home_url('/'));
                                if ($billingPortalUrl !== '') {
                                    set_transient($cacheKey, $billingPortalUrl, HOUR_IN_SECONDS);
                                }
                            } catch (\Throwable $e) {
                                // Portal link is optional.
                            }
                        }
                    }

                    foreach ($donations as $row) {
                        if (($row['status'] ?? 'Completed') !== 'Completed' && ($row['status'] ?? '') !== '') {
                            continue;
                        }
                        $giftDate = (string) ($row['date_received'] ?? '') !== '' ? (string) $row['date_received'] : (string) ($row['date_entered'] ?? '');
                        $year     = (int) substr($giftDate, 0, 4);
                        if ($year >= 1990 && !isset($receiptYears[$year])) {
                            $receiptYears[$year] = self::receiptUrl($params, $contactId, $year);
                        }
                    }
                    krsort($receiptYears);
                }
            } catch (\Throwable $e) {
                $errorMessage = $e->getMessage();
            }
        }

        $currency = (string) $params->get('currency', 'USD');
        $symbol   = $currency === 'USD' ? '$' : $currency . ' ';
        $back     = get_permalink() ?: home_url('/');

        ob_start();
        include CRMFUND_DONATE_PATH . 'tmpl/mygiving.php';

        return (string) ob_get_clean();
    }

    // ---- Recurring gift subscription ---------------------------------------

    /** Renders the Stripe confirmation page for a pending subscription. */
    public static function handleSubscriptionAuth(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- HMAC-signed payload authenticates the request.
        $p = isset($_GET['p']) && is_string($_GET['p']) ? wp_unslash($_GET['p']) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- HMAC-signed payload authenticates the request.
        $sig = isset($_GET['sig']) && is_string($_GET['sig']) ? wp_unslash($_GET['sig']) : '';
        $data = self::unpack($p, $sig);
        if ($data === null || empty($data['cs'])) {
            wp_die(esc_html__('Invalid or expired gift link.', 'crmfund-donate'), 'CRMFund', ['response' => 400]);
        }

        $settings = self::settings();
        $pk = trim((string) ($settings['stripe_publishable_key'] ?? ''));
        if ($pk === '') {
            wp_die(esc_html__('Stripe is not configured.', 'crmfund-donate'), 'CRMFund', ['response' => 500]);
        }

        $doneUrl = add_query_arg(['action' => 'crmfund_sub_done', 'p' => rawurlencode($p), 'sig' => $sig], admin_url('admin-post.php'));
        $cs      = (string) $data['cs'];

        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . esc_html__('Confirming your gift', 'crmfund-donate') . '</title>'
            . '<script src="https://js.stripe.com/v3/"></script></head><body style="font-family:sans-serif;text-align:center;padding:40px;">'
            . '<p id="crmfund-sub-status">' . esc_html__('Confirming your recurring gift…', 'crmfund-donate') . '</p>'
            . '<p><a id="crmfund-sub-retry" href="' . esc_url($doneUrl) . '" style="display:none;">' . esc_html__('Continue', 'crmfund-donate') . '</a></p>'
            . '<script>'
            . 'var stripe = Stripe(' . wp_json_encode($pk) . ');'
            . 'stripe.confirmCardPayment(' . wp_json_encode($cs) . ').then(function(r){'
            . '  if (r.error) {'
            . '    document.getElementById("crmfund-sub-status").textContent = r.error.message;'
            . '    document.getElementById("crmfund-sub-retry").style.display = "inline";'
            . '  } else {'
            . '    window.location.href = ' . wp_json_encode($doneUrl) . ';'
            . '  }'
            . '});'
            . '</script></body></html>';
        exit;
    }

    /** Marks the subscription Active on the contact after card confirmation. */
    public static function handleSubscriptionDone(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- HMAC-signed payload authenticates the request.
        $p = isset($_GET['p']) && is_string($_GET['p']) ? wp_unslash($_GET['p']) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- HMAC-signed payload authenticates the request.
        $sig = isset($_GET['sig']) && is_string($_GET['sig']) ? wp_unslash($_GET['sig']) : '';
        $data = self::unpack($p, $sig);
        if ($data === null) {
            wp_die(esc_html__('Invalid or expired gift link.', 'crmfund-donate'), 'CRMFund', ['response' => 400]);
        }

        $back = wp_validate_redirect((string) ($data['b'] ?? ''), home_url('/'));
        $inst = (string) ($data['i'] ?? '');
        $cid  = CrmFundClient::cleanId((string) ($data['cid'] ?? ''));
        $params = self::paramsFor([]);

        if ($cid !== '') {
            try {
                (new CrmFundClient())->updateRecurring($params, $cid, [
                    'recurring_status'    => 'Active',
                    'recurring_end_date'  => '',
                ]);
            } catch (\Throwable $e) {
                // Status sync is best-effort; the Stripe webhook keeps CRM state authoritative.
            }
        }

        self::finish($back, $inst, ['confirmation' => [
            'id'        => (string) ($data['sid'] ?? ''),
            'fund_name' => (string) ($data['fn'] ?? ''),
            'amount'    => (float) ($data['a'] ?? 0),
            'donor'     => (string) ($data['n'] ?? ''),
            'frequency' => (string) ($data['fq'] ?? ''),
            'tx_ref'    => (string) ($data['sid'] ?? ''),
            'recurring' => true,
        ]]);
    }

    /** Donor self-service: cancel / pause / resume a recurring gift, or open the Stripe billing portal. */
    public static function handleRecurringAction(): void
    {
        $back = wp_validate_redirect(wp_get_referer() ?: home_url('/'), home_url('/'));
        $inst = 'mygiving';

        if (!isset($_POST['_crmfund_nonce']) || !is_string($_POST['_crmfund_nonce'])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_crmfund_nonce'])), 'crmfund_recurring')) {
            self::finish($back, $inst, ['error' => __('Invalid security token. Please refresh and try again.', 'crmfund-donate')]);
        }

        $member = self::currentMember();
        if ($member === null) {
            self::finish($back, $inst, ['error' => __('Please log in to manage your recurring gift.', 'crmfund-donate')]);
        }

        $post      = static fn(string $k): string => sanitize_text_field(wp_unslash((string) ($_POST[$k] ?? '')));
        $contactId = CrmFundClient::cleanId($post('contact_id'));
        $op        = sanitize_key($post('op'));
        $params    = self::paramsFor([]);
        $client    = new CrmFundClient();

        try {
            $ownedId = $client->findContactId($params, $member['email']);
            if ($ownedId === null || $ownedId !== $contactId) {
                throw new \RuntimeException(__('This recurring gift does not belong to your account.', 'crmfund-donate'));
            }

            $recurring = $client->getRecurring($params, $contactId);
            $subId     = (string) ($recurring['gateway_subscription_id'] ?? '');
            $gateway   = (string) ($recurring['recurring_gateway'] ?? '');
            $status    = (string) ($recurring['recurring_status'] ?? '');
            if (!in_array($gateway, ['stripe', 'paypal'], true) || $subId === '') {
                throw new \RuntimeException(__('No manageable recurring gift was found for your account.', 'crmfund-donate'));
            }

            $gatewayService = new \Alliance\Library\CrmPayments\PaymentGatewayService();

            // PayPal subscriptions: suspend/activate/cancel via the REST API.
            // PayPal has no billing portal or cancel-at-period-end.
            if ($gateway === 'paypal') {
                if ($op === 'portal') {
                    throw new \RuntimeException(__('To change your PayPal payment method, cancel this recurring gift and start a new one.', 'crmfund-donate'));
                }
                if ($op === 'cancel' && in_array($status, ['Active', 'Pending', 'Paused'], true)) {
                    if ($status !== 'Pending') {
                        $sub = $gatewayService->cancelPayPalSubscription($params, $subId);
                        if (!empty($sub['error'])) {
                            throw new \RuntimeException((string) ($sub['error']['message'] ?? __('Could not cancel the recurring gift.', 'crmfund-donate')));
                        }
                    }
                    $client->updateRecurring($params, $contactId, [
                        'recurring_status'   => 'Canceled',
                        'recurring_end_date' => gmdate('Y-m-d'),
                    ]);
                    self::finish($back, $inst, ['notice' => __('Your PayPal recurring gift has been cancelled.', 'crmfund-donate')]);
                }
                if ($op === 'pause' && $status === 'Active') {
                    $sub = $gatewayService->suspendPayPalSubscription($params, $subId);
                    if (!empty($sub['error'])) {
                        throw new \RuntimeException((string) ($sub['error']['message'] ?? __('Could not pause the recurring gift.', 'crmfund-donate')));
                    }
                    $client->updateRecurring($params, $contactId, ['recurring_status' => 'Paused']);
                    self::finish($back, $inst, ['notice' => __('Your recurring gift is paused.', 'crmfund-donate')]);
                }
                if ($op === 'resume' && $status === 'Paused') {
                    $sub = $gatewayService->activatePayPalSubscription($params, $subId);
                    if (!empty($sub['error'])) {
                        throw new \RuntimeException((string) ($sub['error']['message'] ?? __('Could not resume the recurring gift.', 'crmfund-donate')));
                    }
                    $client->updateRecurring($params, $contactId, [
                        'recurring_status'   => 'Active',
                        'recurring_end_date' => '',
                    ]);
                    self::finish($back, $inst, ['notice' => __('Your recurring gift is active again.', 'crmfund-donate')]);
                }
                self::finish($back, $inst, ['error' => __('That action is not available for your recurring gift.', 'crmfund-donate')]);
            }

            if ($op === 'portal') {
                $url = $gatewayService->billingPortalUrl($params, (string) ($recurring['gateway_customer_id'] ?? ''), $back);
                if ($url === '') {
                    throw new \RuntimeException(__('Could not open the billing portal. Please try again later.', 'crmfund-donate'));
                }
                // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- External Stripe billing portal URL.
                wp_redirect($url);
                exit;
            }

            if ($op === 'cancel' && in_array($status, ['Active', 'Pending', 'Paused'], true)) {
                $sub = $gatewayService->cancelSubscription($params, $subId);
                if (!empty($sub['error'])) {
                    throw new \RuntimeException((string) ($sub['error']['message'] ?? __('Could not cancel the recurring gift.', 'crmfund-donate')));
                }
                $end = !empty($sub['cancel_at']) ? date('Y-m-d', (int) $sub['cancel_at'])
                    : (!empty($sub['current_period_end']) ? date('Y-m-d', (int) $sub['current_period_end']) : '');
                $client->updateRecurring($params, $contactId, [
                    'recurring_status'   => 'Canceling',
                    'recurring_end_date' => $end,
                ]);
                self::finish($back, $inst, ['notice' => __('Your recurring gift will end after the current billing period.', 'crmfund-donate')]);
            }

            if ($op === 'pause' && $status === 'Active') {
                $sub = $gatewayService->setSubscriptionPaused($params, $subId, true);
                if (!empty($sub['error'])) {
                    throw new \RuntimeException((string) ($sub['error']['message'] ?? __('Could not pause the recurring gift.', 'crmfund-donate')));
                }
                $client->updateRecurring($params, $contactId, ['recurring_status' => 'Paused']);
                self::finish($back, $inst, ['notice' => __('Your recurring gift is paused.', 'crmfund-donate')]);
            }

            if ($op === 'resume' && in_array($status, ['Paused', 'Canceling'], true)) {
                if ($status === 'Canceling') {
                    // Undo cancel-at-period-end.
                    $sub = $gatewayService->setCancelAtPeriodEnd($params, $subId, false);
                } else {
                    $sub = $gatewayService->setSubscriptionPaused($params, $subId, false);
                }
                if (!empty($sub['error'])) {
                    throw new \RuntimeException((string) ($sub['error']['message'] ?? __('Could not resume the recurring gift.', 'crmfund-donate')));
                }
                $client->updateRecurring($params, $contactId, [
                    'recurring_status'   => 'Active',
                    'recurring_end_date' => '',
                ]);
                self::finish($back, $inst, ['notice' => __('Your recurring gift is active again.', 'crmfund-donate')]);
            }

            self::finish($back, $inst, ['error' => __('That action is not available for your recurring gift.', 'crmfund-donate')]);
        } catch (\Throwable $e) {
            self::finish($back, $inst, ['error' => $e->getMessage()]);
        }
    }
}
