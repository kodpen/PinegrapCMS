---
name: audiences-refunded-orders
description: The contact group rules Number of orders, Has bought and Last order leave out an order given back whole, gift card and store credit part included (#22899)
module: audiences
---

## Does an order given back whole count in a contact group's rules?
- No. `pg_audience_order_kept_sql()` stands beside `pg_order_own_sale_sql()` in "Number of orders", "Has bought" and "Last order": an order whose `pg_order_refund_state_sql()` is `refunded` is left out, also when a gift card or store credit paid all of it. A part refund still counts.
- "Bought a product" and "Bought from a product group" still count it; "Total spent" takes the money back off itself.
- Before #22899 it counted: an offer for a group with "Number of orders" at least 5 was earned with washes the customer had been paid back for.

## What does it cost?
- On 200,000 orders of 30,000 contacts 0.35 s against 0.27 s without it (measured 2026-12-28). A paid order without a refund is kept before the cards' rows are read; without that short-cut it took 1.3 s.

## Tests?
- `tests/audiences_refunded_orders_test.php`.
