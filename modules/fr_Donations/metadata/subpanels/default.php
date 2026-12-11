<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$subpanel_layout = [
    'top_buttons' => [
        ['widget_class' => 'SubPanelTopCreateButton'],
        ['widget_class' => 'SubPanelTopSelectButton', 'popup_module' => 'fr_Donations'],
    ],
    'where' => '',
    'list_fields' => [
        'name' => [
            'vname' => 'LBL_NAME',
            'widget_class' => 'SubPanelDetailViewLink',
            'width' => '25%',
            'default' => true,
        ],
        'amount' => [
            'vname' => 'LBL_AMOUNT',
            'width' => '15%',
            'default' => true,
        ],
        'date_received' => [
            'vname' => 'LBL_DATE_RECEIVED',
            'width' => '15%',
            'default' => true,
        ],
        'fund_name' => [
            'vname' => 'LBL_FUND_NAME',
            'width' => '20%',
            'default' => true,
        ],
        'status' => [
            'vname' => 'LBL_STATUS',
            'width' => '15%',
            'default' => true,
        ],
        'edit_button' => [
            'vname' => 'LBL_EDIT_BUTTON',
            'widget_class' => 'SubPanelEditButton',
            'module' => 'fr_Donations',
            'width' => '5%',
            'default' => true,
        ],
        'remove_button' => [
            'vname' => 'LBL_REMOVE',
            'widget_class' => 'SubPanelRemoveButton',
            'module' => 'fr_Donations',
            'width' => '5%',
            'default' => true,
        ],
    ],
];
