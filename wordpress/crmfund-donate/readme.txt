=== CRMFund ===
Contributors: aspenolmsted
Tags: donations, fundraising, suitecrm, stripe, paypal
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.3.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Donation forms for SuiteCRM CRMFund.

== Description ==

CRMFund provides a donation form for SuiteCRM. Use the [crmfund_donate]
shortcode to display it. Stripe and PayPal payments require the CRM Payments
plugin.

The plugin connects to the SuiteCRM server configured by the site administrator
to create or update donor and donation records. When Stripe is configured, it
loads Stripe.js from Stripe and sends card details directly to Stripe for
tokenization. PayPal checkout redirects donors to PayPal. These services have
their own terms and privacy policies:

* Stripe: https://stripe.com/legal and https://stripe.com/privacy
* PayPal: https://www.paypal.com/legalhub/ and https://www.paypal.com/privacy/

== Installation ==

1. Install and activate CRMFund. For Stripe or PayPal, also install and activate CRM Payments.
2. Configure the SuiteCRM connection, fund and payment settings under CRMFund in the admin menu.
3. Add [crmfund_donate] to a page. Optional attributes are fund_id, title, description and presets.

== Changelog ==

= 1.3.1 =
* Donation form and payment gateway support.

== Translation ==
Text domain: crmfund-donate. Template: languages/crmfund-donate.pot. Shortcode [crmfund_memberships] shows My Memberships.
