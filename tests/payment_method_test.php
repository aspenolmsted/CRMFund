<?php

define('sugarEntry', true);

class VardefManager
{
    public static function createVardef($module, $object, $templates)
    {
    }
}

class Basic
{
}

function checkPaymentMethod($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

require __DIR__ . '/../modules/fr_Donations/vardefs.php';
require __DIR__ . '/../modules/fr_Memberships/vardefs.php';
require __DIR__ . '/../modules/fr_Memberships/fr_Memberships.php';
require __DIR__ . '/../custom/Extension/application/Ext/Language/en_us.fr_fundraising.php';
require __DIR__ . '/../modules/fr_Memberships/language/en_us.lang.php';
require __DIR__ . '/../modules/fr_Memberships/metadata/editviewdefs.php';
require __DIR__ . '/../modules/fr_Memberships/metadata/detailviewdefs.php';

$donationField = $dictionary['fr_Donations']['fields']['payment_method'];
$membershipField = $dictionary['fr_Memberships']['fields']['payment_method'];
checkPaymentMethod($membershipField === $donationField, 'Membership payment method must match Donations');
checkPaymentMethod(property_exists('fr_Memberships', 'payment_method'), 'Membership bean must expose payment method');
checkPaymentMethod($app_list_strings[$membershipField['options']]['Split Tender'] === 'Split Tender', 'Both modules must offer Split Tender');
checkPaymentMethod($mod_strings[$membershipField['vname']] === 'Payment Method', 'Membership payment method must have a label');
checkPaymentMethod($dictionary['fr_Memberships']['fields']['amount']['precision'] === 2, 'Membership dues must display two decimal places');
checkPaymentMethod(!isset($dictionary['fr_Memberships']['fields']['donation_id']) && !isset($dictionary['fr_Memberships']['relationships']['fr_donations_fr_memberships']), 'Memberships must not link to donations');
checkPaymentMethod(!isset($app_list_strings['fr_gift_type_list']['Membership Dues']), 'Membership dues must not be a donation type');

foreach (['EditView', 'DetailView'] as $view) {
    $rows = $viewdefs['fr_Memberships'][$view]['panels']['default'];
    checkPaymentMethod(
        in_array('payment_method', array_merge(...$rows), true),
        "Membership $view must display payment method"
    );
    checkPaymentMethod(!in_array('donation_name', array_merge(...$rows), true), "Membership $view must not display a donation link");
}

echo "Payment method tests passed.\n";
