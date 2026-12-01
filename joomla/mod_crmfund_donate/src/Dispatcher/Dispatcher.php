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
                $data['errorMessage'] = 'Donation payment was cancelled.';
                return $data;
            }

            if ($cbAction === 'return' && $donationId !== '') {
                try {
                    $amount = (float) $input->getString('amount', '0');
                    $donor = $input->getString('donor', 'Donor');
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
                $data['errorMessage'] = 'Invalid security token. Please refresh and try again.';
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
}