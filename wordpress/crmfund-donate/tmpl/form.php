<?php
defined('ABSPATH') || exit;

$id = $inst;
?>
<div class="crmfund-donate" style="max-width:560px;margin:0 auto;padding:22px;background:#fff;border:1px solid #cbd5e1;border-radius:8px;box-shadow:0 2px 8px rgba(15,23,42,.06);">
    <h3 style="margin-top:0;margin-bottom:6px;color:#0f172a;"><?php echo esc_html($fundName); ?></h3>

    <?php if ($fundDesc !== '') : ?>
        <p style="color:#475569;font-size:14px;margin-bottom:14px;"><?php echo esc_html($fundDesc); ?></p>
    <?php endif; ?>

    <?php if (!empty($errorMessage)) : ?>
        <div role="alert" style="padding:12px;margin-bottom:16px;background:#fef2f2;border:1px solid #ef4444;color:#991b1b;border-radius:6px;font-size:14px;">
            <?php echo esc_html($errorMessage); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($confirmation)) : ?>
        <div style="padding:16px;margin-bottom:16px;background:#ecfdf5;border:1px solid #10b981;color:#065f46;border-radius:6px;">
            <strong>Thank you, <?php echo esc_html($confirmation['donor']); ?>!</strong>
            <p style="margin:6px 0 0;font-size:14px;">
                Your <?php echo esc_html($confirmation['frequency']); ?> gift of
                <strong><?php echo esc_html($symbol . number_format((float) $confirmation['amount'], 2)); ?></strong> to
                <strong><?php echo esc_html($confirmation['fund_name']); ?></strong> has been recorded
                (Ref: <?php echo esc_html($confirmation['id']); ?>).
            </p>
        </div>
    <?php endif; ?>

    <form id="crmfund-form-<?php echo esc_attr($id); ?>" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
        <input type="hidden" name="action" value="crmfund_donate" />
        <input type="hidden" name="p" value="<?php echo esc_attr($packed['p']); ?>" />
        <input type="hidden" name="sig" value="<?php echo esc_attr($packed['sig']); ?>" />
        <input type="hidden" name="inst" value="<?php echo esc_attr($id); ?>" />
        <input type="hidden" name="back" value="<?php echo esc_url($back); ?>" />
        <?php wp_nonce_field('crmfund_donate', '_crmfund_nonce', false); ?>

        <div style="margin-bottom:14px;">
            <label style="display:block;font-weight:600;margin-bottom:6px;">Select Gift Amount *</label>
            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
                <?php foreach ($presets as $idx => $amt) : ?>
                    <label style="cursor:pointer;margin:0;">
                        <input type="radio" name="preset_amount" value="<?php echo esc_attr((string) $amt); ?>" <?php checked($idx, 1); ?>
                               onclick="document.getElementById('custom_amount_<?php echo esc_attr($id); ?>').value='';" style="margin-right:4px;" />
                        <span style="display:inline-block;padding:6px 12px;border:1px solid #94a3b8;border-radius:5px;font-weight:600;">
                            <?php echo esc_html($symbol . number_format($amt, 0)); ?>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
            <input type="number" step="0.01" min="1" name="custom_amount" id="custom_amount_<?php echo esc_attr($id); ?>"
                   placeholder="Or enter custom amount (<?php echo esc_attr(trim($symbol)); ?>)" style="width:100%;padding:8px;" />
        </div>

        <div style="margin-bottom:14px;">
            <label style="cursor:pointer;font-size:14px;">
                <input type="checkbox" name="is_recurring" value="1" style="margin-right:6px;" />
                Make this a recurring monthly gift
            </label>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
            <div>
                <label for="first_name_<?php echo esc_attr($id); ?>" style="font-weight:600;">First Name *</label>
                <input type="text" name="first_name" id="first_name_<?php echo esc_attr($id); ?>" required style="width:100%;padding:8px;" />
            </div>
            <div>
                <label for="last_name_<?php echo esc_attr($id); ?>" style="font-weight:600;">Last Name *</label>
                <input type="text" name="last_name" id="last_name_<?php echo esc_attr($id); ?>" required style="width:100%;padding:8px;" />
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
            <div>
                <label for="email_<?php echo esc_attr($id); ?>" style="font-weight:600;">Email Address *</label>
                <input type="email" name="email" id="email_<?php echo esc_attr($id); ?>" required style="width:100%;padding:8px;" />
            </div>
            <div>
                <label for="phone_<?php echo esc_attr($id); ?>" style="font-weight:600;">Phone</label>
                <input type="text" name="phone" id="phone_<?php echo esc_attr($id); ?>" style="width:100%;padding:8px;" />
            </div>
        </div>

        <div style="margin-bottom:16px;">
            <label for="tribute_<?php echo esc_attr($id); ?>" style="font-weight:600;">In Honor / Memory Of (Optional)</label>
            <input type="text" name="tribute" id="tribute_<?php echo esc_attr($id); ?>" style="width:100%;padding:8px;" />
        </div>

        <?php if ($gateway === 'stripe' && $stripePk !== '') : ?>
            <div style="margin-bottom:16px;">
                <label style="display:block;font-weight:600;margin-bottom:6px;">Credit or Debit Card *</label>
                <div id="crmfund-card-element-<?php echo esc_attr($id); ?>" style="padding:10px 12px;border:1px solid #94a3b8;border-radius:5px;background:#fff;"></div>
                <div id="crmfund-card-errors-<?php echo esc_attr($id); ?>" style="color:#dc2626;font-size:13px;margin-top:6px;"></div>
            </div>
        <?php elseif ($gateway === 'paypal_express') : ?>
            <p style="font-size:13px;color:#475569;margin-bottom:14px;">You will be redirected to PayPal to complete your gift securely.</p>
        <?php endif; ?>

        <input type="hidden" name="payment_method_token" id="crmfund-pm-token-<?php echo esc_attr($id); ?>" value="" />

        <button type="submit" id="crmfund-submit-<?php echo esc_attr($id); ?>" style="width:100%;padding:10px;font-weight:600;">
            Donate to <?php echo esc_html($fundName); ?>
        </button>
    </form>
</div>

<?php if ($gateway === 'stripe' && $stripePk !== '') : ?>
<script src="https://js.stripe.com/v3/"></script>
<script>
(function () {
    var id = <?php echo wp_json_encode($id); ?>;
    var stripe = Stripe(<?php echo wp_json_encode($stripePk); ?>);
    var card = stripe.elements().create('card', { hidePostalCode: false });
    card.mount('#crmfund-card-element-' + id);

    var form = document.getElementById('crmfund-form-' + id);
    var errBox = document.getElementById('crmfund-card-errors-' + id);
    var submitBtn = document.getElementById('crmfund-submit-' + id);
    var tokenField = document.getElementById('crmfund-pm-token-' + id);

    form.addEventListener('submit', function (e) {
        if (tokenField.value !== '') { return; }
        e.preventDefault();
        errBox.textContent = '';
        submitBtn.disabled = true;

        var name = (document.getElementById('first_name_' + id).value + ' ' + document.getElementById('last_name_' + id).value).trim();
        stripe.createPaymentMethod({
            type: 'card',
            card: card,
            billing_details: { name: name, email: document.getElementById('email_' + id).value.trim() }
        }).then(function (result) {
            if (result.error) {
                errBox.textContent = result.error.message;
                submitBtn.disabled = false;
            } else {
                tokenField.value = result.paymentMethod.id;
                form.submit();
            }
        });
    });
})();
</script>
<?php endif; ?>
