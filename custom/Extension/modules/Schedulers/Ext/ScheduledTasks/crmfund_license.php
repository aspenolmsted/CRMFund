<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$job_strings[] = 'crmfundLicenseValidation';

function crmfundLicenseValidation()
{
    require_once 'modules/fr_Funds/CRMFundLicense.php';
    try {
        $license = new CRMFundLicense();
        $status = $license->refresh();
        if (!$license->isValid()) {
            $GLOBALS['log']->error('CRMFund license is not currently valid.');
        }
        if (in_array($status['status'], array('grace', 'unavailable'), true)) {
            $GLOBALS['log']->error('CRMFund license validation could not reach the SuiteCRM Store.');
            return false;
        }
        if (in_array($status['status'], array('invalid', 'over_limit'), true)) {
            $GLOBALS['log']->error('CRMFund license requires administrator attention.');
        }
        return true;
    } catch (Throwable $e) {
        $GLOBALS['log']->error('CRMFund license validation failed; check license configuration and PHP cURL.');
        return false;
    }
}
