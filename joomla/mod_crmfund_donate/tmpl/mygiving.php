<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$esc      = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$currency = (string) $params->get('currency', 'USD');
$symbol   = $currency === 'USD' ? '$' : $currency . ' ';
?>
<div class="mod-crmfund-mygiving" style="max-width: 720px; margin: 0 auto; padding: 22px; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px;">
    <h3 style="margin-top: 0; color: #0f172a;"><?php echo Text::_('MOD_CRMFUND_MY_GIVING'); ?></h3>

    <?php if (!empty($errorMessage)) : ?>
        <div style="padding: 12px; margin-bottom: 16px; background: #fef2f2; border: 1px solid #ef4444; color: #991b1b; border-radius: 6px; font-size: 14px;">
            <?php echo $esc($errorMessage); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($notice)) : ?>
        <div style="padding: 12px; margin-bottom: 16px; background: #ecfdf5; border: 1px solid #10b981; color: #065f46; border-radius: 6px; font-size: 14px;">
            <?php echo $esc($notice); ?>
        </div>
    <?php endif; ?>

    <?php if (empty($loggedIn)) : ?>
        <p><?php echo Text::_('MOD_CRMFUND_LOGIN_REQUIRED_GIVING'); ?></p>
    <?php elseif (empty($contactId)) : ?>
        <p><?php echo Text::_('MOD_CRMFUND_NO_DONOR_RECORD'); ?></p>
    <?php else : ?>
        <?php if (!empty($receiptUrls)) : ?>
            <p style="font-size: 14px;">
                <strong><?php echo Text::_('MOD_CRMFUND_TAX_RECEIPTS'); ?>:</strong>
                <?php
                $links = array();
                foreach ($receiptUrls as $year => $url) {
                    $links[] = $url !== ''
                        ? '<a href="' . $esc($url) . '">' . $esc($year) . '</a>'
                        : $esc($year);
                }
                echo implode(' &middot; ', $links);
                ?>
            </p>
        <?php endif; ?>

        <?php
        $recurringStatus = (string) ($recurring['recurring_status'] ?? '');
        if ($recurringStatus !== '') :
            $freqKey = strtolower((string) ($recurring['recurring_frequency'] ?? ''));
            $freqLabel = Text::_('MOD_CRMFUND_FREQ_' . strtoupper($freqKey));
            if ($freqLabel === 'MOD_CRMFUND_FREQ_' . strtoupper($freqKey)) {
                $freqLabel = (string) $recurring['recurring_frequency'];
            }
            $endDate = (string) ($recurring['recurring_end_date'] ?? '');
            ?>
            <h4 style="margin: 24px 0 8px; color: #0f172a;"><?php echo Text::_('MOD_CRMFUND_RECURRING_GIFT'); ?></h4>
            <div style="padding: 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; font-size: 14px;">
                <p style="margin: 0 0 6px;">
                    <strong><?php echo $esc($symbol . number_format((float) ($recurring['recurring_amount'] ?? 0), 2)); ?></strong>
                    <?php echo $esc(strtolower($freqLabel)); ?>
                    &middot; <?php echo $esc($recurringStatus); ?>
                    <?php if ($endDate !== '') : ?>
                        &middot; <?php echo Text::_('MOD_CRMFUND_RECURRING_ENDS') . ' ' . $esc($endDate); ?>
                    <?php endif; ?>
                </p>
                <?php if (in_array($recurringStatus, array('Active', 'Pending', 'Paused', 'Canceling'), true)) : ?>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 10px; align-items: center;">
                        <form method="post" action="" style="display: inline;">
                            <input type="hidden" name="crmfund_module_id" value="<?php echo (int) $module->id; ?>" />
                            <?php echo HTMLHelper::_('form.token'); ?>
                            <?php if (in_array($recurringStatus, array('Active', 'Pending', 'Paused'), true)) : ?>
                                <button type="submit" name="crmfund_recurring_op" value="cancel" class="btn btn-sm btn-outline-secondary"><?php echo Text::_('MOD_CRMFUND_CANCEL_RECURRING'); ?></button>
                            <?php endif; ?>
                            <?php if ($recurringStatus === 'Active') : ?>
                                <button type="submit" name="crmfund_recurring_op" value="pause" class="btn btn-sm btn-outline-secondary"><?php echo Text::_('MOD_CRMFUND_PAUSE_RECURRING'); ?></button>
                            <?php endif; ?>
                            <?php if (in_array($recurringStatus, array('Paused', 'Canceling'), true)) : ?>
                                <button type="submit" name="crmfund_recurring_op" value="resume" class="btn btn-sm btn-outline-secondary"><?php echo Text::_('MOD_CRMFUND_RESUME_RECURRING'); ?></button>
                            <?php endif; ?>
                            <?php if (!empty($billingPortalUrl)) : ?>
                                <a class="btn btn-sm btn-outline-secondary" href="<?php echo $esc($billingPortalUrl); ?>"><?php echo Text::_('MOD_CRMFUND_UPDATE_CARD'); ?></a>
                            <?php endif; ?>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (empty($donations)) : ?>
            <p><?php echo Text::_('MOD_CRMFUND_NO_GIFTS'); ?></p>
        <?php else : ?>
            <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
                <thead>
                    <tr style="text-align: left; border-bottom: 2px solid #cbd5e1;">
                        <th style="padding: 8px 6px;"><?php echo Text::_('MOD_CRMFUND_COL_DATE'); ?></th>
                        <th style="padding: 8px 6px;"><?php echo Text::_('MOD_CRMFUND_COL_FUND'); ?></th>
                        <th style="padding: 8px 6px; text-align: right;"><?php echo Text::_('MOD_CRMFUND_COL_AMOUNT'); ?></th>
                        <th style="padding: 8px 6px;"><?php echo Text::_('MOD_CRMFUND_COL_STATUS'); ?></th>
                        <th style="padding: 8px 6px;"><?php echo Text::_('MOD_CRMFUND_COL_METHOD'); ?></th>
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
                        $displayDate = $ts ? HTMLHelper::date(date('Y-m-d H:i:s', $ts), Text::_('DATE_FORMAT_LC2')) : $giftDate;
                        ?>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 8px 6px;"><?php echo $esc($displayDate); ?></td>
                            <td style="padding: 8px 6px;"><?php echo $esc($row['fund_name'] ?? ''); ?></td>
                            <td style="padding: 8px 6px; text-align: right;"><?php echo $esc($symbol . number_format((float) ($row['amount'] ?? 0), 2)); ?></td>
                            <td style="padding: 8px 6px;"><?php echo $esc($status); ?></td>
                            <td style="padding: 8px 6px;"><?php echo $esc($row['payment_method'] ?? ''); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if (!empty($memberships)) : ?>
            <h4 style="margin: 24px 0 8px; color: #0f172a;"><?php echo Text::_('MOD_CRMFUND_MY_MEMBERSHIPS'); ?></h4>
            <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
                <thead>
                    <tr style="text-align: left; border-bottom: 2px solid #cbd5e1;">
                        <th style="padding: 8px 6px;"><?php echo Text::_('MOD_CRMFUND_COL_LEVEL'); ?></th>
                        <th style="padding: 8px 6px;"><?php echo Text::_('MOD_CRMFUND_COL_EXPIRES'); ?></th>
                        <th style="padding: 8px 6px;"><?php echo Text::_('MOD_CRMFUND_COL_STATUS'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($memberships as $m) : ?>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 8px 6px;"><?php echo $esc($levels[$m['level_id']]['name'] ?? ($m['name'] ?? '')); ?></td>
                            <td style="padding: 8px 6px;"><?php echo $esc($m['expiration_date'] ?? ''); ?></td>
                            <td style="padding: 8px 6px;"><?php echo $esc($m['membership_status'] ?? ''); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php endif; ?>
</div>
