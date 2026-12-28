<?php
// custom/Extension/modules/Contacts/Ext/Vardefs/fr_recurring.php
// Recurring gift (subscription) state maintained by the CRMFund site extensions.

$dictionary['Contact']['fields']['recurring_status'] = [
    'name' => 'recurring_status',
    'vname' => 'LBL_RECURRING_STATUS',
    'type' => 'enum',
    'options' => 'fr_recurring_status_list',
    'len' => 20,
    'audited' => true,
];

$dictionary['Contact']['fields']['recurring_frequency'] = [
    'name' => 'recurring_frequency',
    'vname' => 'LBL_RECURRING_FREQUENCY',
    'type' => 'enum',
    'options' => 'fr_recurring_frequency_list',
    'len' => 20,
];

$dictionary['Contact']['fields']['recurring_amount'] = [
    'name' => 'recurring_amount',
    'vname' => 'LBL_RECURRING_AMOUNT',
    'type' => 'currency',
    'comment' => 'Per-cycle recurring gift amount',
];

$dictionary['Contact']['fields']['recurring_fund_id'] = [
    'name' => 'recurring_fund_id',
    'vname' => 'LBL_RECURRING_FUND',
    'type' => 'id',
    'reportable' => false,
    'comment' => 'fr_Funds record each recurring cycle is credited to',
];

$dictionary['Contact']['fields']['recurring_gateway'] = [
    'name' => 'recurring_gateway',
    'vname' => 'LBL_RECURRING_GATEWAY',
    'type' => 'varchar',
    'len' => 32,
];

$dictionary['Contact']['fields']['gateway_subscription_id'] = [
    'name' => 'gateway_subscription_id',
    'vname' => 'LBL_GATEWAY_SUBSCRIPTION_ID',
    'type' => 'varchar',
    'len' => 128,
    'comment' => 'Stripe subscription ID (sub_...) or PayPal billing agreement ID',
];

$dictionary['Contact']['fields']['gateway_customer_id'] = [
    'name' => 'gateway_customer_id',
    'vname' => 'LBL_GATEWAY_CUSTOMER_ID',
    'type' => 'varchar',
    'len' => 128,
    'comment' => 'Stripe customer ID (cus_...) used for billing portal / card updates',
];

$dictionary['Contact']['fields']['recurring_started'] = [
    'name' => 'recurring_started',
    'vname' => 'LBL_RECURRING_STARTED',
    'type' => 'date',
];

$dictionary['Contact']['fields']['recurring_end_date'] = [
    'name' => 'recurring_end_date',
    'vname' => 'LBL_RECURRING_END_DATE',
    'type' => 'date',
    'comment' => 'Date the recurring gift stops (cancel-at-period-end or cancellation)',
];
