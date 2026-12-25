---
name: caterer-feeds-firms-hunt
description: Bug hunt of a caterer who feeds firms (2026-12-25, PR #20383): the day's number of meals by a form, the kitchen's and drivers' lists, one invoice a month over many deliveries; fixed, clean, left
module: submitted_form_list, list_excel
---

## What was walked?
- A sandbox in Vienna (euro, food at 10 %, day first), the ERP on. A firm signs in on a phone and gives its meals by a form it corrects on the record page; the same firm orders in the shop at its agreed price and presses Reorder with other quantities. Five orders for one day in the Shipping Report, a pick wave, Pack.
- 21 delivery notes, one typed invoice of 42 lines on 30 days, two meals taken back, the PDF, aging, the reconciliation letter.

## What was fixed?
- The firm's own edit was held to none of the form's visitor rules (`core/form-item-view-edit-access.md`).
- The day's Excel file had the meals as text, so the kitchen's sum was 0 (`ui/submitted-forms-option-filter.md`).
- A day typed in the Forms filters the way the list shows it found nothing (same file).

## How does a kitchen get its sum of a day?
- From orders: the Shipping Report by ship date, or a pick wave's list. From a form: filter the day in Forms and Export to Excel, or the ready flow "Form answers into a Data table", whose table has totals; a form corrected later does not change the row.

## What read clean?
- Agreed prices in the shop, the cart, the order and a note's invoice; the due date from the account's term; the VAT of 42 lines; a return of 2 out of 10, named "Already Returned" on the next one; aging and the letter show the same balance.
- Reorder brings the lines, the address with floor and door, the company and the billing details.

## What was left?
- A form has no closing hour, no lead time and no "one answer a day for each firm".
- An invoice takes one delivery note, so the notes of a month stay "Not yet invoiced" beside a typed invoice.
- Return an Invoice starts with everything that is left on each line: one short box on a long invoice means emptying the other lines.
- An order put on the account waits for its payment before it is picked (`commerce/cash-on-delivery-pick-pack.md`).
- A pick wave and Pack name the person, not the firm.
- No percentage raises the agreed prices of all accounts.
- A delivery may be asked for a day the method does not go out (`commerce/cake-shop-new-year-hunt.md`). The classic express order page shows no tax before the address is posted, by decision (`commerce/express-order-tax-address.md`).

## What was not walked?
- The menu's pages, the event for 120 people (`erp/kitchen-made-to-order-hunt.md`), the late fee, a card payment, a mail server.

Tests: `tests/submitted_form_site_rules_test.php`, `tests/submitted_form_list_test.php`.

Related: docs/memory/commerce/florist-week-hunt.md, docs/memory/commerce/company-buys-hunt.md
