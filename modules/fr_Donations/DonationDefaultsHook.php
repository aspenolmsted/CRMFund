<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class DonationDefaultsHook
{
    // Defaults a blank donation name to "<donor> - <date received>".
    public function beforeSave(&$bean, $event, $arguments)
    {
        if (!empty($bean->name)) {
            return;
        }

        $db = DBManagerFactory::getInstance();
        $donor = '';
        if (!empty($bean->contact_id)) {
            $id = $db->quote((string) $bean->contact_id);
            $row = $db->fetchOne("SELECT first_name, last_name FROM contacts WHERE id = '{$id}' AND deleted = 0");
            if ($row) {
                $donor = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
            }
        }
        if ($donor === '' && !empty($bean->account_id)) {
            $id = $db->quote((string) $bean->account_id);
            $donor = (string) $db->getOne("SELECT name FROM accounts WHERE id = '{$id}' AND deleted = 0");
        }

        $date = !empty($bean->date_received) ? $bean->date_received : gmdate('Y-m-d');
        $bean->name = trim($donor . ' - ' . $date, ' -');
    }
}
