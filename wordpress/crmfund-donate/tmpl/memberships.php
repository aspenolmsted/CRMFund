<?php
defined('ABSPATH') || exit;
?>
<div class="crmfund-memberships" style="max-width:720px;margin:0 auto;padding:22px;background:#fff;border:1px solid #cbd5e1;border-radius:8px;">
    <h3 style="margin-top:0;color:#0f172a;"><?php esc_html_e('My Memberships', 'crmfund-donate'); ?></h3>

    <?php if (!empty($errorMessage)) : ?>
        <div role="alert" style="padding:12px;margin-bottom:16px;background:#fef2f2;border:1px solid #ef4444;color:#991b1b;border-radius:6px;font-size:14px;">
            <?php echo esc_html($errorMessage); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($confirmation)) : ?>
        <div style="padding:16px;margin-bottom:16px;background:#ecfdf5;border:1px solid #10b981;color:#065f46;border-radius:6px;">
            <strong><?php echo esc_html(sprintf(
                /* translators: %s: member name */
                __('Thank you, %s!', 'crmfund-donate'),
                $confirmation['member']
            )); ?></strong>
            <p style="margin:6px 0 0;font-size:14px;">
                <?php echo esc_html($confirmation['level_name']); ?> (<?php echo esc_html($symbol . number_format((float) $confirmation['amount'], 2)); ?>),
                <?php echo esc_html($confirmation['start_date']); ?> &ndash; <?php echo esc_html($confirmation['expiration_date']); ?>.
                <?php echo $confirmation['status'] === 'Active' ? esc_html__('Your membership is active.', 'crmfund-donate') : esc_html__('Your membership request has been recorded and will be activated once payment is received.', 'crmfund-donate'); ?>
            </p>
        </div>
    <?php endif; ?>

    <?php if ($member === null) : ?>
        <p><?php
            echo wp_kses(
                sprintf(
                    /* translators: %s: login page URL */
                    __('Please <a href="%s">log in</a> to view, renew or join a membership.', 'crmfund-donate'),
                    esc_url(wp_login_url($back))
                ),
                ['a' => ['href' => []]]
            );
        ?></p>
    <?php else : ?>
        <?php if (empty($memberships)) : ?>
            <p style="color:#475569;"><?php esc_html_e('You do not have any memberships yet.', 'crmfund-donate'); ?></p>
        <?php else : ?>
            <table style="width:100%;border-collapse:collapse;margin-bottom:22px;font-size:14px;">
                <thead>
                    <tr style="text-align:left;border-bottom:2px solid #cbd5e1;">
                        <th style="padding:6px;"><?php esc_html_e('Level', 'crmfund-donate'); ?></th>
                        <th style="padding:6px;"><?php esc_html_e('Start', 'crmfund-donate'); ?></th>
                        <th style="padding:6px;"><?php esc_html_e('Expires', 'crmfund-donate'); ?></th>
                        <th style="padding:6px;"><?php esc_html_e('Status', 'crmfund-donate'); ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($memberships as $m) : ?>
                        <tr style="border-bottom:1px solid #e2e8f0;">
                            <td style="padding:6px;"><?php echo esc_html($allLevels[$m['level_id']]['name'] ?? $m['name']); ?></td>
                            <td style="padding:6px;"><?php echo esc_html($m['start_date']); ?></td>
                            <td style="padding:6px;"><?php echo esc_html($m['expiration_date']); ?></td>
                            <td style="padding:6px;"><?php
                                $crmfundStatuses = [
                                    'Active'    => __('Active', 'crmfund-donate'),
                                    'Pending'   => __('Pending', 'crmfund-donate'),
                                    'Expired'   => __('Expired', 'crmfund-donate'),
                                    'Cancelled' => __('Cancelled', 'crmfund-donate'),
                                ];
                                echo esc_html($crmfundStatuses[$m['membership_status']] ?? $m['membership_status']);
                            ?></td>
                            <td style="padding:6px;">
                                <?php if (isset($levels[$m['level_id']]) && in_array($m['membership_status'], ['Active', 'Expired'], true)) : ?>
                                    <a href="<?php echo esc_url(add_query_arg('crmfund_renew', $m['level_id'], $back) . '#crmfund-join'); ?>"><?php esc_html_e('Renew', 'crmfund-donate'); ?></a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h4 id="crmfund-join"><?php esc_html_e('Join or Renew', 'crmfund-donate'); ?></h4>
        <?php if (empty($levels)) : ?>
                    <p><?php esc_html_e('No membership levels are currently available.', 'crmfund-donate'); ?></p>
        <?php else : ?>
            <form id="crmfund-form-memberships" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post"<?php if ($gateway === 'stripe' && $stripePk !== '') : ?> data-crmfund-stripe-key="<?php echo esc_attr($stripePk); ?>"<?php endif; ?>>
                <input type="hidden" name="action" value="crmfund_membership" />
                <input type="hidden" name="back" value="<?php echo esc_url($back); ?>" />
                <input type="hidden" name="first_name" value="<?php echo esc_attr($member['first_name']); ?>" />
                <input type="hidden" name="last_name" value="<?php echo esc_attr($member['last_name']); ?>" />
                <input type="hidden" name="email" value="<?php echo esc_attr($member['email']); ?>" />
                <?php wp_nonce_field('crmfund_membership', '_crmfund_nonce', false); ?>

                <div style="margin-bottom:14px;">
                    <?php foreach ($levels as $crmfundLid => $crmfundLvl) : ?>
                        <label style="display:block;padding:8px 10px;margin-bottom:6px;border:1px solid #cbd5e1;border-radius:6px;cursor:pointer;">
                            <input type="radio" name="level_id" value="<?php echo esc_attr($crmfundLid); ?>" <?php checked($crmfundLid, $selected); ?> style="margin-right:6px;" />
                            <strong><?php echo esc_html($crmfundLvl['name']); ?></strong>
                            &mdash; <?php echo esc_html($symbol . number_format((float) $crmfundLvl['dues_amount'], 2)); ?>
                            <?php echo esc_html(sprintf(
                                /* translators: %d: number of months */
                                _n('/ %d month', '/ %d months', (int) $crmfundLvl['duration_months'], 'crmfund-donate'),
                                (int) $crmfundLvl['duration_months']
                            )); ?>
                            <?php if (!empty($crmfundLvl['description'])) : ?>
                                <span style="display:block;font-size:13px;color:#475569;"><?php echo esc_html($crmfundLvl['description']); ?></span>
                            <?php endif; ?>
                        </label>
                    <?php endforeach; ?>
                </div>

                <?php if ($gateway === 'stripe' && $stripePk !== '') : ?>
                    <div style="margin-bottom:16px;">
                        <label style="display:block;font-weight:600;margin-bottom:6px;"><?php esc_html_e('Credit or Debit Card *', 'crmfund-donate'); ?></label>
                        <div class="crmfund-card-element" style="padding:10px 12px;border:1px solid #94a3b8;border-radius:5px;background:#fff;"></div>
                        <div class="crmfund-card-errors" style="color:#dc2626;font-size:13px;margin-top:6px;"></div>
                    </div>
                <?php elseif ($gateway === 'paypal_express') : ?>
                    <p style="font-size:13px;color:#475569;"><?php esc_html_e('You will be redirected to PayPal to complete your payment securely.', 'crmfund-donate'); ?></p>
                <?php endif; ?>

                <input type="hidden" name="payment_method_token" value="" />

                <button type="submit" style="width:100%;padding:10px;font-weight:600;"><?php esc_html_e('Pay and Join', 'crmfund-donate'); ?></button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>
