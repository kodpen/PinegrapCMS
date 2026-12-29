---
name: presale-campaign-hunt
description: Bug hunt of a board game maker's pre-sale campaign (2026-12-28, PR #23070): add-on, set, limit, refunds and cancels before delivery, extra sent first, goods in two deliveries; fixed, clean, left
module: preorder
---

## Which walk was hunted?
- A game sold in three packages over six weeks and sent seven months later: early pieces at a lower price, an add-on, four countries, a late bank transfer, a day put back twice, changed addresses, goods in two deliveries, damaged pieces sent again, the rest sold in the normal shop.
- On a sandbox with orders written as rows (game, extra, set of five), and in code. ERP and offline payment were off.

## What was fixed?
- The extra was sent alone, without a tracking number, or refunded: the address went on standing in To ship, the pick waves and the automatic labels while only the game waited. Only lines with units left free an address now (`pg_preorder_address_waits_sql()`, `pg_order_line_units_left_sql()`).
- A game refunded by lines before sending kept its place in "How many may be pre-ordered" (`preorder-limit.md`).
- An add-on that requires a game whose pre-order is full went round in circles at checkout: the game was added and taken off again at every submit. The cart says now that it cannot be ordered.
- A set that contains the required game did not count as holding it: a shop that bought five games and the extra got a sixth game (`counter-sale-required-product.md`).
- After the first delivery one cancelled order put its game on open sale although others waited, and that ended the pre-order and cleared its limit (`order-cancel-stock.md`).

## What read clean?
- Goods given oldest order first, also to a set, a delivery that ends inside an order, the parcel that carries what is here.
- Replacements: they wait as the newest order, count in the pre-order's limit (they use a copy) and not in the sales.
- Restore Order of a buyer who changes their mind: the line waits again at its order's date.
- The day put back: lists, waves, goods in and the right of withdrawal follow the new day; the receipt keeps the day of the sale (decided).

## What was left?
- #23075: pieces refunded by lines before sending stay taken from the stock.
- #23076: the extra's parcel starts the review request about the game too, and nothing asks after the game.
- With the day put back, a line sent after its old day leaves the limit's count (`preorder-limit.md`, known): the first 600 parcels open 600 places. Lower the limit by what was sent.
- Not walked: the checkout in another currency, 300 labels in one go, a transfer after the unpaid sweep, the ERP invoices of the campaign.

## What does the software not have (no fault)?
- A mail to all buyers when a pre-order's day moves; a change of address, lines or shipping on a placed order, or two orders in one parcel; a price for the first N pieces (a second product with its own limit does it); an add-on that accepts any of several products; a report of money taken for goods not yet delivered.

Tests: `tests/preorder_address_left_test.php`, `tests/preorder_limit_test.php`, `tests/cart_product_changes_test.php`, `tests/counter_sale_required_test.php`, `tests/stock_waiting_test.php`.

Related: docs/memory/commerce/product-preorder.md, docs/memory/commerce/preorder-ship-dates.md, docs/memory/commerce/arrived-goods-waiting-orders.md
