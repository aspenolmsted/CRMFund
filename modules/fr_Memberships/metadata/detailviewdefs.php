<?php

$viewdefs['fr_Memberships']['DetailView'] = [
    'templateMeta' => [
        'form' => [
            'buttons' => [
                'EDIT', 'DUPLICATE', 'DELETE',
                ['customCode' => '<input type="button" class="button" onClick="showPopup(\'pdf\');" value="{$MOD.LBL_PRINT_AS_PDF}">'],
                ['customCode' => '<input type="button" class="button" onClick="showPopup(\'emailpdf\');" value="{$MOD.LBL_EMAIL_PDF}">'],
            ],
        ],
        'maxColumns' => '2',
        'widths' => [
            ['label' => '10', 'field' => '30'],
            ['label' => '10', 'field' => '30'],
        ],
    ],
    'panels' => [
        'default' => [
            ['name', 'membership_status'],
            ['contact_name', 'level_name'],
            ['start_date', 'expiration_date'],
            ['auto_renew', 'amount'],
            ['payment_currency', 'payment_gateway'],
            ['transaction_id'],
            ['payment_method', 'assigned_user_name'],
            ['description'],
        ],
    ],
];
