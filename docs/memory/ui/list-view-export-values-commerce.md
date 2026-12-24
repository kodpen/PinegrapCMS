---
name: list-view-export-values-commerce
description: Typed number, money and date cells of the commerce lists in Excel view exports (VX4): the one-currency rule of orders and subscriptions, the cells that stay text
module: list_view_export
---

## Which commerce cells are typed values?
- Each row function gives the value from the record with `pg_list_cell_export()` (`list-view-export-core.md`); the cell's HTML, sort and quick edit are unchanged. Tests: `tests/list_view_export_values_<family>_test.php`.
- All Products (`pg_product_list_row()`): Price, Compare-at Price, Extra Ship as money; Inventory Quantity, Default Quantity, PWP, SWP, Prep, Number of Payments, Impact as numbers; Last Modified and Out of Stock Date as a date and time; SEO as a number (`pg_list_table_seo_cell()`, not scored keeps "—"); the tick columns (Enabled, Taxable, Shippable, Container Required, Free Shipping, Recurring Payment, Allow to Schedule, Order Receipt Message) as "Yes" or empty: their icon has no text.
- Commissions and Recurring Commission Profiles (`commission_list.php`): Amount as money; Created, Last Modified as a date and time; Start Date as a date; the profile's Commissions as a number when it is a count.
- Stock Moves (`pg_stock_move_row()`): Date as a date and time; Change (signed, no "+") and Quantity after as numbers.
- All Gift Cards (`pg_gift_card_list_row_cells()`): Balance, Original Amt as money; Expiration Date, Delivery Date as dates; Created, Last Modified as a date and time.
- All Key Codes (`pg_key_code_list_row_cells()`): Expiration Date as a date, Last Modified as a date and time.
- All Offers (`pg_offer_list_row()`): Start Date, End Date as dates; Last Modified as a date and time.
- Returns (`view_returns.php`): Requested on as a date and time, Refund due by as a date. Cart Quotes (`view_cart_quotes.php`): Valid until as a date, Created as a date and time.
- Marketplace repricing: Our price, Buybox price, Floor price, Old price, New price as money; Rank as a number; the log's Time as a date and time.

## When does an amount stay text?
- All Orders (`view_orders.php`): Total is money only while every order the screen read is in the base currency (`pg_order_list_one_currency()`: `charged_currency` empty or the base). One order in another currency keeps the whole column as the shown text with its currency. The value is the figure the cell shows (`pg_order_list_amount_minor()`): an incomplete order with no total gives its cart total.
- All Orders' Profit is always money: the profit is counted in the base currency. Order Date is the order's moment.
- Subscriptions (`view_subscriptions.php`): Amount is money only while every subscription's `currency` is empty or the base; Next charge is the day of the moment, as shown.
- Every product, commission, gift card and repricing amount is in the site's currency, so typed without a check.

## Which cells keep their shown text?
- A cell with no figure keeps its word or dash: stock not tracked ("-"), unlimited payments, no SEO impact, an open-ended offer, an immediate gift card delivery, a quote with "No end", a repricing amount or rank shown as a dash, "No cost".
- The repricing list's Last change: it holds both prices and the reason beside its moment, so a date would drop them.
- An empty moment (0, `0000-00-00`) is an empty cell, never 1970.
- A "by <user>" after a moment is not in the file: the cell is the moment. The order Profit's "*" (not final) and margin line are not in the file either.

Related: docs/memory/ui/list-view-export-core.md, docs/memory/ui/list-view-export-printed.md, docs/memory/ui/list-table-commerce-lists.md
