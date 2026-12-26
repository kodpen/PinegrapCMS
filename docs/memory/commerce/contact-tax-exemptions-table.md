---
name: contact-tax-exemptions-table
description: Table contact_tax_exemptions (a contact's tax exemption certificates by country, state and last day) and pg_contact_tax_exempt(), the one function that reads it
module: tax_exemption
---

## What is kept?
- `contact_tax_exemptions`: `contact_id`, `country` and `state` (the codes an order carries), `certificate_number`, `valid_until` (a date, NULL: no end), `note`, `created_at`, `created_user_id`. A contact may have several rows. Written on Edit Contact and by the API's customer (`contact-card-tax-exemptions.md`).

## Who answers whether a contact is exempt?
- `pg_contact_tax_exempt($contact_id, $country, $state, $day, $switched, $offered)` (`includes/fn/tax_exemption.php`) alone answers; `pg_contact_tax_exemptions()` beside it reads the table for it, and no door reads the table itself. In this order:
  1. Allow tax-exempt off: never. To ask for the certificate alone (is there one behind this order), hand over `$offered = true` and `$switched = null`.
  2. The box or the switch, when somebody was asked: no is no; yes is enough unless "Only for customers with a certificate" is on.
  3. `$switched` null, or a yes with that setting on: true when one of the contact's rows holds in the place on the day.
- A site whose update has not run yet has no table: null answers false, as before it.

## When does a row hold? (`pg_tax_exemption_holds()`, pure)
- No country: everywhere, whatever its state says. A country without a state: the whole country. With a state: that state alone, and a sale whose state is not known is not in it.
- The last day itself counts. The day is handed over as `Y-m-d` of the site's time zone (`date()` after `init.php`); the database server's own day is never asked. Another form of day holds nothing.
- Codes are compared without case and outer spaces.

## What must a door know that hands over null?
- Nobody was asked, so the first row on a contact that holds there makes the sale untaxed: the counter sale before the switch is touched (it is drawn switched on) and `POST /orders` without `tax_exempt`.
- The checkout asks line by line: `tax-exemption-checkout.md`.

## What happens to the rows with the contact?
- A merge moves them to the contact that stays, an erasure deletes them, the personal data export has the section "Tax exemption certificates", the data inventory a line; a contact made by a form that holds one is kept when its record is deleted.
- A plain delete of a contact deletes them (`pg_tax_exemptions_contact_deleted()`).

## Who speaks of exemptions without the table?
- The report of a shop import names the customers its file marks tax exempt and says where staff leave the tax off a sale; the step that puts certificates on the contact card rewrites that sentence (`platform/import-tax-exempt.md`).

Tests: `tests/tax_exemption_test.php`, `tests/contact_holders_test.php`.

Related: docs/memory/commerce/tax-exemption-checkout.md, docs/memory/commerce/contact-card-tax-exemptions.md, docs/memory/workflow/decisions-made-schema-102.md, docs/memory/commerce/counter-sale-tax-exempt.md
