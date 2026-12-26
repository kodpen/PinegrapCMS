---
name: marina-year-hunt
description: Bug hunt of a marina's year (2026-12-25, #20492): berth contracts invoiced quarterly in three currencies, metered electricity, the yard, a late payer, a leaver, the year's end: fixed, read clean, left
---

## Which story was walked?
- A marina on the Marina template, with the accounting module and the Workspace on, home currency lira: a berth request from a phone, a yearly contract quoted and accepted, a repeat every quarter in euro, pounds and lira, a visiting boat's three nights with electricity, a lift-out with parts and hours, a late payer who pays a part, one who leaves in mid-quarter, the hand-over of the year.

## What was fixed?
- The late fee invoice, and the drafts made from a channel's hours and from a delivery note, were written in the language of the person who pressed: `erp-document-language.md`.
- A return said nothing of the repeat that goes on billing the customer who left: `erp-return-running-repeat.md`.
- The unit list had no kilowatt hour: a typed KWH printed as "KWH" and went to İşbaşı as "Adet": `erp-line-unit-shown.md`.
- Tests: `tests/marina_year_hunt_test.php`.

## What read clean?
- Quote, acceptance, draft and invoice in EUR, GBP and TRY; quarterly repeats issued at each day's rate; a repeat without a recorded rate keeps its date.
- A part payment of 500.33 euro from a euro bank; the late fee by days, before and after it.
- A return of 0.5217 of a quarter in pounds, at the invoice's own rate.
- The desk: 3 nights and 12.375 kWh, paid in cash, balance zero. The yard: two parts leave the stock, 2.35 litres and 17.3333 hours.
- The reminder mail of a euro customer, in two languages: open amounts in euro, days and total.
- The accountant's pack of the year: receivable is sales less returns less receipts, output VAT is that of the sales less the returns.
- The berth request, the record page, My Berth Requests and My Account on a phone, without sideways scroll.
- At 1440: a new invoice, the repeats list, an account card, the return form.

## What was left?
- A price finer than a hundredth (0.2437 a kWh) is refused (`erp-price-more-than-two-decimals.md`, #20461); whether a line should keep one is asked in an issue: #20505.
- A berth request takes a departure before the arrival: #20460 brings the rule to forms.
- The template's request form has no upload for the boat's papers, and the site without a shop shows a berth holder no invoices: they come by mail.
- The Workspace hours draft is in the home currency for every account (`docs/memory/workspace/hourly-consultant-hunt.md`).
- Not walked: the site and its mails in a language other than Turkish and English, the renewal on screen (read in `service-contract-year-hunt.md`), the monthly meter over twelve months, the yard's week on the Workspace screens.

Related: docs/memory/erp/service-contract-year-hunt.md, docs/memory/platform/landlord-rents-flats-hunt.md, docs/memory/workflow/bug-hunt.md
