# CRMFund — Fundraising, Donor Management & Online Giving for SuiteCRM & Joomla / WordPress

**Version:** 1.1.1
**Author:** Aspen Olmsted ([alliance.biz](https://alliance.biz))  
**Compatibility:** SuiteCRM 7.x / 8.x (SugarCRM 6.5 – 8.x CE/PRO/ENT) & Joomla 4.x / 5.x  

## Overview

**CRMFund** (`fr_fundraising_ext`) is a full fundraising and donor management solution combining a SuiteCRM module package with a native Joomla 4/5 site module (`mod_crmfund_donate`). SuiteCRM tracks funds, pledges, donations, and donor/campaign rollups, while Joomla provides an embeddable, fund-specific online giving form that matches or creates donors and records gifts directly in SuiteCRM.

---

## Repository Structure

```text
CRMFund/
├── manifest.php                                # SuiteCRM Module Loader manifest (v1.0.11)
├── README.md
├── modules/                                    # SuiteCRM custom beans & rollup logic hooks
│   ├── fr_Donations/
│   │   ├── fr_Donations.php
│   │   └── DonorRollupHook.php                 # Recalculates donor, account, campaign, fund & pledge totals
│   ├── fr_Funds/
│   │   └── fr_Funds.php
│   └── fr_Pledges/
│       └── fr_Pledges.php
├── custom/                                     # SuiteCRM custom extensions & language files
│   └── Extension/
│       ├── application/
│       │   └── Ext/
│       │       └── Language/
│       │           └── en_us.fr_fundraising.php
│       └── modules/
│           └── Contacts/
├── joomla/mod_crmfund_donate/                  # Joomla 4/5 Site Donation Module
    ├── mod_crmfund_donate.xml
    ├── services/
    │   └── provider.php
    ├── src/
    │   ├── Dispatcher/
    │   │   └── Dispatcher.php                  # CSRF-protected form handling & checkout redirect
    │   └── Helper/
    │       └── CrmFundHelper.php               # REST v4.1 donor lookup & fr_Donations writer
    └── tmpl/
        └── default.php                         # Preset/custom gift selector & donor form UI
└── wordpress/crmfund-donate/                   # WordPress donation plugin
    ├── crmfund-donate.php
    ├── includes/                               # Plugin (settings, shortcode, admin-post handlers), CrmFundClient, Params
    └── tmpl/form.php
```

## WordPress Plugin

The `wordpress/crmfund-donate` plugin is the WordPress edition of the donation module: donors are matched or created in Contacts by email and gifts are written to `fr_Donations` (Pending → Completed / Failed / Cancelled). Stripe and PayPal Express use the **CRM Payments** WordPress plugin, which must be active.

1. Install and activate CRM Payments, then zip and upload `wordpress/crmfund-donate` (`tar -a -c -f crmfund-donate.zip crmfund-donate` from the `wordpress` folder).
2. Configure the **CRMFund Donate** admin menu (SuiteCRM connection, default fund, presets, gateway keys).
3. Add `[crmfund_donate]` to a page. Optional attributes: `fund_id`, `title`, `description`, `presets="25,50,100"`. Fund overrides are HMAC-signed in the form.

See [wordpress/README.md](wordpress/README.md) for details.