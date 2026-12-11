<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$subpanel_layout = [
    'top_buttons' => [
        ['widget_class' => 'SubPanelTopCreateButton'],
        ['widget_class' => 'SubPanelTopSelectButton', 'popup_module' => 'fr_Memberships'],
    ],
    'where' => '',
    'list_fields' => [
        'name' => [
            'vname' => 'LBL_NAME',
            'widget_class' => 'SubPanelDetailViewLink',
            'width' => '30%',
            'default' => true,
        ],
        'level_name' => [
            'vname' => 'LBL_LEVEL_NAME',
            'width' => '20%',
            'default' => true,
        ],
        'start_date' => [
            'vname' => 'LBL_START_DATE',
            'width' => '15%',
            'default' => true,
        ],
        'expiration_date' => [
            'vname' => 'LBL_EXPIRATION_DATE',
            'width' => '15%',
            'default' => true,
        ],
        'membership_status' => [
            'vname' => 'LBL_MEMBERSHIP_STATUS',
            'width' => '15%',
            'default' => true,
        ],
        'edit_button' => [
            'vname' => 'LBL_EDIT_BUTTON',
            'widget_class' => 'SubPanelEditButton',
            'module' => 'fr_Memberships',
            'width' => '5%',
            'default' => true,
        ],
        'remove_button' => [
            'vname' => 'LBL_REMOVE',
            'widget_class' => 'SubPanelRemoveButton',
            'module' => 'fr_Memberships',
            'width' => '5%',
            'default' => true,
        ],
    ],
];
