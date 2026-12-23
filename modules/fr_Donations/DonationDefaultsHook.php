<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class DonationDefaultsHook
{
    // Defaults a blank donation name to "<donor> - <date received>".
    public function beforeSave(&$bean, $event, $arguments)
    {
        try {
            require_once 'modules/fr_Funds/CRMFundLicense.php';
            if (!CRMFundLicense::isValid() && !empty($GLOBALS['log'])) {
                $GLOBALS['log']->warn('CRMFund license is not currently valid.');
            }
        } catch (Throwable $e) {
            if (!empty($GLOBALS['log'])) {
                $GLOBALS['log']->error('Unable to check CRMFund license status.');
            }
        }

        if (isset($bean->transaction_id) && trim((string) $bean->transaction_id) === '') {
            $db = DBManagerFactory::getInstance();
            $id = $db->quote((string) $bean->id);
            $exists = empty($bean->new_with_id) && $db->getOne(
                "SELECT id FROM fr_donations WHERE id = '{$id}'",
                true
            );
            // Inserts omit NULL fields; updates need an empty string to clear an existing value.
            $bean->transaction_id = $exists ? '' : null;
        }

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
