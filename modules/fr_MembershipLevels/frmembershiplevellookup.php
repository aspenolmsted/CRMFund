<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$levelId = isset($_REQUEST['id']) && is_string($_REQUEST['id']) ? $_REQUEST['id'] : '';
$result = [];

if ($levelId !== '') {
    $level = BeanFactory::getBean('fr_MembershipLevels', $levelId);
    if ($level && !empty($level->id) && empty($level->deleted) && $level->ACLAccess('view') && is_numeric($level->dues_amount)) {
        if (!function_exists('format_number')) {
            require_once 'modules/Currencies/Currency.php';
        }
        $result = [
            'id' => $level->id,
            'dues_amount' => format_number($level->dues_amount, 2, 2),
        ];
    }
}

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/json');
echo json_encode($result);
sugar_cleanup(true);
