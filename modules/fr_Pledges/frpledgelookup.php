<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

// Returns the defaults a donation inherits from a pledge (used by the donation edit view).
$pledgeId = isset($_REQUEST['id']) ? (string) $_REQUEST['id'] : '';
$result = [];

$pledge = BeanFactory::getBean('fr_Pledges', $pledgeId);
if ($pledge && !empty($pledge->id) && $pledge->ACLAccess('view')) {
    $db = DBManagerFactory::getInstance();
    $nameOf = static function (string $table, $id) use ($db): string {
        if (empty($id)) {
            return '';
        }
        $id = $db->quote((string) $id);
        if ($table === 'contacts') {
            $row = $db->fetchOne("SELECT first_name, last_name FROM contacts WHERE id = '{$id}' AND deleted = 0");
            return $row ? trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')) : '';
        }
        return (string) $db->getOne("SELECT name FROM {$table} WHERE id = '{$id}' AND deleted = 0");
    };

    $result = [
        'id' => $pledge->id,
        'installment_amount' => number_format((float) $pledge->installment_amount, 2, '.', ''),
        'contact_id' => (string) $pledge->contact_id,
        'contact_name' => $nameOf('contacts', $pledge->contact_id),
        'account_id' => (string) $pledge->account_id,
        'account_name' => $nameOf('accounts', $pledge->account_id),
        'fund_id' => (string) $pledge->fund_id,
        'fund_name' => $nameOf('fr_funds', $pledge->fund_id),
    ];
}

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/json');
echo json_encode($result);
sugar_cleanup(true);
