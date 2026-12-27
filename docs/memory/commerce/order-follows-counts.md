---
name: order-follows-counts
description: What a cancel or a return takes back from an exchange order or an order sent again (Send again), and which figures leave such an order out as no new sale: the one function and its SQL twin
module: order_follow_counts
---

## Who says whether an order is a sale of its own?
- `includes/fn/order_follow_counts.php`, loaded by the functions that ask. `pg_order_is_own_sale()` / `pg_order_own_sale_sql()`: no `follows_kind`. `pg_order_gave()` / `pg_order_gave_sql()`: everything but a `resend_*`. A reader never writes the kinds itself (`tests/order_follow_counts_test.php`).
- Both SQL twins begin with ` AND ` and are '' before the column exists.

## What does a cancel, a return or a refund take back?
- An order sent again gave nothing besides its goods: nothing is taken, and it keeps nothing of the first order's open. Before, cancelling it took the buyer's points and days, and it kept the first order's rights open.
- An exchange gives what its own product gives (points, membership days, folder access, group), so its cancel or its line's return takes that alone; cancelling the first order leaves the exchange's.
- Points, membership, folder access, the contact group and course dates ask `gave`. Gift cards, tickets, commission, referral reward, recurring profiles and access that waits for the payment are read from the order's own rows, which a sent-again order does not have.

## Which figures leave it out?
- Own sales only: the offers' "new customer" and usage limits, order counts of a customer (View Order's "First order", segments, value, rhythm), first customer act, a referred friend's earlier orders, orders of a product, bought together, Sales watch, the goal and pipeline order counts, the digest, Mailchimp, the assistant's sales figures.
- `gave` (an exchange counts, a sent-again order does not): a product's maximum for one customer and "bought this" of a review.
- Sums of money count an exchange by what came in, units of a product and best sellers by `gave` less the goods taken back: [[order-exchange-revenue]]. The Order Report names such orders in a line under its table, only when there are any. Amount spent joins the customer's latest order.

## Which stay as they are?
- A figure that counts the rows its link's list shows ("Orders today", All Orders' totals), work to do (parcels, stock pace) and the order lists.

## What does it cost?
- With 40,000 orders, 10,000 contacts and 78,000 lines no report, customer screen or product screen was slower, with no new index (measured 2026-12-26).

Related: docs/memory/commerce/order-sent-again.md, docs/memory/commerce/offer-same-customer.md, docs/memory/commerce/customer-value-summary.md

## Which units does an exchanged return count?
- Its own (`pg_return_refund_kind()`, `pg_return_only_recorded_sql()`): `refund_amount` is 0 with `exchange_order_id` set, for its worth paid the new order. Without one a return of 0 only records the order screen's refund by lines, and both name the same units. Read otherwise, one unit refunded and one exchanged counted as one: points, membership days, tickets and stock of the second were never taken back.
