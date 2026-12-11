<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class fr_MembershipLevels extends Basic
{
    public $new_schema = true;
    public $module_dir = 'fr_MembershipLevels';
    public $object_name = 'fr_MembershipLevels';
    public $table_name = 'fr_membership_levels';
    public $importable = true;

    public $id;
    public $name;
    public $description;
    public $deleted;
    public $assigned_user_id;

    public $level_code;
    public $dues_amount;
    public $currency_id;
    public $duration_months;
    public $level_status;

    public function bean_implements($interface)
    {
        switch ($interface) {
            case 'ACL':
                return true;
        }
        return false;
    }
}
