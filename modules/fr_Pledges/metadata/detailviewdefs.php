<?php
// modules/fr_Pledges/metadata/detailviewdefs.php
$viewdefs['fr_Pledges']['DetailView'] = [
    'templateMeta' => [
        'form' => ['buttons' => [
            'EDIT', 'DUPLICATE', 'DELETE',
            ['customCode' => '<input type="button" class="button" onClick="showPopup(\'pdf\');" value="{$MOD.LBL_PRINT_AS_PDF}">'],
            ['customCode' => '<input type="button" class="button" onClick="showPopup(\'emailpdf\');" value="{$MOD.LBL_EMAIL_PDF}">'],
        ]],
        'maxColumns' => '2',
        'widths' => [
            ['label' => '10', 'field' => '30'],
            ['label' => '10', 'field' => '30'],
        ],
    ],
    'panels' => [
        'default' => [
            ['name', 'status'],
            ['contact_name', 'account_name'],
            ['fund_name', 'campaign_name'],
            ['total_commitment', 'installment_amount'],
            ['amount_paid', 'balance_remaining'],
            ['frequency', 'next_billing_date'],
            ['start_date', 'end_date'],
            ['gateway_subscription_id', 'assigned_user_name'],
            ['description'],
        ],
    ],
];