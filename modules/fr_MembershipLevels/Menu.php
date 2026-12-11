<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

global $mod_strings, $app_strings, $sugar_config;

if (ACLController::checkAccess('fr_MembershipLevels', 'edit', true)) {
    $module_menu[] = ['index.php?module=fr_MembershipLevels&action=EditView&return_module=fr_MembershipLevels&return_action=DetailView', $mod_strings['LNK_NEW_RECORD'], 'Add', 'fr_MembershipLevels'];
}
if (ACLController::checkAccess('fr_MembershipLevels', 'list', true)) {
    $module_menu[] = ['index.php?module=fr_MembershipLevels&action=index&return_module=fr_MembershipLevels&return_action=DetailView', $mod_strings['LNK_LIST'], 'List', 'fr_MembershipLevels'];
}
