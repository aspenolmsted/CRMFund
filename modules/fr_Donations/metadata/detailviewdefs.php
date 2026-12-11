<?php
// modules/fr_Donations/metadata/detailviewdefs.php
$viewdefs['fr_Donations']['DetailView'] = [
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
            ['fund_name', 'pledge_name'],
            ['amount', 'tax_deductible_amount'],
            ['date_received', 'payment_method'],
            ['gift_type', 'transaction_id'],
            ['campaign_name', 'opportunity_name'],
            ['soft_credit_contact_name', 'is_anonymous'],
            ['receipt_sent_date', 'assigned_user_name'],
            ['description'],
        ],
    ],
];