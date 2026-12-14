<?php

define('sugarEntry', true);

require __DIR__ . '/../manifest.php';
require __DIR__ . '/../custom/Extension/application/Ext/Language/en_us.fr_fundraising.php';
require __DIR__ . '/../modules/fr_Donations/CRMFundMenuInstaller.php';

function checkMenuFilter($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$expectedModules = array(
    'fr_Funds',
    'fr_Pledges',
    'fr_Donations',
    'fr_MembershipLevels',
    'fr_Memberships',
);

checkMenuFilter(
    CRMFundMenuInstaller::MODULES === $expectedModules,
    'CRMFund menu filter must contain every fundraising module'
);
checkMenuFilter(
    ($app_strings[CRMFundMenuInstaller::GROUP_LABEL] ?? '') === 'CRMFund',
    'CRMFund menu filter label must be installed'
);

$beansByModule = array();
foreach ($installdefs['beans'] as $bean) {
    $beansByModule[$bean['module']] = $bean;
}
foreach ($expectedModules as $module) {
    checkMenuFilter(
        isset($beansByModule[$module]) && $beansByModule[$module]['tab'] === true,
        $module . ' must be registered as an available SuiteCRM tab'
    );
}

$postInstall = file_get_contents(__DIR__ . '/../scripts/post_install.php');
checkMenuFilter(
    strpos($postInstall, 'CRMFundMenuInstaller::install()') !== false,
    'CRMFund menu filter must run from the post-install hook'
);

$originalCwd = getcwd();
$tempRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'crmfund-menu-' . bin2hex(random_bytes(5));
mkdir($tempRoot, 0775, true);
$GLOBALS['tabStructure'] = array(
    'LBL_GROUPTAB_ALL' => array(
        'label' => 'LBL_GROUPTAB_ALL',
        'modules' => array('Home', 'fr_Donations', 'Accounts'),
    ),
    'LBL_GROUPTAB_CRM_LEGACY' => array(
        'label' => 'LBL_GROUPTAB_CRM_LEGACY',
        'modules' => array('fr_Funds', 'Contacts'),
    ),
);

try {
    chdir($tempRoot);
    CRMFundMenuInstaller::install();
    $installed = $GLOBALS['tabStructure'];
    checkMenuFilter(
        ($installed[CRMFundMenuInstaller::GROUP_LABEL]['modules'] ?? array()) === $expectedModules,
        'Installed CRMFund filter has the wrong module order'
    );
    checkMenuFilter(
        ($installed['LBL_GROUPTAB_ALL']['modules'] ?? array()) === array('Home', 'Accounts'),
        'CRMFund modules must be removed from existing menu filters'
    );
    checkMenuFilter(
        ($installed['LBL_GROUPTAB_CRM_LEGACY']['modules'] ?? array()) === array('Contacts'),
        'CRMFund modules must be removed from legacy filters'
    );
    checkMenuFilter(
        is_file('custom/include/tabConfig.php'),
        'CRMFund filter must be persisted to SuiteCRM tab configuration'
    );
} finally {
    chdir($originalCwd);
    if (is_file($tempRoot . DIRECTORY_SEPARATOR . 'custom/include/tabConfig.php')) {
        unlink($tempRoot . DIRECTORY_SEPARATOR . 'custom/include/tabConfig.php');
    }
    if (is_dir($tempRoot . DIRECTORY_SEPARATOR . 'custom/include')) {
        rmdir($tempRoot . DIRECTORY_SEPARATOR . 'custom/include');
    }
    if (is_dir($tempRoot . DIRECTORY_SEPARATOR . 'custom')) {
        rmdir($tempRoot . DIRECTORY_SEPARATOR . 'custom');
    }
    if (is_dir($tempRoot)) {
        rmdir($tempRoot);
    }
}

echo "Module menu filter tests passed\n";
