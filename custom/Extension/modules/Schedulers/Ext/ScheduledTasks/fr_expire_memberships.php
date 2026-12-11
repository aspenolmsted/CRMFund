<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$job_strings[] = 'fr_expire_memberships';

function fr_expire_memberships()
{
    require_once 'modules/fr_Memberships/MembershipHook.php';
    return MembershipHook::expireMemberships();
}
