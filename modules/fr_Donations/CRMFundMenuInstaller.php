<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class CRMFundMenuInstaller
{
    public const GROUP_LABEL = 'LBL_GROUPTAB_CRMFUND';
    public const MODULES = array(
        'fr_Funds',
        'fr_Pledges',
        'fr_Donations',
        'fr_MembershipLevels',
        'fr_Memberships',
    );

    public static function install(): string
    {
        $tabStructure = self::loadTabStructure();
        $fundraisingModules = array_flip(self::MODULES);

        foreach ($tabStructure as &$group) {
            if (!is_array($group) || empty($group['modules']) || !is_array($group['modules'])) {
                continue;
            }
            $group['modules'] = array_values(array_filter(
                $group['modules'],
                static function ($module) use ($fundraisingModules): bool {
                    return !isset($fundraisingModules[(string) $module]);
                }
            ));
        }
        unset($group);

        $tabStructure[self::GROUP_LABEL] = array(
            'label' => self::GROUP_LABEL,
            'modules' => self::MODULES,
        );

        $tabStructure = array_filter(
            $tabStructure,
            static function ($group, string $label): bool {
                return $label === self::GROUP_LABEL
                    || !is_array($group)
                    || !empty($group['modules']);
            },
            ARRAY_FILTER_USE_BOTH
        );

        $file = 'custom/include/tabConfig.php';
        if (function_exists('create_custom_directory')) {
            $file = create_custom_directory('include/tabConfig.php');
        } else {
            $directory = dirname($file);
            if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new RuntimeException('Unable to create the SuiteCRM tab configuration directory.');
            }
        }

        $contents = "<?php\n\n\$GLOBALS['tabStructure'] = "
            . var_export($tabStructure, true)
            . ";\n";
        if (file_put_contents($file, $contents, LOCK_EX) === false) {
            throw new RuntimeException('Unable to write the CRMFund module menu filter.');
        }

        $GLOBALS['tabStructure'] = $tabStructure;
        if (function_exists('sugar_cache_clear')) {
            sugar_cache_clear('app_strings.en_us');
        }

        return 'CRMFund module menu filter installed with ' . count(self::MODULES) . ' modules; duplicate global tabs were removed.';
    }

    private static function loadTabStructure(): array
    {
        $file = 'custom/include/tabConfig.php';
        if (is_file($file)) {
            $previous = $GLOBALS['tabStructure'] ?? array();
            include $file;
            $loaded = $GLOBALS['tabStructure'] ?? array();
            $GLOBALS['tabStructure'] = $previous;

            return is_array($loaded) ? $loaded : array();
        }

        $loaded = $GLOBALS['tabStructure'] ?? array();
        return is_array($loaded) ? $loaded : array();
    }
}
