<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

$modId = (int) $module->id;
$presetsRaw = explode(',', (string) $params->get('preset_amounts', '25,50,100,250,500'));
$presets = array();
foreach ($presetsRaw as $p) {
    $val = (float) trim($p);
    if ($val > 0) {
        $presets[] = $val;
    }
}

$fundName = !empty($fundInfo['name']) ? $fundInfo['name'] : Text::_('MOD_CRMFUND_DESIGNATED_FUND');
$fundDesc = !empty($fundInfo['description']) ? $fundInfo['description'] : '';
$gateway  = (string) $params->get('payment_gateway', 'none');
$stripePk = trim((string) $params->get('stripe_publishable_key', ''));

if ($params->get('mode', 'donate') === 'memberships') {
    require __DIR__ . '/memberships.php';

    return;
}

if ($params->get('mode', 'donate') === 'mygiving') {
    require __DIR__ . '/mygiving.php';

    return;
}
?>
<?php if (empty($subscriptionAuth)) : ?>
<div class="mod-crmfund-donate" style="max-width: 560px; margin: 0 auto; padding: 22px; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);">
    <h3 style="margin-top: 0; margin-bottom: 6px; color: #0f172a;">
        <?php echo htmlspecialchars($fundName, ENT_QUOTES, 'UTF-8'); ?>
    </h3>

    <?php if ($fundDesc !== '') : ?>
        <p style="color: #475569; font-size: 14px; margin-bottom: 14px;">
            <?php echo htmlspecialchars($fundDesc, ENT_QUOTES, 'UTF-8'); ?>
        </p>
    <?php endif; ?>

    <?php if (!empty($errorMessage)) : ?>
        <div style="padding: 12px; margin-bottom: 16px; background: #fef2f2; border: 1px solid #ef4444; color: #991b1b; border-radius: 6px; font-size: 14px;">
            <?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($confirmation)) : ?>
        <div style="padding: 16px; margin-bottom: 16px; background: #ecfdf5; border: 1px solid #10b981; color: #065f46; border-radius: 6px;">
            <strong><?php echo Text::_('MOD_CRMFUND_THANK_YOU'); ?>, <?php echo htmlspecialchars($confirmation['donor'], ENT_QUOTES, 'UTF-8'); ?>!</strong>
            <p style="margin: 6px 0 0 0; font-size: 14px;">
                <?php
                $freqKey = ($confirmation['frequency'] ?? '') === 'Monthly Recurring'
                    ? 'MOD_CRMFUND_FREQ_MONTHLY'
                    : 'MOD_CRMFUND_FREQ_ONETIME';
                echo Text::sprintf(
                    'MOD_CRMFUND_CONFIRMATION',
                    Text::_($freqKey),
                    '$' . number_format((float) $confirmation['amount'], 2),
                    htmlspecialchars($confirmation['fund_name'], ENT_QUOTES, 'UTF-8'),
                    htmlspecialchars($confirmation['id'], ENT_QUOTES, 'UTF-8')
                );
                ?>
            </p>
        </div>
    <?php endif; ?>

    <form id="crmfund-form-<?php echo $modId; ?>" action="<?php echo htmlspecialchars(Uri::getInstance()->toString(array('scheme', 'host', 'port', 'path')), ENT_QUOTES, 'UTF-8'); ?>" method="post">
        <div style="margin-bottom: 14px;">
            <label style="display: block; font-weight: 600; margin-bottom: 6px;"><?php echo Text::_('MOD_CRMFUND_SELECT_AMOUNT'); ?></label>
            <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 10px;">
                <?php foreach ($presets as $idx => $amt) : ?>
                    <label style="cursor: pointer; margin: 0;">
                        <input type="radio"
                               name="preset_amount"
                               value="<?php echo $amt; ?>"
                               <?php echo $idx === 1 ? 'checked' : ''; ?>
                               onclick="document.getElementById('custom_amount_<?php echo $modId; ?>').value='';"
                               style="margin-right: 4px;" />
                        <span style="display: inline-block; padding: 6px 12px; border: 1px solid #94a3b8; border-radius: 5px; font-weight: 600;">
                            $<?php echo number_format($amt, 0); ?>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
            <input type="number"
                   step="0.01"
                   min="1"
                   name="custom_amount"
                   id="custom_amount_<?php echo $modId; ?>"
                   placeholder="<?php echo Text::_('MOD_CRMFUND_CUSTOM_AMOUNT'); ?>"
                   class="form-control"
                   style="width: 100%; padding: 8px;" />
        </div>

        <div style="margin-bottom: 14px;">
            <label style="cursor: pointer; font-size: 14px;">
                <input type="checkbox" name="is_recurring" id="is_recurring_<?php echo $modId; ?>" value="1" style="margin-right: 6px;"
                       onchange="document.getElementById('recurring_frequency_<?php echo $modId; ?>').disabled = !this.checked;" />
                <?php echo Text::_('MOD_CRMFUND_RECURRING'); ?>
            </label>
            <select name="recurring_frequency" id="recurring_frequency_<?php echo $modId; ?>" class="form-control" disabled
                    style="display: inline-block; width: auto; margin-left: 8px; padding: 6px; font-size: 14px;">
                <option value="monthly"><?php echo Text::_('MOD_CRMFUND_FREQ_MONTHLY_OPT'); ?></option>
                <option value="quarterly"><?php echo Text::_('MOD_CRMFUND_FREQ_QUARTERLY'); ?></option>
                <option value="yearly"><?php echo Text::_('MOD_CRMFUND_FREQ_YEARLY'); ?></option>
            </select>
            <div style="font-size: 12px; color: #64748b; margin-top: 4px;">
                <?php echo Text::_('MOD_CRMFUND_RECURRING_NOTE'); ?>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
            <div>
                <label for="first_name_<?php echo $modId; ?>" style="font-weight: 600;"><?php echo Text::_('MOD_CRMFUND_FIRST_NAME'); ?></label>
                <input type="text" name="first_name" id="first_name_<?php echo $modId; ?>" class="form-control" required style="width: 100%; padding: 8px;" />
            </div>
            <div>
                <label for="last_name_<?php echo $modId; ?>" style="font-weight: 600;"><?php echo Text::_('MOD_CRMFUND_LAST_NAME'); ?></label>
                <input type="text" name="last_name" id="last_name_<?php echo $modId; ?>" class="form-control" required style="width: 100%; padding: 8px;" />
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
            <div>
                <label for="email_<?php echo $modId; ?>" style="font-weight: 600;"><?php echo Text::_('MOD_CRMFUND_EMAIL'); ?></label>
                <input type="email" name="email" id="email_<?php echo $modId; ?>" class="form-control" required style="width: 100%; padding: 8px;" />
            </div>
            <div>
                <label for="phone_<?php echo $modId; ?>" style="font-weight: 600;"><?php echo Text::_('MOD_CRMFUND_PHONE'); ?></label>
                <input type="text" name="phone" id="phone_<?php echo $modId; ?>" class="form-control" style="width: 100%; padding: 8px;" />
            </div>
        </div>

        <div style="margin-bottom: 16px;">
            <label for="tribute_<?php echo $modId; ?>" style="font-weight: 600;"><?php echo Text::_('MOD_CRMFUND_TRIBUTE'); ?></label>
            <input type="text" name="tribute" id="tribute_<?php echo $modId; ?>" class="form-control" style="width: 100%; padding: 8px;" />
        </div>

        <?php if ($gateway === 'stripe' && $stripePk !== '') : ?>
            <div style="margin-bottom: 16px;">
                <label style="display: block; font-weight: 600; margin-bottom: 6px;"><?php echo Text::_('MOD_CRMFUND_CARD'); ?></label>
                <div id="crmfund-card-element-<?php echo $modId; ?>" style="padding: 10px 12px; border: 1px solid #94a3b8; border-radius: 5px; background: #fff;"></div>
                <div id="crmfund-card-errors-<?php echo $modId; ?>" style="color: #dc2626; font-size: 13px; margin-top: 6px;"></div>
            </div>
        <?php elseif ($gateway === 'paypal_express') : ?>
            <p style="font-size: 13px; color: #475569; margin-bottom: 14px;">
                <?php echo Text::_('MOD_CRMFUND_PAYPAL_REDIRECT'); ?>
            </p>
        <?php endif; ?>

        <input type="hidden" name="payment_method_token" id="crmfund-pm-token-<?php echo $modId; ?>" value="" />
        <input type="hidden" name="crmfund_module_id" value="<?php echo $modId; ?>" />
        <?php echo HTMLHelper::_('form.token'); ?>

        <button type="submit" id="crmfund-submit-<?php echo $modId; ?>" class="btn btn-primary" style="width: 100%; padding: 10px; font-weight: 600;">
            <?php echo Text::_('MOD_CRMFUND_DONATE_TO'); ?> <?php echo htmlspecialchars($fundName, ENT_QUOTES, 'UTF-8'); ?>
        </button>
    </form>
</div>
<?php endif; ?>

<?php if (!empty($subscriptionAuth) && !empty($subscriptionAuth['subscription_client_secret'])) : ?>
<div class="mod-crmfund-donate" style="max-width: 560px; margin: 0 auto; padding: 22px; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px;">
    <p id="crmfund-sub-status" style="text-align:center;"><?php echo Text::_('MOD_CRMFUND_CONFIRMING_RECURRING'); ?></p>
    <p style="text-align:center;"><a id="crmfund-sub-retry" href="?crmfund_sub_done=1&crmfund_mod=<?php echo $modId; ?>" style="display:none;"><?php echo Text::_('MOD_CRMFUND_CONTINUE'); ?></a></p>
</div>
<script src="https://js.stripe.com/v3/"></script>
<script>
(function() {
    var stripe = Stripe(<?php echo json_encode($stripePk); ?>);
    stripe.confirmCardPayment(<?php echo json_encode((string) $subscriptionAuth['subscription_client_secret']); ?>).then(function(r) {
        if (r.error) {
            document.getElementById('crmfund-sub-status').textContent = r.error.message;
            document.getElementById('crmfund-sub-retry').style.display = 'inline';
        } else {
            window.location.href = '?crmfund_sub_done=1&crmfund_mod=<?php echo $modId; ?>';
        }
    });
})();
</script>
<?php endif; ?>

<?php if (empty($subscriptionAuth) && $gateway === 'stripe' && $stripePk !== '') : ?>
<script src="https://js.stripe.com/v3/"></script>
<script>
(function() {
    var stripe = Stripe(<?php echo json_encode($stripePk); ?>);
    var elements = stripe.elements();
    var card = elements.create('card', { hidePostalCode: false });
    card.mount('#crmfund-card-element-<?php echo $modId; ?>');

    var form = document.getElementById('crmfund-form-<?php echo $modId; ?>');
    var errBox = document.getElementById('crmfund-card-errors-<?php echo $modId; ?>');
    var submitBtn = document.getElementById('crmfund-submit-<?php echo $modId; ?>');

    form.addEventListener('submit', function(e) {
        if (document.getElementById('crmfund-pm-token-<?php echo $modId; ?>').value !== '') {
            return;
        }
        e.preventDefault();
        errBox.textContent = '';
        submitBtn.disabled = true;

        var fullName = (document.getElementById('first_name_<?php echo $modId; ?>').value + ' ' +
                        document.getElementById('last_name_<?php echo $modId; ?>').value).trim();
        var email = document.getElementById('email_<?php echo $modId; ?>').value.trim();

        stripe.createPaymentMethod({
            type: 'card',
            card: card,
            billing_details: { name: fullName, email: email }
        }).then(function(result) {
            if (result.error) {
                errBox.textContent = result.error.message;
                submitBtn.disabled = false;
            } else {
                document.getElementById('crmfund-pm-token-<?php echo $modId; ?>').value = result.paymentMethod.id;
                form.submit();
            }
        });
    });
})();
</script>
<?php endif; ?>