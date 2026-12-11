<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

global $mod_strings, $app_strings, $sugar_config;

if (ACLController::checkAccess('fr_Memberships', 'edit', true)) {
    $module_menu[] = ['index.php?module=fr_Memberships&action=EditView&return_module=fr_Memberships&return_action=DetailView', $mod_strings['LNK_NEW_RECORD'], 'Add', 'fr_Memberships'];
}
if (ACLController::checkAccess('fr_Memberships', 'list', true)) {
    $module_menu[] = ['index.php?module=fr_Memberships&action=index&return_module=fr_Memberships&return_action=DetailView', $mod_strings['LNK_LIST'], 'List', 'fr_Memberships'];
}
