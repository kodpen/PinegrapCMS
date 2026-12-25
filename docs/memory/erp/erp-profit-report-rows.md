---
name: erp-profit-report-rows
description: ERP profit and loss rows (#14519): no margin on a negative revenue, the By account row of an uninvoiced order, and costing a bundle line without a move or with a move of cost 0
---

## When is no margin shown?
- `erp_profit_margin()` gives none (a dash) when the revenue is zero or below: a month or row of returns alone divided a loss by a negative revenue into a positive margin, "Net profit -200, margin 40%" (#14519). The API's margins follow it (null).

## Which By account row does an uninvoiced order join?
- `erp_profit_order_account_key()`: its ERP account, else its contact, else its buyer's name. Before #14519 every order with neither shared one row under the first buyer's name.
- The buyer's name is matched through `pg_list_search_fold()`, so AYŞE YILMAZ and Ayşe Yılmaz are one row. Until the ERP bug hunt of 2026-12-16 a plain `mb_strtolower()` kept Turkish I, İ and ı apart and split one buyer into two By account rows.
- Every row of an ERP account takes the account card's title (`erp_profit_accounts_titled()`), also after the card was renamed; a row an order opened took the order's billing name, "#1043" for a walk-in sale.

## How is a bundle without a move costed?
- At the average costs of the components the invoice line kept, else of the bundle's today (`erp_profit_line_unit()`, `erp_profit_bundle_unit()`); one component with no cost leaves the bundle with none, so the line counts in `uncosted_lines` with the note. Before #14519 the known parts alone were added, an understated cost with no note.

## What if a bundle line's moves hold a component of cost 0?
- `erp_profit_move_costs()` reads the line costs from the stock moves; a line with any move of cost 0 (a component sold before it had a cost) is left out and costed like a line without a move: today's averages, estimated, or uncosted with the note. Before, the moves were added up and the 0 part silently dropped, so the line's cost was understated and counted as known (the ERP bug hunt of 2026-12-15).

Related: docs/memory/erp/erp-profit-report.md
