---
name: order-exchange-revenue
description: What an exchange counts in the revenue figures: the money that came in, by one expression for an order's money (PHP and SQL), and the returned lines taken off by product on the exchange's day
module: order_return_paid, order_exchange_lines
---

## What is the revenue of an exchange?
- Architect (2026-12-26): the money that came in. An exchange's worth stands in two orders: the first order of 108.25 and the exchange order of 119.08, of which the return paid 108.25 (`orders.return_paid`). The shop kept 119.08, not 227.33.
- The first order's day keeps its figure; the exchange's day shows only the difference, 10.83.

## How does a sum of orders' money read it?
- `pg_order_revenue($order)` in PHP, `pg_order_revenue_sql()` / `pg_order_revenue_base_sql()` in SQL: `total - return_paid` of an exchange order (the return never pays more than the total); the plain total before the column is there. A difference never paid leaves it once the goods are all back (`order-rest-goods-back.md`). The caller's row must hold `id` and `return_paid`.
- `tests/order_revenue_test.php` pins the twins and scans the code: a new sum of `orders.total` fails it until it asks the function or joins the test's list with its reason.
- New goods that cost less: `return_paid` is only what paid the new order and the refund row only what went back, so neither money is taken off twice.

## How do the figures by product agree?
- `pg_order_exchange_lines($where)` gives the returned lines as rows to take off, dated by the exchange order, priced from the return's own rows; a set whose buyer kept a part gives back only the rest.
- Units and revenue count the orders `pg_order_gave_sql()` keeps, less those rows. The count of orders stays own sales only.
- `pg_order_exchange_pieces()` is the same for a product inside a bundle.
- A day with an exchange can read below 0 for the product that came back: right, not a fault.
- A cancelled exchange order takes nothing off; its return, refunded later, counts by its refund row alone.

## What do the Order Report and the sales API show?
- Order Report: column and card "Paid by a return" between shipping and Total, only when a row has one, with a note under the table; subtotal, discount, tax, shipping and it still add up to Total. Net sales leaves out the goods taken back.
- A piece taken back leaves Net sales by what it brought: price less its tax, times what the order discount left. Under prices with tax the whole gross discount came off the net price, so 100.00 net less 10 % left 88.00, not 90.00, and 2.00 stayed as sales (#22446).
- `GET /reports/sales`: `return_paid`, `returned_goods`; `total` and `net_sales` are after them.

## What stays apart?
- Accounting counts documents: an exchange with no invoice yet stands there as two orders. The tax report has its own reading of goods taken back.
- Purchases sent to Google, Meta and TikTok: none for an exchange, for staff make it (`pg_order_follow_leaves_out()`) and the page's tag prints only in the buyer's own checkout.

## Did it slow a report?
- No: with 40,000 orders, 80,000 lines and 419 exchanges the sales API took 0.55 s against 0.52 s, a report page 0.39 s against 0.35 s; with no exchange every figure was the same to the cent (2026-12-26).

Related: docs/memory/commerce/order-exchange-press.md, docs/memory/commerce/order-follows-counts.md, docs/memory/commerce/order-currency-base-sums.md
