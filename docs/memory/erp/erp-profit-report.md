---
name: erp-profit-report
description: ERP profit and loss (includes/erp/profit.php): what counts as revenue and cost, the optional uninvoiced orders, the negative margin text, and where a new cost or revenue source goes.
---

## Where is the profit and loss built?
- `includes/erp/profit.php`, `erp_profit_report($from, $to, $options)`; screen `erp_profit.php` (`?export=xlsx` writes `erp_profit_workbook()`), the month card of `erp_dashboard.php`, and the API (`api_reports.php`, `orders` parameter). At most two years, 1970-2100 (`erp_profit_period()`, `ERP_PROFIT_FIRST_YEAR`/`LAST_YEAR`); else this month and an error; reversed ones are swapped. The VAT report too.
- Not the books: base currency, without VAT.

## What counts?
- Sales: the line base (line total less discount) of issued sales invoices of the period, less the returns issued in it; `draft` and `cancelled` are left out. Foreign documents: [[erp-profit-report-returns-rest]].
- Cost of goods: from the stock moves of each line sold or taken back (`includes/erp/stock.php`). A line with a product but no move (invoiced before stock was kept), or a move of cost 0 (`erp_stock_record()` writes 0 when the product had no `erp_product_costs` row yet), is costed at today's average cost and counted as estimated; with no average either it counts in `uncosted_lines` ("no cost known", the note, the workbook row) like an order line.
- 0: a line without a product; a service without a cost (`erp-profit-service-without-cost.md`).
- Purchase invoice lines without a product are costs (a service bought on an invoice), less what went back.
- Expenses at cost: net plus the VAT not reclaimed (`total_base - tax_base` when `tax_deductible`).
- Goods lost: `erp-profit-goods-lost.md`; sent again: `erp-profit-goods-sent-again.md`.
- Small remainders closed: `given_up` ([[erp-close-remainder]]).
- Cash rounding: `cash_rounding`, above 0 a gain ([[counter-sale-cash-rounding]]).
- A new cost or revenue source goes into `erp_profit_report()` AND its workbook `erp_profit_workbook()`, or the screen and the Excel disagree.
- An order's fees, deductions and shipping costs (`erp_order_costs`) are not in it (order-profit.md).

## How are uninvoiced orders counted?
- Optional revenue rows: `$options['orders']`. The screen keeps the choice a year in the cookie `pg_erp_profit_orders` (`erp_profit_orders_choice()`); the dashboard card reads the same choice.
- A refund comes off by its share without tax, the lines of units refunded before sending first (`erp_profit_order_refunded()`, `erp-profit-report-rows.md`; `commerce/one-sale-same-figures-hunt.md`). Units refunded before sending cost nothing (`erp_order_profit_with_unsent()`, the order profit's reader).
- Only billable orders with `orders.erp_invoice_id = 0`, none sent again, placed since the day the books start, outside-invoiced ones too (`erp-books-start-date.md`), by order date (`erp_profit_orders_where()`), costed at today's average: never beside its invoice; cancelling that empties the link and the order counts again.

## How does order profit count revenue?
- By this report's order rule: `total + gift_card_discount − tax` (`erp_order_profit_revenue()`), less a refund by its part without tax (`erp-order-profit-rates-revenue.md`).

## How is a negative margin written?
- With `erp_profit_margin_text()`: "-%12,5". `erp_percent_text()` puts the percent sign first in Turkish, so a negative number passed to it reads "%-12,5". No revenue, or a revenue below zero, gives a dash (`erp-profit-report-rows.md`, with the By account row of an order and a bundle's cost).

## Why do the top cards stack to 1536 px?
- "Income statement" and "By month" sit side by side only from `2xl` (`2xl:col-5` / `2xl:col-7`).

## How are the months and the picker built?
- `erp_profit_months($from, $to)` counts year × 12 + month; never compare `Y-m` strings: after `9999-12` comes `10000-01`, which sorts first: the loop never ended (#5700).
- `erp_profit_period_options()` (from `erp_profit_period_choices()`) builds the month/quarter/year lists of both screens: last 24 / 8 / 6 fiscal and the shown period when older, so a submit keeps it.
