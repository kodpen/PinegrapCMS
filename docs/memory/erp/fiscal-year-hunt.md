---
name: fiscal-year-hunt
description: "Bug hunt of the day a firm's fiscal year starts: the periods and the document numbers that follow it, what was fixed, what read clean, what is left"
---

## What was fixed? (#22555)
- Cash flow: in the first month of the fiscal year the Period select read "This year" for "This month"; the figures were right (`erp-cashflow-report.md`).

## What was tried on a database and found sound?
- Taking numbers with `erp_next_number()` (2026-12-28): the first and last day of a year for starts of 1 January, 29 February, 1 April and 31 December in the GİB, yearly and continuous shapes. Each took the year `erp-fiscal-year-numbers.md` says.
- Eight processes at once on one series, every fifth number rolled back: 160 numbers, 1 to 160, no repeat, no hole.

## What read clean, without being run?
- Every caller of `erp_next_number()` hands over the document's date: invoices, returns, quotes, purchase orders, delivery notes, the order's invoice, receipts.
- The typed next number: carried along with a changed start, a screen left open over the year's end, a number already on an e-document.
- Profit and loss, Profitability, Expenses, the VAT report's calendar year, the API's report period, the assistants' "this year" and "last year", the defaults of the reconciliation letter and the late fee, the weeks of Cash flow that cross a year.
- PHP and the database session share the site's time zone, so midnight is one moment for both.

## What was left?
- A quote or a purchase order keeps its number when its date is moved into another year; nothing repeats. Only an unsent invoice is refused such a move.
- Expenses opened from a hand-written address with a year out of reach shows this month without the warning the other reports give; no link of the panel leads there.
- No e-document provider was called.

Related: docs/memory/erp/erp-fiscal-year-setting.md, docs/memory/erp/erp-fiscal-year-periods.md, docs/memory/erp/erp-fiscal-year-numbers.md, docs/memory/erp/erp-cashflow-report.md
