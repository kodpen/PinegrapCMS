---
name: erp-profit-report-rows
description: ERP profit and loss rows: the Excel workbook's first sheet says every row of the screen (#19897); no margin on a negative revenue, By account row of an uninvoiced order, costing a bundle line
---

## What does the workbook's first sheet hold?
- Every row the statement of `erp_profit.php` draws, in its order, words and figures, and none that the screen leaves out: `erp_profit_summary_rows()`. A row added to the statement is added there too; `tests/erp_profit_workbook_test.php` compares the two.
- Rows drawn small on the screen (Gift cards sold, the parts of Goods lost and Goods sent again, the expense categories) and the estimated part of the cost start with four spaces: they open the row above, outside the sum. The margins are the third column.
- Only in the workbook: the period's dates, the counts of lines without a cost at the end, By month's columns of those two when empty.
- Gift cards sold is `pg_gift_card_sales_between()` for the report's days, as on the screen; a refund does not lower it.
- Print is the screen. `GET /erp/reports/profit` (MCP too) gives named figures, none for gift cards sold; the accountant pack has no profit and loss. Its `sort` ranks the products before `limit`.

## What does a unit refunded before sending cost?
- Nothing, on an order without an invoice (#20748): `erp_profit_order_lines()` gives the quantity less `unsent` of `erp_order_profit_with_unsent()`, the reader of the order's Profit card and Profitability. By product counts the units left, and the refund comes off the lines those units were on first, then off all lines by their share (`erp_profit_refund_over_lines()`, #24047): a product refunded whole showed 0 units with 75.00 of revenue, taken from the others. An amount without lines still comes off all.
- A line given back whole needs no cost and is no "no cost known" line. Before, the profit was too low by goods the shop still had.
- An invoiced order goes by its documents: until a return invoice, its sale and cost stand whole, so the report shows more than the Profit card, which reads the refund.
- Speed: `pg_orders_units_refunded()` asks two queries for every 500 orders. A year of 5,000 such orders, 500 of them refunded, whole screen: 90 queries and 0.37 s without the units, 140 and 0.43 s with them, memory the same (24 MB).

## Which places has a By product quantity?
- The four of a stored line: `erp_profit_product_figures()` rounds the sum (#23092), so the API says 11.5 hours, not 11.500000000000002.

## When is no margin shown?
- `erp_profit_margin()` gives none (a dash) when the revenue is zero or below: a month or row of returns alone divided a loss by a negative revenue into a positive margin, "Net profit -200, margin 40%" (#14519). The API's margins follow it (null).

## Which By account row does an uninvoiced order join?
- `erp_profit_order_account_key()`: its ERP account, else its contact, else its buyer's name.
- The buyer's name is matched through `pg_list_search_fold()`, so AYŞE YILMAZ and Ayşe Yılmaz are one row. Until the ERP bug hunt of 2026-12-16 a plain `mb_strtolower()` kept Turkish I, İ and ı apart and split one buyer into two By account rows.
- Every row of an ERP account takes the account card's title (`erp_profit_accounts_titled()`), also after the card was renamed; a row an order opened took the order's billing name, "#1043" for a walk-in sale.

## How is a bundle without a move costed?
- At the average costs of the components the invoice line kept, else of the bundle's today (`erp_profit_line_unit()`, `erp_profit_bundle_unit()`); one component with no cost leaves the bundle with none, so the line counts in `uncosted_lines` with the note. Before #14519 the known parts alone were added, an understated cost with no note.

## What if a bundle line's moves hold a component of cost 0?
- `erp_profit_move_costs()` reads the line costs from the stock moves; a line with any move of cost 0 (a component sold before it had a cost) is left out and costed like a line without a move: today's averages, estimated, or uncosted with the note. Before, the moves were added up and the 0 part silently dropped, so the line's cost was understated and counted as known (the ERP bug hunt of 2026-12-15).

Related: docs/memory/erp/erp-profit-report.md
