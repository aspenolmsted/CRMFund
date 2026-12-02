# CRMFund Donate for WordPress

WordPress port of the `mod_crmfund_donate` Joomla module.

## Install
1. Install and activate **CRM Payments** (`CRMPayments/wordpress/crmpayments`) for Stripe / PayPal.
2. Copy `wordpress/crmfund-donate` to `wp-content/plugins/` and activate it.
3. Configure **Settings → CRMFund Donate** (SuiteCRM connection, default fund, gateway keys).

## Shortcode
`[crmfund_donate]` with optional `fund_id`, `title`, `description`, `presets="25,50,100"` overriding the defaults. Fund overrides are HMAC-signed in the form so they cannot be tampered with.

Donations are recorded in `fr_Donations` (Pending → Completed / Failed / Cancelled); donors are matched or created in Contacts by email. PayPal and Stripe 3-D Secure return through `admin-post.php`.
