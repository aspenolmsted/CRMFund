<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class fr_Memberships extends Basic
{
    public $new_schema = true;
    public $module_dir = 'fr_Memberships';
    public $object_name = 'fr_Memberships';
    public $table_name = 'fr_memberships';
    public $importable = true;

    public $id;
    public $name;
    public $description;
    public $deleted;
    public $assigned_user_id;

    public $start_date;
    public $expiration_date;
    public $membership_status;
    public $auto_renew;
    public $payment_method;
    public $amount;
    public $payment_currency;
    public $payment_gateway;
    public $transaction_id;
    public $contact_id;
    public $contact_name;
    public $level_id;
    public $level_name;

    public function bean_implements($interface)
    {
        switch ($interface) {
            case 'ACL':
                return true;
        }
        return false;
    }
}
