---
name: bug-hunt-areas-erp-fx-rates
description: The ERP exchange rates bug hunt (2026-12-04): fetching, keeping and using a rate on a document; what it fixed, read clean and left
---

## Which area was hunted?
- `includes/erp/fx.php`, `get_erp_rate.php`, `includes/fn/currency_rates.php` (the history), the rate box of Add Invoice, Add Quote, Add Purchase Order, Add Expense and Add Receipt, the rate kept on a document and its base figures.
- Store currencies and markets were hunted before (`bug-hunt-areas-store-currencies.md`) and left out.

## What did the hunt fix? (PR #13185)
- Edit Expense kept the old day's rate, stored as entered by hand, when the expense date changed: `erp_fx_rate_pick()` (`erp/erp-fx-rate-on-a-document.md`).
- View invoice printed the rate source code (`manual`, `frankfurter`) untranslated: `erp_fx_rate_source_label()`.
- Update Exchange Rates dated every row the day of the run, so a morning or weekend run wrote the day before's ECB rate as today's: `pg_currency_rate_feed_day()` (`commerce/exchange-rates-update.md`).
- An expense took a rate past the rate column and a base total past the integer range: the invoice bounds in `erp_expense_save_check()`.

## What read clean?
- Weekends and holidays: `pg_currency_rate()` takes the last earlier day, never a later one. A feed down, slow or answering an error page: `json_decode` gives no rate and the code is reported as failed; TLS stays verified; 10 s timeout.
- `erp_fx_rate_in()` with comma or point, the base currency at 1, `get_erp_rate.php` (session, ERP right, allowed codes only, bad date read as today), the editor script that never overwrites a typed rate, the issue path's recorded rate of the issue date, quote and purchase order to invoice at today's rate.
- A currency with no rate: the form refuses with "No exchange rate is recorded…"; one row per currency for the hints, no repeated fetch. Base figures through `erp_to_base()`, `round()`, no `(int)` cut.
- On a sandbox at 1440 and 390 px in Turkish: View invoice in EUR (by hand) and USD (Frankfurter); Edit Expense moved from 2 Nov to 1 Dec took the new day's rate. No PHP notice or script error.

## What was left?
- #13187: the invoice, quote and purchase order editor keeps the old date's rate (files held by #13180).
- #13188: Add Receipt has no rate bound (left to the receipts hunt).
- #13189: six-decimal rate columns, a schema question for the architect.
- Buying against selling rate: the feeds give one mid rate; no fault, nothing in the code chooses.
