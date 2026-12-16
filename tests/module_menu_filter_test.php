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
checkMenuFilter(
    in_array('<basepath>/scripts/post_install.php', $installdefs['post_execute'] ?? array(), true),
    'Post-install script must be registered in the manifest'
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
    'LBL_GROUPTAB_EMPTY' => array(
        'label' => 'LBL_GROUPTAB_EMPTY',
        'modules' => array('fr_Pledges'),
    ),
    'LBL_GROUPTAB_CRMEVENT' => array(
        'label' => 'LBL_GROUPTAB_CRMEVENT',
        'modules' => array('ev_Programs', 'ev_Registrations', 'fr_Funds'),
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
    checkMenuFilter(
        isset($installed['LBL_GROUPTAB_EMPTY']) && $installed['LBL_GROUPTAB_EMPTY']['modules'] === array(),
        'Empty menu groups must be preserved'
    );
    checkMenuFilter(
        ($installed['LBL_GROUPTAB_CRMEVENT']['modules'] ?? array()) === array('ev_Programs', 'ev_Registrations'),
        'Installing CRMFund must preserve the CRMEvent menu and remove fundraising duplicates'
    );
    CRMFundMenuInstaller::install();
    checkMenuFilter(
        $GLOBALS['tabStructure'] === $installed,
        'Reinstalling the menu must preserve existing groups'
    );

    $GLOBALS['tabStructure'] = array(
        'LBL_GROUPTAB_BASE' => array(
            'label' => 'LBL_GROUPTAB_BASE',
            'modules' => array('Home', 'fr_Donations', 'Accounts'),
        ),
        'LBL_GROUPTAB_NEW' => array(
            'label' => 'LBL_GROUPTAB_NEW',
            'modules' => array('Calendar', 'fr_Funds'),
        ),
    );
    include 'custom/include/tabConfig.php';
    checkMenuFilter(
        ($GLOBALS['tabStructure']['LBL_GROUPTAB_BASE']['modules'] ?? array()) === array('Home', 'Accounts')
            && ($GLOBALS['tabStructure']['LBL_GROUPTAB_NEW']['modules'] ?? array()) === array('Calendar')
            && ($GLOBALS['tabStructure']['LBL_GROUPTAB_EMPTY']['modules'] ?? null) === array(),
        'Persisted filters must preserve saved groups and filter newly loaded groups'
    );
    checkMenuFilter(
        CRMFundMenuInstaller::filterTabStructure($installed) === $installed,
        'Repeated menu filtering must be idempotent'
    );
    checkMenuFilter(
        ($GLOBALS['tabStructure'][CRMFundMenuInstaller::GROUP_LABEL]['modules'] ?? array()) === $expectedModules,
        'New groups must not add unrelated modules to CRMFund'
    );

    $GLOBALS['app_strings'] = array();
    $GLOBALS['tabStructure'] = array(
        'LBL_GROUPTAB_ALL' => array(
            'label' => 'LBL_GROUPTAB_ALL',
            'modules' => array('Home', 'fr_Funds'),
        ),
    );
    $legacyHook = new CRMFundMenuInstaller();
    $legacyHook->ensureRuntimeMenuFilter('after_ui_frame', array());
    checkMenuFilter(
        ($GLOBALS['tabStructure'][CRMFundMenuInstaller::GROUP_LABEL]['modules'] ?? array()) === $expectedModules
            && ($GLOBALS['tabStructure']['LBL_GROUPTAB_ALL']['modules'] ?? array()) === array('Home')
            && ($GLOBALS['app_strings'][CRMFundMenuInstaller::GROUP_LABEL] ?? '') === 'CRMFund',
        'Legacy compiled hooks must remain compatible after upgrades'
    );
    $GLOBALS['app_strings'][CRMFundMenuInstaller::GROUP_LABEL] = 'Fundraising';
    $legacyHook->ensureAppString('after_ui_frame', array());
    checkMenuFilter(
        $GLOBALS['app_strings'][CRMFundMenuInstaller::GROUP_LABEL] === 'Fundraising',
        'Legacy label hook must preserve existing translations'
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
