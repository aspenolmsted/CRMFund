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
            <strong><?php echo esc_html(sprintf(
                /* translators: %s: donor name */
                __('Thank you, %s!', 'crmfund-donate'),
                $confirmation['donor']
            )); ?></strong>
            <p style="margin:6px 0 0;font-size:14px;">
                <?php
                $crmfundFreq = $confirmation['frequency'] === 'One-Time' ? __('One-Time', 'crmfund-donate') : __('Monthly Recurring', 'crmfund-donate');
                echo wp_kses(sprintf(
                    /* translators: 1: frequency (One-Time / Monthly Recurring), 2: amount, 3: fund name, 4: reference ID */
                    __('Your %1$s gift of %2$s to %3$s has been recorded (Ref: %4$s).', 'crmfund-donate'),
                    esc_html($crmfundFreq),
                    '<strong>' . esc_html($symbol . number_format((float) $confirmation['amount'], 2)) . '</strong>',
                    '<strong>' . esc_html($confirmation['fund_name']) . '</strong>',
                    esc_html($confirmation['id'])
                ), ['strong' => []]);
                ?>
            </p>
        </div>
    <?php endif; ?>

    <form id="crmfund-form-<?php echo esc_attr($id); ?>" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post"<?php if ($gateway === 'stripe' && $stripePk !== '') : ?> data-crmfund-stripe-key="<?php echo esc_attr($stripePk); ?>"<?php endif; ?>>
        <input type="hidden" name="action" value="crmfund_donate" />
        <input type="hidden" name="p" value="<?php echo esc_attr($packed['p']); ?>" />
        <input type="hidden" name="sig" value="<?php echo esc_attr($packed['sig']); ?>" />
        <input type="hidden" name="inst" value="<?php echo esc_attr($id); ?>" />
        <input type="hidden" name="back" value="<?php echo esc_url($back); ?>" />
        <?php wp_nonce_field('crmfund_donate', '_crmfund_nonce', false); ?>

        <div style="margin-bottom:14px;">
            <label style="display:block;font-weight:600;margin-bottom:6px;"><?php esc_html_e('Select Gift Amount *', 'crmfund-donate'); ?></label>
            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
                <?php foreach ($presets as $crmfundIdx => $crmfundAmt) : ?>
                    <label style="cursor:pointer;margin:0;">
                        <input type="radio" name="preset_amount" value="<?php echo esc_attr((string) $crmfundAmt); ?>" <?php checked($crmfundIdx, 1); ?>
                               onclick="this.form.elements.custom_amount.value='';" style="margin-right:4px;" />
                        <span style="display:inline-block;padding:6px 12px;border:1px solid #94a3b8;border-radius:5px;font-weight:600;">
                            <?php echo esc_html($symbol . number_format($crmfundAmt, 0)); ?>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
            <input type="number" step="0.01" min="1" name="custom_amount" id="custom_amount_<?php echo esc_attr($id); ?>"
                   placeholder="<?php echo esc_attr(sprintf(
                       /* translators: %s: currency symbol */
                       __('Or enter custom amount (%s)', 'crmfund-donate'),
                       trim($symbol)
                   )); ?>" style="width:100%;padding:8px;" />
        </div>

        <div style="margin-bottom:14px;">
            <label style="cursor:pointer;font-size:14px;">
                <input type="checkbox" name="is_recurring" id="is_recurring_<?php echo esc_attr($id); ?>" value="1" style="margin-right:6px;"
                       onchange="document.getElementById('recurring_frequency_<?php echo esc_attr($id); ?>').disabled = !this.checked;" />
                <?php esc_html_e('Make this a recurring gift', 'crmfund-donate'); ?>
            </label>
            <select name="recurring_frequency" id="recurring_frequency_<?php echo esc_attr($id); ?>" disabled
                    style="margin-left:8px;padding:6px;font-size:14px;">
                <option value="monthly"><?php esc_html_e('Monthly', 'crmfund-donate'); ?></option>
                <option value="quarterly"><?php esc_html_e('Quarterly', 'crmfund-donate'); ?></option>
                <option value="yearly"><?php esc_html_e('Yearly', 'crmfund-donate'); ?></option>
            </select>
            <div style="font-size:12px;color:#64748b;margin-top:4px;">
                <?php esc_html_e('Recurring gifts are billed automatically each period. You can pause or cancel anytime from My Giving.', 'crmfund-donate'); ?>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
            <div>
                <label for="first_name_<?php echo esc_attr($id); ?>" style="font-weight:600;"><?php esc_html_e('First Name *', 'crmfund-donate'); ?></label>
                <input type="text" name="first_name" id="first_name_<?php echo esc_attr($id); ?>" required style="width:100%;padding:8px;" />
            </div>
            <div>
                <label for="last_name_<?php echo esc_attr($id); ?>" style="font-weight:600;"><?php esc_html_e('Last Name *', 'crmfund-donate'); ?></label>
                <input type="text" name="last_name" id="last_name_<?php echo esc_attr($id); ?>" required style="width:100%;padding:8px;" />
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
            <div>
                <label for="email_<?php echo esc_attr($id); ?>" style="font-weight:600;"><?php esc_html_e('Email Address *', 'crmfund-donate'); ?></label>
                <input type="email" name="email" id="email_<?php echo esc_attr($id); ?>" required style="width:100%;padding:8px;" />
            </div>
            <div>
                <label for="phone_<?php echo esc_attr($id); ?>" style="font-weight:600;"><?php esc_html_e('Phone', 'crmfund-donate'); ?></label>
                <input type="text" name="phone" id="phone_<?php echo esc_attr($id); ?>" style="width:100%;padding:8px;" />
            </div>
        </div>

        <div style="margin-bottom:16px;">
            <label for="tribute_<?php echo esc_attr($id); ?>" style="font-weight:600;"><?php esc_html_e('In Honor / Memory Of (Optional)', 'crmfund-donate'); ?></label>
            <input type="text" name="tribute" id="tribute_<?php echo esc_attr($id); ?>" style="width:100%;padding:8px;" />
        </div>

        <?php if ($gateway === 'stripe' && $stripePk !== '') : ?>
            <div style="margin-bottom:16px;">
                <label style="display:block;font-weight:600;margin-bottom:6px;"><?php esc_html_e('Credit or Debit Card *', 'crmfund-donate'); ?></label>
                <div class="crmfund-card-element" id="crmfund-card-element-<?php echo esc_attr($id); ?>" style="padding:10px 12px;border:1px solid #94a3b8;border-radius:5px;background:#fff;"></div>
                <div class="crmfund-card-errors" id="crmfund-card-errors-<?php echo esc_attr($id); ?>" style="color:#dc2626;font-size:13px;margin-top:6px;"></div>
            </div>
        <?php elseif ($gateway === 'paypal_express') : ?>
            <p style="font-size:13px;color:#475569;margin-bottom:14px;"><?php esc_html_e('You will be redirected to PayPal to complete your gift securely.', 'crmfund-donate'); ?></p>
        <?php endif; ?>

        <input type="hidden" name="payment_method_token" id="crmfund-pm-token-<?php echo esc_attr($id); ?>" value="" />

        <button type="submit" id="crmfund-submit-<?php echo esc_attr($id); ?>" style="width:100%;padding:10px;font-weight:600;">
            <?php echo esc_html(sprintf(
                /* translators: %s: fund name */
                __('Donate to %s', 'crmfund-donate'),
                $fundName
            )); ?>
        </button>
    </form>
</div>
