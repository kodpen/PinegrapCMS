---
name: tax-exemption-certificates
description: Plan (owner 2026-12-24, poll 475): a tax exemption is a certificate on the contact card by country and state with a last day; checkout, counter, orders and subscriptions follow it; steps TE1-TE6
priority: 6
---

## Why?
- Owner (2026-12-24, poll 475): "Belge müşteri kartında, yere göre". Record and the table: `workflow/decisions-made-schema-102.md`. Issues #19879 and the box half of #19878.
- Today `pg_tax_exempt_box()` takes the posted box alone: anybody is exempt, and a renewal stays exempt for ever.

## What holds for every step?
- One question, one function: "is this contact exempt in this country and state on this day". Every door asks it; none reads the table itself.
- A row with no country holds everywhere; with a country and no state, in the whole country. `valid_until` NULL has no end; the last day itself is still valid, in the site's time zone.
- A certificate exempts the lines taxed in its place; the other lines of the order are taxed and the page says why.
- With the setting off and no row on the contact, the box works as today: the whole order, marked "No certificate on file". Nothing changes on a running site at the update.
- A reverse charge on a VAT id is not a certificate and is never drawn as one.

## How are the screens put together?
- Contact card (`edit_contact.php`): a part "Tax exemption" under the address parts, a list with Country, State, Certificate number, Valid until and a state pill (Valid, Ended), "Add certificate" opening the form in the card's own modal; "End today" on a row. Rows and form copied from the Design examples screen.
- Site Settings › Commerce: under "Allow tax-exempt" a switch "Only for customers with a certificate", with one line saying the box is then hidden for everybody else.
- Checkout: where the box is not offered, one line tells the customer to send the certificate to the shop.

## Which steps are there? (claim as `[plan:tax-exemption-certificates] TE1 — …`)
The plan's holder marks lines `free`; a line without the word waits. TE1 waits for its turn on the migration file.

- TE1 (S) The table and the function. The schema step, in `baseline.sql` too, rerun twice; `includes/fn/tax_exemption.php` with the pure rule and its readers; the contact's erasure removes its rows. Red tests first: place, last day, time zone.
- TE2 (M) after TE1, landing with TE3 or after it (a door that hands over "not asked" would read the first certificate before the checkout asks): the contact card's part (a deleted contact takes its certificate rows; export and erasure carry them), and `tax_exemptions` on the API's contact (read and write under the customers permissions). Screen check.
- TE3 (M) after TE1: the checkout. The box ticked for a valid certificate, the line for one that ran out, per line by place, at the classic checkout, the express order, the preview and the submit; the setting's row, its switch and the refusal of a posted box; the counter sale's switch and `POST /orders` follow the same function.
- TE4 (S) after TE3: "No certificate on file" on View Orders, View Order, the order export and the API's order.
- TE5 (M) after TE3: subscriptions. A renewal asks the function for its day; a last day inside the notice window, or the setting turned on, sends the existing price notice 14 days ahead and taxes from the first renewal on or after its date.
- TE6 (S) after all, by the architect: `commerce/tax-exemption-certificates.md`, the user-docs note, this plan deleted.

## What is not in the plan?
- A scan of the certificate; certificates in the contact import and export; a certificate a customer uploads in My Account.
- The tax inside the shipping charge (#19881, poll 476) and the VAT id half of #19878, which goes on its own.

Related: docs/memory/workflow/decisions-made-schema-102.md, docs/memory/commerce/buyer-pays-no-tax-hunt.md
