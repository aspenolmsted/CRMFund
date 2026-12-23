<?php

$crmfundAdminOptions = array();
$crmfundAdminOptions['Administration']['crmfund_license'] = array(
    'Administration',
    'LBL_CRMFUND_LICENSE_TITLE',
    'LBL_CRMFUND_LICENSE_DESCRIPTION',
    './index.php?module=fr_Funds&action=LicenseSettings',
    'crmfund-license',
);
$admin_group_header[] = array(
    'LBL_CRMFUND_ADMIN_TITLE',
    '',
    false,
    $crmfundAdminOptions,
    'LBL_CRMFUND_ADMIN_DESCRIPTION',
);

if (!empty($GLOBALS['app']->headerDisplayed)) {
    $crmfundIconPath = 'modules/fr_Funds/images/license.svg';
    $crmfundIconData = @file_get_contents($crmfundIconPath);
    if ($crmfundIconData === false) {
        if (isset($GLOBALS['log']) && is_object($GLOBALS['log'])) {
            $GLOBALS['log']->error('Unable to load the CRMFund administration icon: ' . $crmfundIconPath);
        }
    } else {
        echo '<style>.admin-panel .suitepicon-admin-crmfund-license{display:inline-block;width:30px;height:30px;vertical-align:middle;background:url(data:image/svg+xml;base64,'
            . base64_encode($crmfundIconData)
            . ') center/contain no-repeat}.admin-panel .suitepicon-admin-crmfund-license::before{content:none}</style>';
    }
    unset($crmfundIconPath, $crmfundIconData);
}
