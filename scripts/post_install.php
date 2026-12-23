<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

if (!function_exists('post_install')) {
    function post_install()
    {
        global $db;

        require_once 'modules/fr_Donations/CRMFundMenuInstaller.php';
        require_once 'modules/fr_Donations/CRMFundReportInstaller.php';

        echo CRMFundMenuInstaller::install() . PHP_EOL;
        fr_install_pdf_templates($db);
        $result = CRMFundReportInstaller::install();
        echo $result['message'] . PHP_EOL;

        $exists = $db->getOne("SELECT id FROM schedulers WHERE job = 'function::fr_expire_memberships' AND deleted = 0");
        if (!$exists) {
            $scheduler = BeanFactory::newBean('Schedulers');
            $scheduler->name = 'Expire Memberships';
            $scheduler->job = 'function::fr_expire_memberships';
            $scheduler->date_time_start = '2015-01-01 00:00:00';
            $scheduler->date_time_end = null;
            $scheduler->job_interval = '0::2::*::*::*';
            $scheduler->status = 'Active';
            $scheduler->catch_up = 0;
            $scheduler->save();
        }

        $exists = $db->getOne("SELECT id FROM schedulers WHERE job = 'function::crmfundLicenseValidation' AND deleted = 0");
        if ($exists) {
            return;
        }

        $scheduler = BeanFactory::newBean('Schedulers');
        $scheduler->name = 'CRMFund License Validation';
        $scheduler->job = 'function::crmfundLicenseValidation';
        $scheduler->date_time_start = '2015-01-01 00:00:00';
        $scheduler->date_time_end = null;
        $scheduler->job_interval = '0::3::*::*::*';
        $scheduler->status = 'Active';
        $scheduler->catch_up = 0;
        $scheduler->save();
    }
}

if (!function_exists('fr_install_pdf_templates')) {
function fr_install_pdf_templates($db)
{
    $head = '<p><strong>Thank you for your support!</strong></p>';
    $templates = [
        'fr_Donations' => [
            'name' => 'Donation Acknowledgement',
            'body' => $head . '<p>{DATE F j, Y}</p><p>Dear $contacts_first_name $contacts_last_name,</p>'
                . '<p>Thank you for your generous gift of $fr_donations_amount received on $fr_donations_date_received. '
                . 'Your donation is $fr_donations_tax_deductible_amount tax-deductible.</p>'
                . '<p>Reference: $fr_donations_name<br />Payment method: $fr_donations_payment_method</p>'
                . '<p>No goods or services were provided in exchange for this contribution unless otherwise noted.</p><p>With gratitude,</p>',
        ],
        'fr_Pledges' => [
            'name' => 'Pledge Acknowledgement',
            'body' => $head . '<p>{DATE F j, Y}</p><p>Dear $contacts_first_name $contacts_last_name,</p>'
                . '<p>Thank you for your pledge of $fr_pledges_total_commitment ($fr_pledges_name). '
                . 'We have recorded your commitment and will be in touch with payment details.</p><p>With gratitude,</p>',
        ],
        'fr_Memberships' => [
            'name' => 'Membership Renewal Notice',
            'body' => '<p>{DATE F j, Y}</p><p>Dear $contacts_first_name $contacts_last_name,</p>'
                . '<p>Your membership ($fr_memberships_name) is $fr_memberships_status and expires on $fr_memberships_expiration_date. '
                . 'Please renew to keep your membership benefits.</p><p>Thank you for your continued support.</p>',
        ],
    ];

    foreach ($templates as $module => $def) {
        $exists = $db->getOne("SELECT id FROM aos_pdf_templates WHERE type = '" . $db->quote($module) . "' AND deleted = 0");
        if ($exists) {
            continue;
        }
        $tpl = BeanFactory::newBean('AOS_PDF_Templates');
        $tpl->name = $def['name'];
        $tpl->type = $module;
        $tpl->active = 1;
        $tpl->description = $def['body'];
        $tpl->save();
    }
}
}
