# CRMFund — Fundraising, Donor Management & Online Giving for SuiteCRM & Joomla / WordPress

**Version:** 1.1.5
**Author:** Aspen Olmsted ([alliance.biz](https://alliance.biz))  
**Compatibility:** SuiteCRM 7.x / 8.x (SugarCRM 6.5 – 8.x CE/PRO/ENT) & Joomla 4.x / 5.x  

## Overview

**CRMFund** (`fr_fundraising_ext`) is a full fundraising and donor management solution combining a SuiteCRM module package with a native Joomla 4/5 site module (`mod_crmfund_donate`). SuiteCRM tracks funds, pledges, donations, memberships, and donor/campaign rollups, while Joomla provides an embeddable, fund-specific online giving form that matches or creates donors and records gifts directly in SuiteCRM.

## SuiteCRM Modules

| Module | Purpose |
| --- | --- |
| `fr_Funds` | Fund designations with target and received totals |
| `fr_Pledges` | Pledge / recurring schedules linked to donors, funds and campaigns |
| `fr_Donations` | Individual gifts; a save hook recalculates donor, account, campaign, fund and pledge rollups |
| `fr_MembershipLevels` | Membership tiers: code, dues amount, duration in months, status |
| `fr_Memberships` | A contact's membership in a level, with start/expiration dates, status, auto-renew and dues payment details |

Contacts show **Memberships**, **Donations** and **Pledges** subpanels.

### Memberships

- Set a contact, level and start date. If the expiration date is left blank it defaults to the start date plus the level's duration; a blank name defaults to `<Level> Membership <start date>`.
- Selecting a level in the membership edit view defaults the dues amount to that level's dues; the amount can still be changed manually.
- Memberships and donations have a Payment Method dropdown, including Split Tender. Split Tender identifies the method but does not record its components. Membership dues and payment references are recorded on the membership, not as donations.
- Statuses: Pending, Active, Expired, Cancelled. Saving an Active membership whose expiration date has passed sets it to Expired.
- Installing the package registers an **Expire Memberships** scheduler job (daily at 2:00 AM) that expires all lapsed Active memberships. SuiteCRM cron must be running. The job is removed on uninstall.

### Installation

1. Upload the package through **Admin → Module Loader** and install it.
2. Run **Admin → Repair → Quick Repair and Rebuild**, and execute any proposed database changes after reviewing them.

When upgrading, complete or cancel outstanding membership checkouts before updating the CRM and both site extensions. Older pending checkouts depend on a dues donation and cannot be completed by the new callbacks. Back up and retain the old membership `donation_id` column if historical associations are needed before applying any proposed column removal. Existing dues donations are not converted or deleted and remain in donation reports and rollups; review them separately.

### Donation save troubleshooting

Back up the database before making schema or data changes. If a donation save fails, check whether it was already recorded before retrying: an error in an after-save rollup can occur after the donation was inserted.

- A fund rollup error mentioning `fr_funds.total_raised` indicates an older donation hook. Install the updated package; the fund total is stored in `fr_funds.total_received`.
- Blank transaction IDs are optional. The updated hook stores them as SQL `NULL` on insert while retaining the unique index for actual references. Confirm that `fr_donations.transaction_id` is a nullable `varchar(128)` and that `idx_fr_donations_tx_id` indexes `transaction_id, deleted` using `SHOW CREATE TABLE fr_donations`. Review and apply Quick Repair and Rebuild's proposed SQL if the schema differs. If the error reports duplicate `0`, inspect existing values and the actual column/index definitions before changing data: `0` may be a real reference or evidence of an incorrect numeric column, so do not blindly delete or convert it.
- If an earlier rollup failed, resave the affected donation after installing the fix to recalculate its fund and other associated totals.

---

## Repository Structure

```text
CRMFund/
├── manifest.php                                # SuiteCRM Module Loader manifest
├── README.md
├── scripts/
│   ├── post_install.php                        # Installs module filter, optional CRMBI reports, scheduler, and PDF templates
│   └── pre_uninstall.php                       # Removes it
├── modules/                                    # SuiteCRM custom beans & rollup logic hooks
│   ├── fr_Donations/
│   │   ├── fr_Donations.php
│   │   ├── DonorRollupHook.php                 # Recalculates donor, account, campaign, fund & pledge totals
│   │   ├── CRMFundMenuInstaller.php            # Groups CRMFund modules in a dedicated SuiteCRM menu filter
│   │   ├── CRMFundReportInstaller.php          # Installs bundled reports when CRMBI is available
│   │   └── crmbi_reports/                      # Donation activity, fund performance, and pledge pipeline LGX reports
│   ├── fr_Funds/
│   │   └── fr_Funds.php
│   ├── fr_Pledges/
│   │   └── fr_Pledges.php
│   ├── fr_MembershipLevels/
│   │   └── fr_MembershipLevels.php
│   └── fr_Memberships/
│       ├── fr_Memberships.php
│       └── MembershipHook.php                  # Default expiry/name on save; bulk expiry for the scheduler
├── custom/                                     # SuiteCRM custom extensions & language files
│   └── Extension/
│       ├── application/
│       │   └── Ext/
│       │       └── Language/
│       │           └── en_us.fr_fundraising.php
│       └── modules/
│           ├── Contacts/                       # Vardefs, subpanels, language
│           ├── Accounts/ Campaigns/ Opportunities/   # Custom field labels
│           └── Schedulers/                     # Expire Memberships job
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

## PDF Acknowledgements and Renewals

Donations, Pledges and Memberships support **Print as PDF** and **Email PDF** buttons on the detail view, using SuiteCRM's built-in PDF Templates (AOS).

- Create or edit templates under **PDF Templates**; the Type is *Donation Acknowledgements*, *Pledge Acknowledgements* or *Membership Renewals*. Starter templates are created on install.
- Variables follow the AOS pattern, e.g. `$fr_donations_amount`, `$fr_pledges_total_commitment`, `$fr_memberships_expiration_date`, plus `$contacts_first_name` / `$accounts_name` for the donor.
- If a module has one active template it is used directly; otherwise a chooser is shown. Email PDF opens a draft addressed to the contact with the PDF attached.

## Tax Receipts

Contacts have a **Tax Receipts** button on the detail view that generates a consolidated annual tax receipt from the contact's completed donations.

- Create templates under **PDF Templates** with Type *Tax Receipts*; a starter template is created on install.
- In addition to the usual `$contacts_*` variables, templates support receipt tokens: `{TAX_YEAR}`, `{DONATION_COUNT}`, `{TOTAL_AMOUNT}`, `{TOTAL_TAX_DEDUCTIBLE}`, `{DONOR_NAME}`, `{ORGANIZATION_NAME}`, `{DONATIONS_TABLE}` (a formatted table of the year's gifts), and `{DATE F j, Y}` dates.
- The chooser offers a tax year, template, and delivery: download, open in browser, or email (which opens a draft addressed to the donor with the PDF attached).
- Every generated receipt is saved as a **Document** linked to the contact, so receipts can be re-downloaded or audited later.
- Only donations with status *Completed* for that contact in the selected calendar year are included.
- Run **Admin → Repair → Quick Repair and Rebuild** after installing or upgrading so the entry point, language strings, and PDF template type register. The post-install script also merges the button into `custom/modules/Contacts/metadata/detailviewdefs.php`; if you have Studio customizations on that view, merge the `FR_TAX_RECEIPTS` button entry manually.

## SuiteCRM Navigation and CRMBI Reports

The post-install hook groups Funds, Pledges, Donations, Membership Levels, and Memberships under the **CRMFund** module filter, removing those tabs from any existing filters to avoid duplicate navigation. Existing installations that previously registered the CRMFund runtime hook remain compatible after an upgrade.

If an older installation cannot log in because `CRMFundMenuInstaller::ensureRuntimeMenuFilter()` is undefined, back up and replace `modules/fr_Donations/CRMFundMenuInstaller.php` on the SuiteCRM server with the file from the updated CRMFund package. Clear PHP's opcode cache or restart PHP if necessary, then log in and install the full updated package. Run **Admin → Repair → Quick Repair and Rebuild** afterwards.

If CRMBI is installed, the hook adds the bundled Donation Activity, Fund Performance, and Pledge Pipeline LGX reports; it leaves reports with unrelated filenames untouched.
## Joomla My Memberships

Set the `mod_crmfund_donate` module's **Display Mode** to *My Memberships* (use a separate module instance from the donation form). Logged-in site users see their memberships (matched to a SuiteCRM contact by Joomla email), can renew, or join a new level; guests are asked to log in. Payment and SuiteCRM settings are shared with the donation form; the fund applies only to donations.

Joomla and WordPress record the payment method as **Credit Card** for memberships regardless of the configured gateway, including PayPal and None. Joomla does the same for donations.

## WordPress Plugin

The `wordpress/crmfund-donate` plugin is the WordPress edition of the donation module: donors are matched or created in Contacts by email and gifts are written to `fr_Donations` (Pending → Completed / Failed / Cancelled). Stripe and PayPal Express use the **CRM Payments** WordPress plugin, which must be active.

1. Install and activate CRM Payments, then zip and upload `wordpress/crmfund-donate` (`tar -a -c -f crmfund-donate.zip crmfund-donate` from the `wordpress` folder).
2. Configure the **CRMFund Donate** admin menu (SuiteCRM connection, default fund, presets, gateway keys).
3. Add `[crmfund_donate]` to a page. Optional attributes: `fund_id`, `title`, `description`, `presets="25,50,100"`. Fund overrides are HMAC-signed in the form.
4. Add `[crmfund_memberships]` to a page for a **My Memberships** view: logged-in users see their memberships (matched to a SuiteCRM contact by WordPress email), can renew, or join a new level. Dues are charged through the configured gateway and recorded on the membership, which becomes Active on payment (Pending with the "None" gateway).

See [wordpress/README.md](wordpress/README.md) for details.