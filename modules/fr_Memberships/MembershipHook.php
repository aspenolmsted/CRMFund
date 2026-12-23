<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class MembershipHook
{
    // Fills in the default expiration date and name, and flips lapsed memberships to Expired.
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

        $db = DBManagerFactory::getInstance();

        if (empty($bean->start_date)) {
            $bean->start_date = gmdate('Y-m-d');
        }

        if (empty($bean->expiration_date) && !empty($bean->level_id)) {
            $levelId = $db->quote((string) $bean->level_id);
            $months = (int) $db->getOne("SELECT duration_months FROM fr_membership_levels WHERE id = '{$levelId}' AND deleted = 0");
            if ($months > 0) {
                $start = DateTime::createFromFormat('Y-m-d', (string) $bean->start_date);
                if ($start) {
                    $bean->expiration_date = $start->modify("+{$months} months")->format('Y-m-d');
                }
            }
        }

        if (empty($bean->name)) {
            $memberName = '';
            if (!empty($bean->contact_id)) {
                $contactId = $db->quote((string) $bean->contact_id);
                $row = $db->fetchOne("SELECT first_name, last_name FROM contacts WHERE id = '{$contactId}' AND deleted = 0");
                if ($row) {
                    $memberName = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
                }
            }
            $bean->name = trim($memberName . ' - ' . $bean->start_date, ' -');
        }

        if ($bean->membership_status === 'Active'
            && !empty($bean->expiration_date)
            && $bean->expiration_date < gmdate('Y-m-d')) {
            $bean->membership_status = 'Expired';
        }
    }

    // Scheduler entry point: expires every Active membership past its expiration date.
    public static function expireMemberships(): bool
    {
        $db = DBManagerFactory::getInstance();
        $today = $db->quote(gmdate('Y-m-d'));
        $db->query("UPDATE fr_memberships SET membership_status = 'Expired', date_modified = UTC_TIMESTAMP()
                    WHERE deleted = 0 AND membership_status = 'Active'
                      AND expiration_date IS NOT NULL AND expiration_date < '{$today}'");
        return true;
    }
}
