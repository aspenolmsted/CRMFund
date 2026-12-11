<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$subpanel_layout = [
    'top_buttons' => [
        ['widget_class' => 'SubPanelTopCreateButton'],
        ['widget_class' => 'SubPanelTopSelectButton', 'popup_module' => 'fr_Pledges'],
    ],
    'where' => '',
    'list_fields' => [
        'name' => [
            'vname' => 'LBL_NAME',
            'widget_class' => 'SubPanelDetailViewLink',
            'width' => '30%',
            'default' => true,
        ],
        'installment_amount' => [
            'vname' => 'LBL_INSTALLMENT_AMOUNT',
            'width' => '20%',
            'default' => true,
        ],
        'frequency' => [
            'vname' => 'LBL_FREQUENCY',
            'width' => '15%',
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
            'module' => 'fr_Pledges',
            'width' => '5%',
            'default' => true,
        ],
        'remove_button' => [
            'vname' => 'LBL_REMOVE',
            'widget_class' => 'SubPanelRemoveButton',
            'module' => 'fr_Pledges',
            'width' => '5%',
            'default' => true,
        ],
    ],
];
