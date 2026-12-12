<?php

if (isset($argv[1])) {
    define('sugarEntry', true);
    $_REQUEST['id'] = $argv[1] === 'empty' ? '' : $argv[1];

    class BeanFactory
    {
        public static function getBean($module, $id)
        {
            if ($id === 'missing') {
                return null;
            }
            return new class($id) {
                public $id;
                public $deleted;
                public $dues_amount;

                public function __construct($id)
                {
                    $this->id = $id;
                    $this->deleted = $id === 'deleted';
                    $this->dues_amount = $id === 'zero' ? '0' : ($id === 'invalid' ? '' : '1234.567891');
                }

                public function ACLAccess($action)
                {
                    return $action === 'view' && $this->id !== 'denied';
                }
            };
        }
    }

    function format_number($amount, $round, $decimals)
    {
        return number_format((float) $amount, $decimals, ',', '.');
    }

    function sugar_cleanup($exit)
    {
        exit;
    }

    require __DIR__ . '/../modules/fr_MembershipLevels/frmembershiplevellookup.php';
}

$tests = [
    'level-id' => ['id' => 'level-id', 'dues_amount' => '1.234,57'],
    'zero' => ['id' => 'zero', 'dues_amount' => '0,00'],
    'missing' => [],
    'deleted' => [],
    'denied' => [],
    'invalid' => [],
    'empty' => [],
];

foreach ($tests as $id => $expected) {
    $command = escapeshellarg(PHP_BINARY) . ' -d xdebug.mode=off ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($id);
    exec($command, $output, $status);
    $actual = json_decode(implode("\n", $output), true);
    if ($status !== 0 || $actual !== $expected) {
        throw new RuntimeException("Unexpected lookup response for {$id}");
    }
    $output = [];
}

echo "Membership level lookup tests passed.\n";
