<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Module\CrmfundDonate\Site\Dispatcher;

defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\HelperFactoryAwareInterface;
use Joomla\CMS\Helper\HelperFactoryAwareTrait;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;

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
        $data['fundInfo'] = $helper->getFundDisplayInfo($params);

        if ($params->get('mode', 'donate') === 'memberships') {
            return $this->membershipData($data, $helper, $params, $modId);
        }

        // Handle PayPal Express / 3DS redirect return or cancel for this module instance
        $cbAction = $input->getCmd('crmfund_cb', '');
        if ($cbAction !== '' && $input->getInt('crmfund_mod') === $modId) {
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
                    'payment_method_token' => $input->post->getString('payment_method_token', ''),
                );

                $result = $helper->submitDonation($params, $payload, $modId);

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
}