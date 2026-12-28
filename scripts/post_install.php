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
        fr_install_tax_receipt_button();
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
        'fr_TaxReceipts' => [
            'name' => 'Tax Receipt',
            'body' => '<p>{DATE F j, Y}</p><p>Dear $contacts_first_name $contacts_last_name,</p>'
                . '<p>This letter acknowledges your charitable contributions to {ORGANIZATION_NAME} '
                . 'received during the {TAX_YEAR} tax year.</p>'
                . '{DONATIONS_TABLE}'
                . '<p>Total contributions: {TOTAL_AMOUNT}<br />'
                . 'Total tax-deductible amount: {TOTAL_TAX_DEDUCTIBLE}</p>'
                . '<p>No goods or services were provided in exchange for these contributions unless otherwise noted.</p>'
                . '<p>With gratitude,</p>',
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

if (!function_exists('fr_install_tax_receipt_button')) {
/**
 * Adds the "Tax Receipts" button to the Contacts detail view.
 * SuiteCRM has no DetailViewDefs extension type, so the button is merged into
 * custom/modules/Contacts/metadata/detailviewdefs.php directly. Existing
 * Studio customizations are preserved: the button entry is appended if the
 * file already exists, or a file layering on the core defs is created.
 */
function fr_install_tax_receipt_button()
{
    $file = 'custom/modules/Contacts/metadata/detailviewdefs.php';
    $button = "\n\$viewdefs['Contacts']['DetailView']['templateMeta']['form']['buttons']['FR_TAX_RECEIPTS'] = [\n"
        . "    'customCode' => '<a class=\"button\" href=\"index.php?entryPoint=frTaxReceipt&contact_id={\$fields.id.value}&task=form\">{\$MOD.LBL_TAX_RECEIPTS}</a>',\n"
        . "];\n";

    if (is_file($file)) {
        $contents = (string) file_get_contents($file);
        if (strpos($contents, 'FR_TAX_RECEIPTS') !== false) {
            return;
        }
        if (file_put_contents($file, $button, FILE_APPEND | LOCK_EX) === false) {
            echo 'CRMFund: unable to add the Tax Receipts button to the Contacts detail view; add it manually.' . PHP_EOL;
        }
        return;
    }

    $directory = dirname($file);
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        echo 'CRMFund: unable to create the Contacts metadata directory for the Tax Receipts button.' . PHP_EOL;
        return;
    }

    $contents = "<?php\n\n"
        . "// CRMFund: adds the \"Tax Receipts\" button to the Contacts detail view.\n"
        . "require_once 'modules/Contacts/metadata/detailviewdefs.php';\n"
        . $button;
    if (file_put_contents($file, $contents, LOCK_EX) === false) {
        echo 'CRMFund: unable to write the Contacts detail view Tax Receipts button.' . PHP_EOL;
    }
}
}
