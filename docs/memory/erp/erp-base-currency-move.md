---
name: erp-base-currency-move
description: What a base currency move does in the ERP (BC4; architect, 2026-12-23): every base figure and rate re-expressed at the move's rate, tills, foreign currency switched on, the period lock
---

## What is the rule?
- The owner's rule for orders (`workflow/decisions-made-product-290.md`): a document keeps its own currency, amounts, date and number. Only what is kept in the base changes.
- Every `*_base` figure becomes `round(old × rate)`, row by row, and every `exchange_rate` becomes `old × rate`; a rate of 1 becomes the move's rate. Rows: the count's ERP file, `base-currency-amounts-past-erp.md` in `commerce/` (#18340).
- No row is treated apart by its code. A document in the new base's code keeps the base figure it was booked at, so its rate is not 1; when it is paid later its exchange difference is real and is posted. A test pins it.
- A ledger or till row is rounded plainly, also to 0: a balance is the sum of its rows. Stored balances are built again from the rows, never multiplied.
- Figures with no code (average and last cost, a stock move's costs and the average it kept, a reconciliation's balance) are converted; a unit cost that is not zero becomes at least the smallest step.
- `erp_order_costs` and `erp_order_profit` follow their order and are not rewritten.

## What happens to tills?
- A till is a drawer or a bank account: it keeps its currency, opening figure and movements. A till or a row with no code stored gets the old base's code first, else it would read as the new base.
- The team opens tills in the new base. Totals leave out the old ones as they leave out any foreign till (`erp-cashflow-report.md`).

## What if the ERP's foreign currency is off?
- The move switches it on (`config.erp_fx_enabled`) and allows the old base's code, when the ERP holds a row in the old base; else nothing changes. `erp_fx_auto_diff` stays as stored.
- Why: with it off every form writes the base silently, and a receipt in the new base closed an old invoice one to one (tried). After the move the ERP holds two currencies, which is what the switch is for.
- The question's screen says so before the answer; the Site Log line names it.

## What about a closed period?
- The move is no dated entry: it writes no ledger or till row and does not pass `erp_account_post()` or `erp_cash_post()`, which would refuse. The lock date is not moved.
- Rows inside the closed period are re-expressed too: a period added up in two bases is wrong in every later report. What was filed, the documents' own amounts, is not changed.
- A stored accountant pack keeps its text. A pack built again for days before the move says on its summary that base figures are converted, with the old base, the rate and the day.
- One `erp_audit_log` row and the Site Log line carry the counts per table.

## How does the part run?
- A batch and the place reached are written in one transaction. The rows are those that existed at the move; later rows are born in the new base.
- While this part runs, the ERP's writers refuse with a sentence, as a second change of the base is refused.

## What is right by itself afterwards?
- A return copies its invoice's code and rate. An order of before the move is invoiced in its charged currency (`erp-order-invoice-currency.md`). An open quote or purchase order is a foreign document at the move's rate, and an unsent old invoice follows the foreign rule for a new date.

Related: docs/memory/commerce/base-currency-move-rules.md, docs/memory/erp/erp-money-and-currency.md, docs/memory/erp/erp-period-lock.md
