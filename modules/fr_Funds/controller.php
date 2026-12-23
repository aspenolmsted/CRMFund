<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class fr_FundsController extends SugarController
{
    public function action_LicenseSettings()
    {
        $this->view = 'licensesettings';
    }
}
