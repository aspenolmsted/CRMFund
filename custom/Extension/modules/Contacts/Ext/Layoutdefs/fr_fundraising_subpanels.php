<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$layout_defs['Contacts']['subpanel_setup']['fr_memberships'] = [
    'order' => 110,
    'module' => 'fr_Memberships',
    'subpanel_name' => 'default',
    'sort_order' => 'desc',
    'sort_by' => 'expiration_date',
    'title_key' => 'LBL_FR_MEMBERSHIPS',
    'get_subpanel_data' => 'fr_memberships',
    'top_buttons' => [
        ['widget_class' => 'SubPanelTopCreateButton'],
        ['widget_class' => 'SubPanelTopSelectButton', 'popup_module' => 'fr_Memberships'],
    ],
];

$layout_defs['Contacts']['subpanel_setup']['fr_donations'] = [
    'order' => 111,
    'module' => 'fr_Donations',
    'subpanel_name' => 'default',
    'sort_order' => 'desc',
    'sort_by' => 'date_received',
    'title_key' => 'LBL_FR_DONATIONS',
    'get_subpanel_data' => 'fr_donations',
    'top_buttons' => [
        ['widget_class' => 'SubPanelTopCreateButton'],
        ['widget_class' => 'SubPanelTopSelectButton', 'popup_module' => 'fr_Donations'],
    ],
];

$layout_defs['Contacts']['subpanel_setup']['fr_pledges'] = [
    'order' => 112,
    'module' => 'fr_Pledges',
    'subpanel_name' => 'default',
    'sort_order' => 'asc',
    'sort_by' => 'name',
    'title_key' => 'LBL_FR_PLEDGES',
    'get_subpanel_data' => 'fr_pledges',
    'top_buttons' => [
        ['widget_class' => 'SubPanelTopCreateButton'],
        ['widget_class' => 'SubPanelTopSelectButton', 'popup_module' => 'fr_Pledges'],
    ],
];
