<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class DonorRollupHook
{
    public function updateRollupsOnSave(&$bean, $event, $arguments)
    {
        $this->recalculateAll($bean);
    }

    public function updateRollupsOnDelete(&$bean, $event, $arguments)
    {
        $this->recalculateAll($bean);
    }

    private function recalculateAll($bean): void
    {
        $db = DBManagerFactory::getInstance();

        // 1. Contact (Donor) Rollups — Completed donations only
        if (!empty($bean->contact_id) && $db->tableExists('contacts_cstm')) {
            $contactId = $db->quote((string) $bean->contact_id);
            $res = $db->query("
                SELECT
                    COALESCE(SUM(amount), 0) AS total_giving,
                    COALESCE(MAX(amount), 0) AS largest_gift,
                    MAX(date_received) AS last_gift_date,
                    COUNT(id) AS gift_count
                FROM fr_donations
                WHERE contact_id = '{$contactId}'
                  AND COALESCE(NULLIF(status, ''), 'Completed') = 'Completed'
                  AND deleted = 0
            ");
            $row = $res ? $db->fetchByAssoc($res) : null;
            if ($row) {
                $total   = (float) $row['total_giving'];
                $largest = (float) $row['largest_gift'];
                $lastDateSql = !empty($row['last_gift_date'])
                    ? "'" . $db->quote((string) $row['last_gift_date']) . "'"
                    : 'NULL';
                $donorStatus = ((int) $row['gift_count'] > 0) ? 'Active' : 'Prospect';

                $db->query("
                    UPDATE contacts_cstm
                    SET lifetime_giving_c = {$total},
                        largest_gift_c = {$largest},
                        last_gift_date_c = {$lastDateSql},
                        donor_status_c = '{$donorStatus}'
                    WHERE id_c = '{$contactId}'
                ");
            }
        }

        // 2. Account Rollups — Completed donations only
        if (!empty($bean->account_id) && $db->tableExists('accounts_cstm')) {
            $accountId = $db->quote((string) $bean->account_id);
            $res = $db->query("
                SELECT COALESCE(SUM(amount), 0) AS total_giving
                FROM fr_donations
                WHERE account_id = '{$accountId}'
                  AND COALESCE(NULLIF(status, ''), 'Completed') = 'Completed'
                  AND deleted = 0
            ");
            $row = $res ? $db->fetchByAssoc($res) : array('total_giving' => 0);
            $total = (float) $row['total_giving'];

            $db->query("
                UPDATE accounts_cstm
                SET lifetime_giving_c = {$total}
                WHERE id_c = '{$accountId}'
            ");
        }

        // 3. Fund Rollups — Completed donations only
        if (!empty($bean->fund_id) && $db->tableExists('fr_funds')) {
            $fundId = $db->quote((string) $bean->fund_id);
            $res = $db->query("
                SELECT COALESCE(SUM(amount), 0) AS total_received
                FROM fr_donations
                WHERE fund_id = '{$fundId}'
                  AND COALESCE(NULLIF(status, ''), 'Completed') = 'Completed'
                  AND deleted = 0
            ");
            $row = $res ? $db->fetchByAssoc($res) : array('total_received' => 0);
            $total = (float) $row['total_received'];

            $db->query("
                UPDATE fr_funds
                SET total_received = {$total}
                WHERE id = '{$fundId}'
                  AND deleted = 0
            ");
        }

        // 4. Campaign Rollups — Completed donations only
        if (!empty($bean->campaign_id) && $db->tableExists('campaigns_cstm')) {
            $campaignId = $db->quote((string) $bean->campaign_id);
            $res = $db->query("
                SELECT COALESCE(SUM(amount), 0) AS total_received
                FROM fr_donations
                WHERE campaign_id = '{$campaignId}'
                  AND COALESCE(NULLIF(status, ''), 'Completed') = 'Completed'
                  AND deleted = 0
            ");
            $row = $res ? $db->fetchByAssoc($res) : array('total_received' => 0);
            $total = (float) $row['total_received'];

            $db->query("
                UPDATE campaigns_cstm
                SET total_received_c = {$total}
                WHERE id_c = '{$campaignId}'
            ");
        }
    }
}