---
name: base-currency-move
description: Plan (owner 2026-12-23): a shop that has sold moves to a new base currency; old orders keep theirs, balances, ERP base figures, prices and settings are converted; the job first, its door last; BC1-BC7
priority: 6
---

## What is asked?
- Owner (2026-12-23): `workflow/decisions-made-product-290.md` (the question on the save, orders, balances) and `decisions-made-product-293.md` (prices and settings at the same rate). A step reads both first.
- Until this plan is built, the save only warns that no amount is converted (#18265).

## What holds for every step?
- Read `commerce/base-currency-move-rules.md` (orders in flight, carts, the rounding, what stays outside), the job's own files (#18381: `base-currency-move-job.md`, `-orders.md`, `-parts.md` in `commerce/`) and the count (#18340, `base-currency-amounts.md` in `commerce/`), then `commerce/currency-form-rules.md` and `commerce/order-charged-currency.md`. A step corrects the lines it makes stale.
- No door before BC6: only tests and a function call on a sandbox start the job, and the PR says so under "Not verified".
- No schema: the job's record is a `config_text` row. A step that finds it needs a column or a table stops and asks the architect.
- No stored total is rewritten. A row is converted with `round()`; a sum is built from its rows.
- Every rule is a pure function with its test, red first; no test needs a database.

## The steps (claim as `[plan:base-currency-move] BC2 — …`)
One after another: each changes `includes/fn/store_currencies.php` or reads what the step before wrote.

- BC1 (S, memory only) The count: #18340.
- BC2 (M) The job's frame and its first part, orders: #18381.
- BC2b (S) after BC2, beside BC3 when its files are free: an order completed around the move's moment gets the old code at its completion (`base-currency-move-rules.md`). Red test first.
- Own task, not a step (`[iş]`, `includes/payments/iyzico.php`), any time before BC6: an iyzico card refund never leaves in another currency than the payment's (same file).
- BC3 (M) after BC2: balances: gift cards, store credit, unpaid commissions, a repeating commission's amount.
- BC4 (M) after BC3: the ERP, by `erp/erp-base-currency-move.md`. Over about 1,000 lines it is cut in two PRs, the rows first.
- BC5a (M) after BC4: the catalogue, by `commerce/base-currency-move-catalogue.md`.
- BC5b (M) after BC5a: settings, the rate history and stored sums, by `commerce/base-currency-move-settings.md`.
- BC5c (S) after BC5a: no new sale until the catalogue part has ended, and a fee or deposit asked before the move is worked out again, by `commerce/base-currency-move-sale-held.md`. Red test first.
- BC6 (M) after all, BC2b, BC5c and the iyzico task included: the door. The save runs the job's first turn itself; before the answer the screen says that the shop takes no order until its prices are converted. The save asks which case it is and refuses without an answer; "wrong all along" saves as today. Edit Currency, the list's quick edit and the API (the answer as a field) call one function.
- BC6 is asked while the shop has orders, gift cards, store credit, ERP documents or till movements. Before the answer the screen lists what the move converts, what it leaves and what to look at by hand. Screen check: Edit Currency with the question, both answers, 1440 and 390 px, dark. The body says that a refund and a renewal at a payment service were not tried.
- BC7 (S) close-out, by the architect: the currency files of `commerce/` and `erp/` corrected, this file deleted.

## What is not in it?
- The last part of `commerce/base-currency-move-rules.md`. A change of a market's currency (`commerce/market-currency-change.md`) is not touched.

Related: docs/memory/workflow/decisions-made-product-290.md, docs/memory/workflow/decisions-made-product-293.md, docs/memory/commerce/base-currency-move-rules.md, docs/memory/erp/erp-base-currency-move.md
