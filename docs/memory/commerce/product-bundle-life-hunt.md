---
name: product-bundle-life-hunt
description: Bug hunt of a product bundle from its first sale to its end (2026-12-24, PR #19827): what each place says of one bundle after it was changed or deleted; what was right, fixed and left open
module: bundles, order_view
---

## Which story did the hunt walk?
- On a sandbox, by browser and by the shop's own functions: a gift basket of four products (one of them the size M of a shirt), priced as their sum less 10%, bought by two customers.
- Parts in two stock locations (#19842): fixed as [[product-bundles-one-location]].
- Quantities are whole numbers in a cart, an order and a bundle: nothing is sold by weight or in decimals.

## What was fixed?
- A bundle deleted after its sale: cancelling an order put back 0 units, and its ERP invoice moved no stock. Both joined the line to a product that is gone; they now read the line by the parts it kept (`pg_stock_put_back_lines_sql()`, `erp_stock_invoice_lines_sql()`).
- ERP Profit and Loss estimated a bundle line without a costed move from the bundle's contents of today; it takes the contents the invoice kept (`erp_profit_line_unit()`).
- View Order and the printed order named the bundle alone. The line now says "Contents: 2 × …" from the sale, and on View Order "Taken from stock: 1 of 2" beside a part that was short (`pg_order_view_contents()`).
- Pack and the pick list drew a line without a name for a part deleted since the sale; it reads "A removed product", as on the packing slip (`pg_pick_line_names()`).
- The daily digest's "runs out within a week" did not count the pieces sold inside bundles (`ws_digest_sheet_stock_sql()`).

## What was right?
- Sold: page, cart, Express Order, receipt, tax at the bundle's rate, points, each part's stock; the last sets in two carts (the second cart is cut).
- Contents changed after the sale: packing slip, Pack, ERP invoice and its moves, API and ShipWorks (both read in the code) keep what was sold.
- One of two sets returned: suggested refund with tax, points taken back, ERP return invoice with each part's share. A cancel puts back each part once, a restore takes it again.
- Coupons on the bundle, on a part (the bundle's price stays) and on their group; an offer that asks for a part is not met by the bundle.
- "Notify me": the bundle's request waits until the last missing part is back.
- The bundle deleted: Reorder says what was left out, the order can still be returned and invoiced.

## What stays open?
- #19839 a part that gives membership days, tickets, a page or a form gives nothing; #19840 a part on pre-order; #19841 market and account prices of the parts in a summed price; #19843 the buyer's papers do not name the contents.
- A return names the bundle and lists its parts as sold; staff say which came back and which the buyer kept ([[product-set-shown-whole]]). The refund's amount is typed.
- Best sellers, Order Reports and Edit Product's Performance card count a bundle by its own line, as decided (`product-insights.md`).

## What was not tried?
- A marketplace listing and a card refund on a bundle; two parcels. In EUR with an affiliate and store credit it ran clean later: `shop-walks-left-untried-hunt.md`.

Tests: `tests/product_bundle_life_test.php`. Related: [[product-bundles]], [[product-bundles-hunt]], [[pick-pack-bundles]].
