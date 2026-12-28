<?php
defined('ABSPATH') || exit;
?>
<div class="crmfund-mygiving" style="max-width:720px;margin:0 auto;padding:22px;background:#fff;border:1px solid #cbd5e1;border-radius:8px;">
    <h3 style="margin-top:0;color:#0f172a;"><?php esc_html_e('My Giving', 'crmfund-donate'); ?></h3>

    <?php if (!empty($errorMessage)) : ?>
        <div role="alert" style="padding:12px;margin-bottom:16px;background:#fef2f2;border:1px solid #ef4444;color:#991b1b;border-radius:6px;font-size:14px;">
            <?php echo esc_html($errorMessage); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($notice)) : ?>
        <div style="padding:12px;margin-bottom:16px;background:#ecfdf5;border:1px solid #10b981;color:#065f46;border-radius:6px;font-size:14px;">
            <?php echo esc_html($notice); ?>
        </div>
    <?php endif; ?>

    <?php if ($member === null) : ?>
        <p><?php
            echo wp_kses(
                sprintf(
                    /* translators: %s: login page URL */
                    __('Please <a href="%s">log in</a> to view your giving history.', 'crmfund-donate'),
                    esc_url(wp_login_url($back))
                ),
                ['a' => ['href' => []]]
            );
        ?></p>
    <?php elseif ($contactId === null) : ?>
        <p><?php esc_html_e('We could not find a donor record matching your account email. Please contact us if you believe this is an error.', 'crmfund-donate'); ?></p>
    <?php else : ?>
        <?php if (!empty($receiptYears)) : ?>
            <p style="font-size:14px;">
                <strong><?php esc_html_e('Tax receipts:', 'crmfund-donate'); ?></strong>
                <?php
                $links = [];
                foreach ($receiptYears as $year => $url) {
                    $links[] = $url !== ''
                        ? '<a href="' . esc_url($url) . '">' . esc_html((string) $year) . '</a>'
                        : esc_html((string) $year);
                }
                echo wp_kses(implode(' &middot; ', $links), ['a' => ['href' => []]]);
                ?>
            </p>
        <?php endif; ?>

        <?php
        $recurringStatus = (string) ($recurring['recurring_status'] ?? '');
        if ($recurringStatus !== '') :
            $freqLabel = [
                'Monthly'   => __('Monthly', 'crmfund-donate'),
                'Quarterly' => __('Quarterly', 'crmfund-donate'),
                'Yearly'    => __('Yearly', 'crmfund-donate'),
            ][(string) ($recurring['recurring_frequency'] ?? '')] ?? (string) ($recurring['recurring_frequency'] ?? '');
            $endDate = (string) ($recurring['recurring_end_date'] ?? '');
            ?>
            <h4 style="margin:24px 0 8px;color:#0f172a;"><?php esc_html_e('Recurring Gift', 'crmfund-donate'); ?></h4>
            <div style="padding:14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;font-size:14px;">
                <p style="margin:0 0 6px;">
                    <strong><?php echo esc_html($symbol . number_format((float) ($recurring['recurring_amount'] ?? 0), 2)); ?></strong>
                    <?php echo esc_html(strtolower($freqLabel)); ?>
                    &middot; <?php echo esc_html($recurringStatus); ?>
                    <?php if ($endDate !== '') : ?>
                        &middot; <?php echo esc_html(sprintf(
                            /* translators: %s: end date */
                            __('ends %s', 'crmfund-donate'),
                            $endDate
                        )); ?>
                    <?php endif; ?>
                </p>
                <?php if (in_array($recurringStatus, ['Active', 'Pending', 'Paused', 'Canceling'], true)) : ?>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;">
                        <?php
                        $recurringOps = array_filter([
                            'cancel' => in_array($recurringStatus, ['Active', 'Pending', 'Paused'], true) ? __('Cancel recurring gift', 'crmfund-donate') : '',
                            'pause'  => $recurringStatus === 'Active' ? __('Pause', 'crmfund-donate') : '',
                            'resume' => in_array($recurringStatus, ['Paused', 'Canceling'], true) ? __('Resume', 'crmfund-donate') : '',
                        ]);
                        foreach ($recurringOps as $op => $label) :
                            ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
                                <input type="hidden" name="action" value="crmfund_recurring" />
                                <input type="hidden" name="op" value="<?php echo esc_attr($op); ?>" />
                                <input type="hidden" name="contact_id" value="<?php echo esc_attr($contactId); ?>" />
                                <?php wp_nonce_field('crmfund_recurring', '_crmfund_nonce'); ?>
                                <button type="submit" style="padding:6px 12px;font-size:13px;border:1px solid #cbd5e1;border-radius:4px;background:#fff;cursor:pointer;"><?php echo esc_html($label); ?></button>
                            </form>
                        <?php endforeach; ?>
                        <?php if ($billingPortalUrl !== '') : ?>
                            <a href="<?php echo esc_url($billingPortalUrl); ?>" style="padding:6px 12px;font-size:13px;border:1px solid #cbd5e1;border-radius:4px;background:#fff;text-decoration:none;color:#0f172a;"><?php esc_html_e('Update payment method', 'crmfund-donate'); ?></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (empty($donations)) : ?>
            <p><?php esc_html_e('You do not have any gifts on record yet. Thank you for your support!', 'crmfund-donate'); ?></p>
        <?php else : ?>
            <table style="width:100%;border-collapse:collapse;font-size:14px;">
                <thead>
                    <tr style="text-align:left;border-bottom:2px solid #cbd5e1;">
                        <th style="padding:8px 6px;"><?php esc_html_e('Date', 'crmfund-donate'); ?></th>
                        <th style="padding:8px 6px;"><?php esc_html_e('Fund', 'crmfund-donate'); ?></th>
                        <th style="padding:8px 6px;text-align:right;"><?php esc_html_e('Amount', 'crmfund-donate'); ?></th>
                        <th style="padding:8px 6px;"><?php esc_html_e('Status', 'crmfund-donate'); ?></th>
                        <th style="padding:8px 6px;"><?php esc_html_e('Method', 'crmfund-donate'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($donations as $row) : ?>
                        <?php
                        $status = (string) ($row['status'] ?? '');
                        if ($status === '') {
                            $status = 'Completed';
                        }
                        $giftDate = (string) ($row['date_received'] ?? '') !== '' ? (string) $row['date_received'] : (string) ($row['date_entered'] ?? '');
                        $giftDate = substr($giftDate, 0, 10);
                        $ts = strtotime($giftDate);
                        $displayDate = $ts ? date_i18n(get_option('date_format'), $ts) : $giftDate;
                        ?>
                        <tr style="border-bottom:1px solid #e2e8f0;">
                            <td style="padding:8px 6px;"><?php echo esc_html($displayDate); ?></td>
                            <td style="padding:8px 6px;"><?php echo esc_html((string) ($row['fund_name'] ?? '')); ?></td>
                            <td style="padding:8px 6px;text-align:right;"><?php echo esc_html($symbol . number_format((float) ($row['amount'] ?? 0), 2)); ?></td>
                            <td style="padding:8px 6px;"><?php echo esc_html($status); ?></td>
                            <td style="padding:8px 6px;"><?php echo esc_html((string) ($row['payment_method'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if (!empty($memberships)) : ?>
            <h4 style="margin:24px 0 8px;color:#0f172a;"><?php esc_html_e('Memberships', 'crmfund-donate'); ?></h4>
            <table style="width:100%;border-collapse:collapse;font-size:14px;">
                <thead>
                    <tr style="text-align:left;border-bottom:2px solid #cbd5e1;">
                        <th style="padding:8px 6px;"><?php esc_html_e('Membership', 'crmfund-donate'); ?></th>
                        <th style="padding:8px 6px;"><?php esc_html_e('Expires', 'crmfund-donate'); ?></th>
                        <th style="padding:8px 6px;"><?php esc_html_e('Status', 'crmfund-donate'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($memberships as $m) : ?>
                        <tr style="border-bottom:1px solid #e2e8f0;">
                            <td style="padding:8px 6px;"><?php echo esc_html((string) ($levels[$m['level_id']]['name'] ?? ($m['name'] ?? ''))); ?></td>
                            <td style="padding:8px 6px;"><?php echo esc_html((string) ($m['expiration_date'] ?? '')); ?></td>
                            <td style="padding:8px 6px;"><?php echo esc_html((string) ($m['membership_status'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php endif; ?>
</div>
