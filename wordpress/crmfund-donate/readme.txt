=== CRMFund ===
Contributors: aspenolmsted
Tags: donations, fundraising, suitecrm, stripe, paypal
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.7.4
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

= 1.7.0 =
* PayPal recurring gifts via PayPal Billing Subscriptions. Donors approve
  on PayPal's hosted page; the frPayPalWebhook SuiteCRM entry point records
  each billed cycle. My Giving supports pause/resume/cancel for PayPal
  subscriptions. Requires PayPal REST client ID/secret settings and the
  frPayPalWebhook entry point configured in the PayPal developer dashboard.

= 1.6.0 =
* Real recurring gifts via Stripe subscriptions (monthly, quarterly,
  yearly). Donors confirm the first invoice inline; the SuiteCRM webhook
  records each billed cycle. My Giving gains pause/resume/cancel and a
  Stripe billing-portal link for card updates. Requires the frDonorWebhook
  entry point and crmfund_stripe_webhook_secret in SuiteCRM.

= 1.5.0 =
* New [crmfund_mygiving] shortcode: logged-in donors can view their giving
  history and memberships and download annual tax receipts. Requires the
  Donor Portal Secret setting to match SuiteCRM's crmfund_donor_secret
  (or unique_key) for receipt downloads.

= 1.3.1 =
* Donation form and payment gateway support.

== Translation ==
Text domain: crmfund-donate. Template: languages/crmfund-donate.pot. Shortcodes [crmfund_memberships] shows My Memberships and [crmfund_mygiving] shows My Giving (history, memberships, tax receipts).
