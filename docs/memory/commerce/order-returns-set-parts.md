---
name: order-returns-set-parts
description: What came back of a returned set, part by part: units, "Kept by the buyer" and fit for sale (order_return_item_parts), who writes and reads the rows, a part's price at the sale
module: returns_stock, returns_stock_form, bundles
---

## Where is it written which part of a set the buyer kept?
- `order_return_item_parts`, a row for every part of a returned set's line, the ones that move no stock included: `quantity` (the units the returned sets held when sold), `kept_quantity`, `fit_quantity` (NULL: not said, or the part moves no stock).
- The contents are those of the sale (`order_item_components`), never today's set. Once a line has rows they are its contents, so a marketplace that takes the components away changes no return.
- `pg_return_stock_parts_write()` writes them in the transaction that moves the stock: "Mark the Goods Received", the card "Goods in Stock", the counter sale's return, the API's `receive` and `stock`.
- Kept plus fit is never above `quantity` (`pg_return_stock_check()`, screens and API alike); whole numbers.
- `kept_amount` is what the kept units take off the refund and the return invoice: [[order-returns-set-kept-amount]].

## When is nothing written?
- A set whose return was not asked or was left empty has no rows: 0 kept is written only when it was said.
- A set with tracked parts: once its fit units are said, an empty "Kept by the buyer" box is 0. A set with no tracked part is asked the kept units alone; all boxes empty is "not said". Its `order_return_items.fit_quantity` stays NULL, the rows say it.
- A return received before the table has no rows and is read from its stock moves ([[product-set-shown-whole]]); nothing is filled in for it.
- The customer's own return form does not ask which parts are kept: staff say it when the goods are back.
- A line with quantity 0: [[order-returns-set-kept-part-later]].

## What of a site without stock locations?
- A set can be put right there once it has rows (state `final` stays for one without). When a first location is added later, its fit units count as standing in the default location, as a plain line's do.

## When do the rows go?
- "Goods given back to the customer" deletes the line's rows with the stock it takes out. `pg_returns_delete_for_order()` deletes them before `order_return_items`.

## Who reads them?
- The return's screen, the goods report and Profit and loss (a kept part is counted nowhere: neither back, fit nor lost), the personal data export, `GET /returns` and an order's returns (`parts` of each item), the Workspace assistant (`kept=`), the customer's texts and the webhooks ([[order-returns-set-kept-told]]).
- By a query of their own (`pg_return_stock_part_rows()`), not by `pg_return_items_of()`.

## What is `order_item_components.unit_price`?
- The part's own selling price at the sale: the price "sum of the parts" adds up in `pg_bundle_price()`, with or without tax as the shop keeps its prices, the same kind for every part of a set. It is not a share of what the set was sold for.
- In the order's currency, as the line. 0 is "not kept": an order from before the column, or a sale made while a move of the base currency waits for the catalogue.
- `unit_cost` is in the base currency and is converted when the base moves; `unit_price` and `kept_amount` are the order's and stay ([[base-currency-amounts-past-shop]]). Added to figures in today's base they go through `pg_order_base_sql()`, as `refund_amount` does.
- Written by `pg_bundle_take_stock()` alone, which every sale of a set passes: `pg_order_complete()` (checkout, payment returns, form payments, renewals), `pg_local_order_complete()` (counter sale, `POST /orders`), `mp_order_take_stock()` (marketplaces). No screen adds a line to a completed order.

Tests: `tests/returns_stock_part_rows_test.php`, `tests/returns_stock_kept_parts_test.php`, `tests/returns_stock_boxes_test.php`, `tests/bundles_test.php`.

Related: [[product-set-shown-whole]], [[order-returns-goods-into-stock]], [[returns-goods-report]], [[decisions-made-schema-125]]
