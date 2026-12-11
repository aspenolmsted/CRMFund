<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class PdfContextHook
{
    /**
     * The core PDF generator resolves Contacts/Accounts template variables
     * ($contacts_first_name, $accounts_name, ...) from billing_contact_id / billing_account_id.
     */
    public function afterRetrieve($bean, $event, $arguments)
    {
        if (!empty($bean->contact_id)) {
            $bean->billing_contact_id = $bean->contact_id;
        }
        if (!empty($bean->account_id)) {
            $bean->billing_account_id = $bean->account_id;
        }
    }
}
