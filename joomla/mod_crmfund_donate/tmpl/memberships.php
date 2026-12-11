<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

$modId    = (int) $module->id;
$gateway  = (string) $params->get('payment_gateway', 'none');
$stripePk = trim((string) $params->get('stripe_publishable_key', ''));
$currency = (string) $params->get('currency', 'USD');
$symbol   = $currency === 'USD' ? '$' : $currency . ' ';
$esc      = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$selected = isset($levels[$renewLevel]) ? $renewLevel : (string) array_key_first($levels);
$pageUrl  = Uri::getInstance()->toString(array('scheme', 'host', 'port', 'path'));
?>
<div class="mod-crmfund-memberships" style="max-width: 720px; margin: 0 auto; padding: 22px; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px;">
    <h3 style="margin-top: 0; color: #0f172a;"><?php echo Text::_('MOD_CRMFUND_MY_MEMBERSHIPS'); ?></h3>

    <?php if (!empty($errorMessage)) : ?>
        <div style="padding: 12px; margin-bottom: 16px; background: #fef2f2; border: 1px solid #ef4444; color: #991b1b; border-radius: 6px; font-size: 14px;">
            <?php echo $esc($errorMessage); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($confirmation)) : ?>
        <div style="padding: 16px; margin-bottom: 16px; background: #ecfdf5; border: 1px solid #10b981; color: #065f46; border-radius: 6px;">
            <strong><?php echo Text::_('MOD_CRMFUND_MEMBERSHIP_THANKS'); ?>, <?php echo $esc($confirmation['member']); ?>!</strong>
            <p style="margin: 6px 0 0 0; font-size: 14px;">
                <?php echo $esc($confirmation['level_name']); ?> (<?php echo $esc($symbol . number_format((float) $confirmation['amount'], 2)); ?>),
                <?php echo $esc($confirmation['start_date']); ?> &ndash; <?php echo $esc($confirmation['expiration_date']); ?>.
                <?php echo Text::_($confirmation['status'] === 'Active' ? 'MOD_CRMFUND_MEMBERSHIP_ACTIVE' : 'MOD_CRMFUND_MEMBERSHIP_PENDING'); ?>
            </p>
        </div>
    <?php endif; ?>

    <?php if (!$loggedIn) : ?>
        <p><?php echo Text::_('MOD_CRMFUND_LOGIN_REQUIRED'); ?></p>
    <?php else : ?>
        <?php if (empty($memberships)) : ?>
            <p style="color: #475569;"><?php echo Text::_('MOD_CRMFUND_NO_MEMBERSHIPS'); ?></p>
        <?php else : ?>
            <table style="width: 100%; border-collapse: collapse; margin-bottom: 22px; font-size: 14px;">
                <thead>
                    <tr style="text-align: left; border-bottom: 2px solid #cbd5e1;">
                        <th style="padding: 6px;"><?php echo Text::_('MOD_CRMFUND_COL_LEVEL'); ?></th>
                        <th style="padding: 6px;"><?php echo Text::_('MOD_CRMFUND_COL_START'); ?></th>
                        <th style="padding: 6px;"><?php echo Text::_('MOD_CRMFUND_COL_EXPIRES'); ?></th>
                        <th style="padding: 6px;"><?php echo Text::_('MOD_CRMFUND_COL_STATUS'); ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($memberships as $m) : ?>
                        <?php $levelName = $allLevels[$m['level_id']]['name'] ?? $m['name']; ?>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 6px;"><?php echo $esc($levelName); ?></td>
                            <td style="padding: 6px;"><?php echo $esc($m['start_date']); ?></td>
                            <td style="padding: 6px;"><?php echo $esc($m['expiration_date']); ?></td>
                            <td style="padding: 6px;"><?php echo $esc(Text::_('MOD_CRMFUND_STATUS_' . strtoupper(preg_replace('/[^A-Za-z]/', '', $m['membership_status'])))); ?></td>
                            <td style="padding: 6px;">
                                <?php if (isset($levels[$m['level_id']]) && in_array($m['membership_status'], array('Active', 'Expired'), true)) : ?>
                                    <a href="<?php echo $esc($pageUrl . '?crmfund_renew=' . urlencode($m['level_id'])); ?>#crmfund-join-<?php echo $modId; ?>"><?php echo Text::_('MOD_CRMFUND_RENEW'); ?></a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h4 id="crmfund-join-<?php echo $modId; ?>"><?php echo Text::_('MOD_CRMFUND_JOIN_OR_RENEW'); ?></h4>
        <?php if (empty($levels)) : ?>
            <p><?php echo Text::_('MOD_CRMFUND_NO_LEVELS'); ?></p>
        <?php else : ?>
            <form id="crmfund-form-<?php echo $modId; ?>" action="<?php echo $esc($pageUrl); ?>" method="post">
                <div style="margin-bottom: 14px;">
                    <?php foreach ($levels as $lid => $lvl) : ?>
                        <label style="display: block; padding: 8px 10px; margin-bottom: 6px; border: 1px solid #cbd5e1; border-radius: 6px; cursor: pointer;">
                            <input type="radio" name="level_id" value="<?php echo $esc($lid); ?>" <?php echo $lid === $selected ? 'checked' : ''; ?> style="margin-right: 6px;" />
                            <strong><?php echo $esc($lvl['name']); ?></strong>
                            &mdash; <?php echo $esc($symbol . number_format((float) $lvl['dues_amount'], 2)); ?>
                            / <?php echo (int) $lvl['duration_months']; ?> <?php echo Text::_('MOD_CRMFUND_MONTHS'); ?>
                            <?php if (!empty($lvl['description'])) : ?>
                                <span style="display: block; font-size: 13px; color: #475569;"><?php echo $esc($lvl['description']); ?></span>
                            <?php endif; ?>
                        </label>
                    <?php endforeach; ?>
                </div>

                <?php if ($gateway === 'stripe' && $stripePk !== '') : ?>
                    <div style="margin-bottom: 16px;">
                        <label style="display: block; font-weight: 600; margin-bottom: 6px;"><?php echo Text::_('MOD_CRMFUND_CARD'); ?></label>
                        <div id="crmfund-card-element-<?php echo $modId; ?>" style="padding: 10px 12px; border: 1px solid #94a3b8; border-radius: 5px; background: #fff;"></div>
                        <div id="crmfund-card-errors-<?php echo $modId; ?>" style="color: #dc2626; font-size: 13px; margin-top: 6px;"></div>
                    </div>
                <?php elseif ($gateway === 'paypal_express') : ?>
                    <p style="font-size: 13px; color: #475569;"><?php echo Text::_('MOD_CRMFUND_PAYPAL_REDIRECT'); ?></p>
                <?php endif; ?>

                <input type="hidden" name="payment_method_token" id="crmfund-pm-token-<?php echo $modId; ?>" value="" />
                <input type="hidden" name="crmfund_module_id" value="<?php echo $modId; ?>" />
                <input type="hidden" name="crmfund_membership" value="1" />
                <?php echo HTMLHelper::_('form.token'); ?>

                <button type="submit" id="crmfund-submit-<?php echo $modId; ?>" class="btn btn-primary" style="width: 100%; padding: 10px; font-weight: 600;">
                    <?php echo Text::_('MOD_CRMFUND_PAY_JOIN'); ?>
                </button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if ($loggedIn && !empty($levels) && $gateway === 'stripe' && $stripePk !== '') : ?>
<script src="https://js.stripe.com/v3/"></script>
<script>
(function() {
    var stripe = Stripe(<?php echo json_encode($stripePk); ?>);
    var card = stripe.elements().create('card', { hidePostalCode: false });
    card.mount('#crmfund-card-element-<?php echo $modId; ?>');

    var form = document.getElementById('crmfund-form-<?php echo $modId; ?>');
    var errBox = document.getElementById('crmfund-card-errors-<?php echo $modId; ?>');
    var submitBtn = document.getElementById('crmfund-submit-<?php echo $modId; ?>');
    var tokenField = document.getElementById('crmfund-pm-token-<?php echo $modId; ?>');
    var billing = <?php echo json_encode(array('name' => trim($member['first_name'] . ' ' . $member['last_name']), 'email' => $member['email'])); ?>;

    form.addEventListener('submit', function(e) {
        if (tokenField.value !== '') {
            return;
        }
        e.preventDefault();
        errBox.textContent = '';
        submitBtn.disabled = true;

        stripe.createPaymentMethod({ type: 'card', card: card, billing_details: billing }).then(function(result) {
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
