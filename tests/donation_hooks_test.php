<?php

define('sugarEntry', true);
require_once __DIR__ . '/../modules/fr_Donations/DonationDefaultsHook.php';
require_once __DIR__ . '/../modules/fr_Donations/DonorRollupHook.php';

class DBManagerFactory
{
    public static $db;

    public static function getInstance()
    {
        return self::$db;
    }
}

class DonationTestDb
{
    public $existing = false;
    public $queries = [];

    public function quote($value)
    {
        return addslashes($value);
    }

    public function getOne($sql, $dieOnError = false)
    {
        if (!$dieOnError) {
            throw new RuntimeException('Existence check must report database errors');
        }
        return $this->existing ? 'donation-id' : null;
    }

    public function tableExists($table)
    {
        return $table === 'fr_funds';
    }

    public function query($sql)
    {
        $this->queries[] = $sql;
        return true;
    }

    public function fetchByAssoc($result)
    {
        return ['total_received' => '125.50'];
    }
}

function check($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$db = new DonationTestDb();
DBManagerFactory::$db = $db;
$defaults = new DonationDefaultsHook();

$bean = (object) ['id' => 'donation-id', 'name' => 'Gift', 'transaction_id' => ''];
$defaults->beforeSave($bean, '', []);
check($bean->transaction_id === null, 'New blank transaction ID must be omitted on insert');

$db->existing = true;
$bean->transaction_id = '   ';
$defaults->beforeSave($bean, '', []);
check($bean->transaction_id === '', 'Existing transaction ID must be clearable on update');

$bean->transaction_id = '0';
$defaults->beforeSave($bean, '', []);
check($bean->transaction_id === '0', 'Nonblank transaction IDs must be preserved');

$bean->transaction_id = '';
$bean->new_with_id = true;
$defaults->beforeSave($bean, '', []);
check($bean->transaction_id === null, 'New records with assigned IDs must omit blank references');

$rollups = new DonorRollupHook();
$bean = (object) ['fund_id' => 'fund-id'];
$rollups->updateRollupsOnSave($bean, '', []);
check(count($db->queries) === 2, 'Fund rollup must query donations and update the fund');
check(strpos($db->queries[0], "COALESCE(NULLIF(status, ''), 'Completed') = 'Completed'") !== false, 'Fund rollup must include completed donations only');
check(strpos($db->queries[1], 'SET total_received = 125.5') !== false, 'Fund rollup must update total_received');
check(strpos($db->queries[1], 'total_raised') === false, 'Fund rollup must not use the nonexistent total_raised field');

echo "Donation hook tests passed.\n";
