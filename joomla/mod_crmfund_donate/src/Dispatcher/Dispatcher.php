<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Module\CrmfundDonate\Site\Dispatcher;

defined('_JEXEC') or die;

use Alliance\Library\CrmPayments\PaymentGatewayService;
use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\HelperFactoryAwareInterface;
use Joomla\CMS\Helper\HelperFactoryAwareTrait;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

class Dispatcher extends AbstractModuleDispatcher implements HelperFactoryAwareInterface
{
    use HelperFactoryAwareTrait;

    protected function getLayoutData(): array
    {
        $data = parent::getLayoutData();
        $params = $data['params'];
        $app = Factory::getApplication();
        $input = $app->input;
        $modId = (int) $this->module->id;

        $helper = $this->getHelperFactory()->getHelper('CrmFundHelper');

        $data['confirmation'] = null;
        $data['errorMessage'] = null;
        $data['subscriptionAuth'] = null;
        $data['fundInfo'] = $helper->getFundDisplayInfo($params);

        // Recurring subscription confirmed client-side: mark the contact's
        // recurring gift Active and show the thank-you state.
        if ($input->getCmd('crmfund_sub_done', '') !== '' && $input->getInt('crmfund_mod') === $modId) {
            $pending = $app->getSession()->get('crmfund_sub_' . $modId, null);
            $app->getSession()->clear('crmfund_sub_' . $modId);
            if (is_array($pending) && !empty($pending['contact_id'])) {
                try {
                    $helper->updateRecurring($params, (string) $pending['contact_id'], array(
                        'recurring_status'   => 'Active',
                        'recurring_end_date' => '',
                    ));
                } catch (\Throwable $e) {
                    // Status sync is best-effort; the Stripe webhook is authoritative.
                }
                $data['confirmation'] = $pending;
            } else {
                $data['errorMessage'] = Text::_('MOD_CRMFUND_ERR_SUBSCRIPTION_EXPIRED');
            }
            return $data;
        }

        if ($params->get('mode', 'donate') === 'memberships') {
            return $this->membershipData($data, $helper, $params, $modId);
        }

        if ($params->get('mode', 'donate') === 'mygiving') {
            return $this->myGivingData($data, $helper, $params);
        }

        // Handle PayPal Express / 3DS redirect return or cancel for this module instance
        $cbAction = $input->getCmd('crmfund_cb', '');
        if ($cbAction !== '' && $input->getInt('crmfund_mod') === $modId) {

            // PayPal subscription approval return/cancel (pending signup is
            // held in the session; PayPal appends subscription_id on return).
            if (in_array($cbAction, array('sub_return', 'sub_cancel'), true)) {
                $session = $app->getSession();
                $pending = $session->get('crmfund_sub_' . $modId, null);
                if (!is_array($pending) || empty($pending['contact_id'])) {
                    $data['errorMessage'] = Text::_('MOD_CRMFUND_ERR_SUBSCRIPTION_EXPIRED');

                    return $data;
                }

                if ($cbAction === 'sub_cancel') {
                    $session->clear('crmfund_sub_' . $modId);
                    try {
                        $helper->cancelPayPalSubscriptionSignup($params, $pending);
                    } catch (\Throwable $e) {
                        // Best-effort cleanup.
                    }
                    $data['errorMessage'] = Text::_('MOD_CRMFUND_ERR_SUBSCRIPTION_CANCELLED');

                    return $data;
                }

                $subId = preg_replace('/[^A-Za-z0-9\-]/', '', $input->getString('subscription_id', ''));
                if ($subId === '') {
                    $subId = preg_replace('/[^A-Za-z0-9\-]/', '', $input->getString('token', ''));
                }
                try {
                    $data['confirmation'] = $helper->completePayPalSubscriptionReturn($params, $pending, $subId);
                    $session->clear('crmfund_sub_' . $modId);
                } catch (\Throwable $e) {
                    $data['errorMessage'] = $e->getMessage();
                }

                return $data;
            }

            $donationId = preg_replace('/[^a-zA-Z0-9\-]/', '', $input->getString('donation_id', ''));
            if ($cbAction === 'cancel') {
                if ($donationId !== '') {
                    try {
                        $helper->updateDonationStatus($params, $donationId, 'Cancelled', '', 'Donor cancelled checkout.');
                    } catch (\Throwable $e) {
                        // Ignore cleanup error
                    }
                }
                $data['errorMessage'] = Text::_('MOD_CRMFUND_ERR_DONATION_CANCELLED');
                return $data;
            }

            if ($cbAction === 'return' && $donationId !== '') {
                try {
                    $amount = (float) $input->getString('amount', '0');
                    $donor = $input->getString('donor', Text::_('MOD_CRMFUND_DONOR'));
                    $freq = $input->getString('freq', 'One-Time');
                    $data['confirmation'] = $helper->completeRedirectDonation($params, $donationId, $amount, $donor, $freq);
                } catch (\Throwable $e) {
                    $data['errorMessage'] = $e->getMessage();
                }
                return $data;
            }
        }

        // Handle initial POST submission
        if ($input->getMethod() === 'POST' && $input->getInt('crmfund_module_id') === $modId) {
            if (!Session::checkToken()) {
                $data['errorMessage'] = Text::_('MOD_CRMFUND_ERR_TOKEN');
                return $data;
            }

            try {
                $amount = (float) $input->post->getString('custom_amount', '');
                if ($amount <= 0) {
                    $amount = (float) $input->post->getString('preset_amount', '0');
                }

                $payload = array(
                    'amount'               => $amount,
                    'first_name'           => $input->post->getString('first_name', ''),
                    'last_name'            => $input->post->getString('last_name', ''),
                    'email'                => $input->post->getString('email', ''),
                    'phone'                => $input->post->getString('phone', ''),
                    'tribute'              => $input->post->getString('tribute', ''),
                    'is_recurring'         => $input->post->getInt('is_recurring', 0),
                    'recurring_frequency'  => $input->post->getString('recurring_frequency', 'monthly'),
                    'payment_method_token' => $input->post->getString('payment_method_token', ''),
                );

                $result = $helper->submitDonation($params, $payload, $modId);

                if (!empty($result['subscription_client_secret'])) {
                    // Recurring gift awaiting card confirmation — stash the
                    // pending subscription server-side; the template runs
                    // confirmCardPayment and returns via crmfund_sub_done.
                    $app->getSession()->set('crmfund_sub_' . $modId, $result);
                    $data['subscriptionAuth'] = $result;
                    return $data;
                }

                if (!empty($result['redirect_url'])) {
                    $app->redirect($result['redirect_url']);
                }

                $data['confirmation'] = $result;
            } catch (\Throwable $e) {
                $data['errorMessage'] = $e->getMessage();
            }
        }

        return $data;
    }

    private function membershipData(array $data, $helper, $params, int $modId): array
    {
        $app = Factory::getApplication();
        $input = $app->input;
        $user = $app->getIdentity();

        $data['mode'] = 'memberships';
        $data['loggedIn'] = $user && !$user->guest;
        $data['levels'] = array();
        $data['memberships'] = array();
        $data['allLevels'] = array();
        $data['renewLevel'] = preg_replace('/[^a-zA-Z0-9\-]/', '', $input->getString('crmfund_renew', ''));

        if (!$data['loggedIn']) {
            return $data;
        }

        $parts = preg_split('/\s+/', trim((string) $user->name), 2);
        $member = array(
            'first_name' => $parts[0] !== '' ? $parts[0] : Text::_('MOD_CRMFUND_MEMBER'),
            'last_name'  => $parts[1] ?? $parts[0],
            'email'      => (string) $user->email,
        );
        $data['member'] = $member;

        try {
            $contactId = $helper->findContactId($params, $member['email']);
            $cbAction = $input->getCmd('crmfund_cb', '');
            $membershipId = preg_replace('/[^a-zA-Z0-9\-]/', '', $input->getString('membership_id', ''));

            if ($cbAction !== '' && $input->getInt('crmfund_mod') === $modId && $membershipId !== '') {
                try {
                    if ($contactId === null) {
                        throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_NO_MEMBERSHIP_RECORD'));
                    }
                    if ($cbAction === 'mcancel') {
                        $helper->cancelMembershipPurchase($params, $membershipId, $contactId);
                        $data['errorMessage'] = Text::_('MOD_CRMFUND_ERR_MEMBERSHIP_CANCELLED');
                    } elseif ($cbAction === 'mreturn') {
                        $data['confirmation'] = $helper->completeMembershipRedirect($params, $membershipId, $contactId, $member['first_name'] . ' ' . $member['last_name']);
                    }
                } catch (\Throwable $e) {
                    $data['errorMessage'] = $e->getMessage();
                }
            }

            if ($input->getMethod() === 'POST' && $input->getInt('crmfund_module_id') === $modId && $input->post->getString('crmfund_membership', '') !== '') {
                if (!Session::checkToken()) {
                    $data['errorMessage'] = Text::_('MOD_CRMFUND_ERR_TOKEN');
                } else {
                    try {
                        $result = $helper->purchaseMembership(
                            $params,
                            $member,
                            $input->post->getString('level_id', ''),
                            $input->post->getString('payment_method_token', ''),
                            $modId
                        );

                        if (!empty($result['redirect_url'])) {
                            $app->redirect($result['redirect_url']);
                        }

                        $data['confirmation'] = $result;
                        $contactId = $contactId ?? $helper->findContactId($params, $member['email']);
                    } catch (\Throwable $e) {
                        $data['errorMessage'] = $e->getMessage();
                    }
                }
            }

            $data['allLevels'] = $helper->getLevels($params, false);
            $data['levels'] = array_filter($data['allLevels'], static fn($l) => ($l['level_status'] ?? '') === 'Active');
            $data['memberships'] = $contactId !== null ? $helper->getMemberships($params, $contactId) : array();
        } catch (\Throwable $e) {
            $data['errorMessage'] = $data['errorMessage'] ?? $e->getMessage();
        }

        return $data;
    }

    private function myGivingData(array $data, $helper, $params): array
    {
        $app   = Factory::getApplication();
        $input = $app->input;
        $user  = $app->getIdentity();

        $data['mode']        = 'mygiving';
        $data['loggedIn']    = $user && !$user->guest;
        $data['member']      = null;
        $data['contactId']   = null;
        $data['donations']   = array();
        $data['memberships'] = array();
        $data['levels']      = array();
        $data['receiptUrls'] = array();
        $data['recurring']   = array();
        $data['billingPortalUrl'] = '';
        $data['notice']      = null;

        if (!$data['loggedIn']) {
            return $data;
        }

        $parts = preg_split('/\s+/', trim((string) $user->name), 2);
        $data['member'] = array(
            'first_name' => $parts[0] !== '' ? $parts[0] : Text::_('MOD_CRMFUND_MEMBER'),
            'last_name'  => $parts[1] ?? $parts[0],
            'email'      => (string) $user->email,
        );

        $memberEmail = (string) $user->email;

        try {
            $contactId = $helper->findContactId($params, $memberEmail);
            $data['contactId'] = $contactId;

            // Donor self-service recurring-gift actions.
            $op = $input->post->getCmd('crmfund_recurring_op', '');
            if ($input->getMethod() === 'POST' && $op !== '' && $contactId !== null) {
                if (!Session::checkToken()) {
                    $data['errorMessage'] = Text::_('MOD_CRMFUND_ERR_TOKEN');
                } else {
                    $this->handleRecurringAction($helper, $params, $contactId, $op, $data);
                }
            }

            if ($contactId !== null) {
                $data['donations']   = $helper->getDonations($params, $contactId);
                $data['memberships'] = $helper->getMemberships($params, $contactId);
                $data['levels']      = $helper->getLevels($params, false);
                $data['recurring']   = $helper->getRecurring($params, $contactId);

                $recurringStatus = (string) ($data['recurring']['recurring_status'] ?? '');
                if ($recurringStatus !== '' && $recurringStatus !== 'Canceled'
                    && (string) ($data['recurring']['recurring_gateway'] ?? '') === 'stripe'
                    && (string) ($data['recurring']['gateway_customer_id'] ?? '') !== '') {
                    $cache = Factory::getCache();
                    $cacheKey = 'crmfund_bpu_' . md5($contactId);
                    $data['billingPortalUrl'] = (string) $cache->get($cacheKey);
                    if ($data['billingPortalUrl'] === '') {
                        try {
                            $data['billingPortalUrl'] = (new PaymentGatewayService())->billingPortalUrl(
                                $params,
                                (string) $data['recurring']['gateway_customer_id'],
                                Uri::getInstance()->toString(array('scheme', 'host', 'port', 'path'))
                            );
                            if ($data['billingPortalUrl'] !== '') {
                                $cache->store($data['billingPortalUrl'], $cacheKey, 'mod_crmfund_donate', 3600);
                            }
                        } catch (\Throwable $e) {
                            // Portal link is optional.
                        }
                    }
                }

                foreach ($data['donations'] as $row) {
                    $status = (string) ($row['status'] ?? '');
                    if ($status !== '' && $status !== 'Completed') {
                        continue;
                    }
                    $giftDate = (string) ($row['date_received'] ?? '') !== '' ? (string) $row['date_received'] : (string) ($row['date_entered'] ?? '');
                    $year     = (int) substr($giftDate, 0, 4);
                    if ($year >= 1990 && !isset($data['receiptUrls'][$year])) {
                        $data['receiptUrls'][$year] = $helper->receiptUrl($params, $contactId, $year);
                    }
                }
                krsort($data['receiptUrls']);
            }
        } catch (\Throwable $e) {
            $data['errorMessage'] = $e->getMessage();
        }

        return $data;
    }

    /** Executes a donor self-service recurring-gift action for the given contact. */
    private function handleRecurringAction($helper, $params, string $contactId, string $op, array &$data): void
    {
        try {
            $recurring = $helper->getRecurring($params, $contactId);
            $subId     = (string) ($recurring['gateway_subscription_id'] ?? '');
            $gateway   = (string) ($recurring['recurring_gateway'] ?? '');
            $status    = (string) ($recurring['recurring_status'] ?? '');

            if (!in_array($gateway, array('stripe', 'paypal'), true) || $subId === '') {
                throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_NO_RECURRING'));
            }

            $service = new PaymentGatewayService();

            // PayPal subscriptions: suspend/activate/cancel via the REST API.
            // PayPal has no billing portal or cancel-at-period-end.
            if ($gateway === 'paypal') {
                if ($op === 'portal') {
                    throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_PAYPAL_PORTAL'));
                }
                if ($op === 'cancel' && in_array($status, array('Active', 'Pending', 'Paused'), true)) {
                    if ($status !== 'Pending') {
                        $sub = $service->cancelPayPalSubscription($params, $subId);
                        if (!empty($sub['error'])) {
                            throw new \RuntimeException((string) ($sub['error']['message'] ?? Text::_('MOD_CRMFUND_ERR_RECURRING_ACTION')));
                        }
                    }
                    $helper->updateRecurring($params, $contactId, array(
                        'recurring_status'   => 'Canceled',
                        'recurring_end_date' => date('Y-m-d'),
                    ));
                    $data['notice'] = Text::_('MOD_CRMFUND_NOTICE_RECURRING_PAYPAL_CANCELLED');
                } elseif ($op === 'pause' && $status === 'Active') {
                    $sub = $service->suspendPayPalSubscription($params, $subId);
                    if (!empty($sub['error'])) {
                        throw new \RuntimeException((string) ($sub['error']['message'] ?? Text::_('MOD_CRMFUND_ERR_RECURRING_ACTION')));
                    }
                    $helper->updateRecurring($params, $contactId, array('recurring_status' => 'Paused'));
                    $data['notice'] = Text::_('MOD_CRMFUND_NOTICE_RECURRING_PAUSED');
                } elseif ($op === 'resume' && $status === 'Paused') {
                    $sub = $service->activatePayPalSubscription($params, $subId);
                    if (!empty($sub['error'])) {
                        throw new \RuntimeException((string) ($sub['error']['message'] ?? Text::_('MOD_CRMFUND_ERR_RECURRING_ACTION')));
                    }
                    $helper->updateRecurring($params, $contactId, array(
                        'recurring_status'   => 'Active',
                        'recurring_end_date' => '',
                    ));
                    $data['notice'] = Text::_('MOD_CRMFUND_NOTICE_RECURRING_ACTIVE');
                } else {
                    $data['errorMessage'] = Text::_('MOD_CRMFUND_ERR_RECURRING_ACTION');
                }

                return;
            }

            if ($op === 'portal') {
                $url = $service->billingPortalUrl(
                    $params,
                    (string) ($recurring['gateway_customer_id'] ?? ''),
                    Uri::getInstance()->toString()
                );
                if ($url === '') {
                    throw new \RuntimeException(Text::_('MOD_CRMFUND_ERR_BILLING_PORTAL'));
                }
                Factory::getApplication()->redirect($url);

                return;
            }

            if ($op === 'cancel' && in_array($status, array('Active', 'Pending', 'Paused'), true)) {
                $sub = $service->cancelSubscription($params, $subId);
                if (!empty($sub['error'])) {
                    throw new \RuntimeException((string) ($sub['error']['message'] ?? Text::_('MOD_CRMFUND_ERR_RECURRING_ACTION')));
                }
                $end = !empty($sub['cancel_at']) ? date('Y-m-d', (int) $sub['cancel_at'])
                    : (!empty($sub['current_period_end']) ? date('Y-m-d', (int) $sub['current_period_end']) : '');
                $helper->updateRecurring($params, $contactId, array(
                    'recurring_status'   => 'Canceling',
                    'recurring_end_date' => $end,
                ));
                $data['notice'] = Text::_('MOD_CRMFUND_NOTICE_RECURRING_CANCELING');
            } elseif ($op === 'pause' && $status === 'Active') {
                $sub = $service->setSubscriptionPaused($params, $subId, true);
                if (!empty($sub['error'])) {
                    throw new \RuntimeException((string) ($sub['error']['message'] ?? Text::_('MOD_CRMFUND_ERR_RECURRING_ACTION')));
                }
                $helper->updateRecurring($params, $contactId, array('recurring_status' => 'Paused'));
                $data['notice'] = Text::_('MOD_CRMFUND_NOTICE_RECURRING_PAUSED');
            } elseif ($op === 'resume' && in_array($status, array('Paused', 'Canceling'), true)) {
                $sub = $status === 'Canceling'
                    ? $service->setCancelAtPeriodEnd($params, $subId, false)
                    : $service->setSubscriptionPaused($params, $subId, false);
                if (!empty($sub['error'])) {
                    throw new \RuntimeException((string) ($sub['error']['message'] ?? Text::_('MOD_CRMFUND_ERR_RECURRING_ACTION')));
                }
                $helper->updateRecurring($params, $contactId, array(
                    'recurring_status'   => 'Active',
                    'recurring_end_date' => '',
                ));
                $data['notice'] = Text::_('MOD_CRMFUND_NOTICE_RECURRING_ACTIVE');
            } else {
                $data['errorMessage'] = Text::_('MOD_CRMFUND_ERR_RECURRING_ACTION');
            }
        } catch (\Throwable $e) {
            $data['errorMessage'] = $e->getMessage();
        }
    }
}