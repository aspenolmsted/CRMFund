<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

function pre_uninstall()
{
    global $db;

    $db->query("UPDATE schedulers SET deleted = 1 WHERE job = 'function::fr_expire_memberships'");
}
