---
name: bug-hunt-areas-erp-profit
description: The bug hunt of the ERP Profit and loss screen (2026-12-08): what it fixed, what it read clean, what was left
---

## Which area was hunted?
- Accounting › Profit and loss: `erp_profit.php` and `includes/erp/profit.php` (period, months, the report, the uninvoiced orders, the workbook), with `tests/erp_profit_*_test.php`.
- The order profit and Profitability screens (`includes/erp/order_profit.php`, `profitability.php`) are other hunts' (`bug-hunt-areas-5.md`).

## What did the hunt fix?
- A month or row with more returned than sold showed a positive margin beside a loss ("-200, 40%"): `erp_profit_margin()` gives none on a revenue of zero or below (`erp/erp-profit-report-rows.md`).
- Uninvoiced orders with no account and no contact all went into one By account row, under the first buyer's name: each buyer has its own row now.
- An account that had only uninvoiced orders in the period was titled with the first order's billing name ("#1043" for a walk-in sale): it takes the account card's title.
- A bundle without a stock move whose component had no cost was costed at its other parts alone, the profit overstated with no note: it now counts as of unknown cost.
- When the workbook could not be written, the error was shown on this month's report, not on the period asked for.
- Tests: `tests/erp_profit_hunt_test.php`.

## What was read clean?
- `erp_profit_period()` (bounds, swapped dates, the two-year cap, 29 February), `erp_profit_months()`, the picker's choices, the period title.
- Sales less returns by the issue date, cancelled and draft documents left out, the base-currency conversion of each document, the return's cost from its own move or its share of the sale's move, purchase lines without a product, the expenses' cost (same rule as `erp_expense_totals()`), the workbook's rows against the screen.

## What was left?
- Nothing found that needs a decision; no issue was opened.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-profit-report.md, docs/memory/erp/erp-profit-report-rows.md
