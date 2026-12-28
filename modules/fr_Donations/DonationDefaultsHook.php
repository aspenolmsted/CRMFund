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

        $this->defaultTaxDeductibleAmount($bean);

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

    /**
     * Defaults tax_deductible_amount on new donations only:
     * (amount - fund benefit FMV) * fund deductible percent / 100.
     * An explicitly stored value, an update, or a missing fund all leave the
     * field alone; a missing fund falls back to 100% of the amount.
     */
    private function defaultTaxDeductibleAmount($bean)
    {
        $existing = $bean->tax_deductible_amount ?? null;
        if ($existing !== null && $existing !== '') {
            return;
        }

        $db = DBManagerFactory::getInstance();
        $id = $db->quote((string) ($bean->id ?? ''));
        if ($db->getOne("SELECT id FROM fr_donations WHERE id = '{$id}'", true)) {
            return;
        }

        $percent = 100.0;
        $benefit = 0.0;

        if (!empty($bean->fund_id)) {
            $fund = BeanFactory::newBean('fr_Funds');
            if ($fund->retrieve((string) $bean->fund_id) && empty($fund->deleted)) {
                // NULL (pre-existing funds) means deductible; only an explicit
                // false/0 disables it.
                if (in_array($fund->is_tax_deductible, array(0, '0', false), true)) {
                    $percent = 0.0;
                } elseif ($fund->tax_deductible_percent !== null && $fund->tax_deductible_percent !== '') {
                    $percent = (float) $fund->tax_deductible_percent;
                }

                $benefit = (float) ($fund->tax_benefit_amount ?? 0);
                $fundCurrency = (string) ($fund->currency_id ?? '');
                $donationCurrency = (string) ($bean->currency_id ?? '');
                if ($benefit > 0 && $fundCurrency !== '' && $donationCurrency !== ''
                    && $fundCurrency !== $donationCurrency
                ) {
                    if (!empty($GLOBALS['log'])) {
                        $GLOBALS['log']->info(
                            'DonationDefaultsHook: skipping fund benefit amount; fund and donation currencies differ.'
                        );
                    }
                    $benefit = 0.0;
                }
            }
        }

        $bean->tax_deductible_amount = max(0.0, (float) ($bean->amount ?? 0) - $benefit) * $percent / 100.0;
    }
}
