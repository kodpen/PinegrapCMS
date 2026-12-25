---
name: order-returns
description: Customer return model (includes/fn/returns.php; order_returns, order_return_items, step 11.0.11): statuses and moves, held quantities, withdrawal window, refund deadline, what callers check
---

## What is stored?
- `order_returns`: one request to send back goods of one delivery (`ship_to_id`) of a `complete` or `exported` order: reason code (`pg_return_reasons()`), the customer's words, the decision note, carrier and return code, tracking number, `source` (customer, panel, api), who asked and who decided, one time column per status, the reminder stamps (11.0.25, order-returns-reminders.md) and the refund (11.0.34, order-returns-refund-columns.md). `order_return_items`: how many of each order line, one row per line and return.
- `fit_quantity`, `fit_location_id`: order-returns-goods-into-stock.md
- InnoDB; a request is one transaction. `status` is a VARCHAR checked in code, not an ENUM.
- Built with PR #650; scope and rules: order-returns-scope.md. Customer: order-returns-customer.md; panel (PR #808): order-returns-panel.md; refund: order-returns-refund.md; API: order-returns-api.md; events: order-returns-events.md.

## Which statuses and moves are there?
- requested → approved, rejected, closed; approved → shipped, received, closed, refunded ([[order-returns-without-goods]]); shipped → received, closed; received → refunded, closed, given_back; refunded → closed; closed → given_back, received ([[order-returns-closed-taken-up]]). Rejected and given_back are final.
- A customer may only withdraw a request (requested → closed) and say the parcel left (approved → shipped). The caller says who asks (`by`).
- `pg_return_move()` updates `WHERE status = <the status it read>`, so of two people at once one wins. Approve/reject write `decided_at`, `decided_by` and `decision_note`; the other statuses their own column.

## How much of a line can still be asked for?
- Its quantity less what the order's returns hold; a customer at most what was sent of it ([[order-returns-only-what-was-sent]]). Every open status holds; rejected frees; closed frees only when nothing was sent, received or refunded, given_back always (`pg_return_holds_goods()`, [[order-returns-after-a-repair]]). One rule, in PHP (`pg_return_held()`).
- `pg_return_create()` takes `GET_LOCK('pg_return_<database hash>_<order id>', 5)` around the quantity check (re-run there after `pg_return_create_check()`) and the insert.

## How is the withdrawal window worked out?
- 14 days counted from the day after delivery, open up to and including the deadline, and before delivery too. Delivery is known when every numbered parcel has `shipping_tracking_numbers.delivered_at` (11.0.20): the day the last one arrived (`pg_return_parcel_delivery()`, read since PR #808; written by `pg_shipment_delivered()`, `shipment-write-path.md`).
- Otherwise it is the latest of `ship_tos.ship_date` + 3 days, `ship_tos.delivery_date` and the day a parcel that did arrive arrived (`parcel_delivered`); none known: `shipping-method-no-days-no-estimate.md`. A repaired piece's parcel does not count.
- The number of days is [[shop-return-period]]'s: 14 for a shop that has not saved its own.
- No date at all: a customer request is refused with "contact us"; staff record it. A customer request also needs the goods to have left: a parcel that left (`units-to-send.md`), a shipped quantity or a ship date that has come (`pg_return_goods_left()`); before that it is a cancellation.
- Refund deadline (`pg_return_refund_deadline()`): 14 days after `shipped_at`, when the goods reached the carrier (RG 32909, 24 May 2025), else after `received_at`.

## What does a caller still check itself?
- That the order is the customer's (`orders.user_id`), or the person's commerce rights; the activity log, the mails and the bell (`order_return.php` does all three).
- Before the upgrade `pg_returns_ready()` is false: reads give nothing, create and move refuse with "not installed yet". `delete_order()` removes an order's returns (`pg_returns_delete_for_order()`).

Tests: `tests/returns_test.php`.
