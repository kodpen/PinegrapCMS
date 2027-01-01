---
name: api-webhook-event-statuses
description: Which status each webhook event can carry (subscription.failed is past_due or ended, never active), and the test that holds the catalogue's samples and field meanings to it
---

## Which status does subscription.failed carry?
- `past_due` after the first refused charge, after each refused retry while one is left, and when the customer has to confirm the charge (`kind` `confirm_needed`, `next_charge_at` null, `retry_count` unchanged).
- `ended` when the last retry failed, or when a held renewal got no outcome in 7 days. Never `active`: `pg_subscription_renewal_plan()` moves the row before the event reads it.
- `previous_status` is `active` on the first refusal and `past_due` on the later ones.
- Symptom fixed: the sample showed `active` and the field's meaning did not name `past_due`, so a receiver built on the test delivery missed real failures.

## Can subscription.renewed say ended?
- Yes: when the paid charge was the last of a fixed number of payments. Otherwise `active`.

## What do the other events carry?
- `order.status_changed`: `complete` or `exported`; `previous` may be `cancelled` (a restore). A cancellation is `order.cancelled` only. The exports (the orders list's, ShipWorks) mark many orders at once and announce nothing; the catalogue says so.
- `order.cancelled`: `refund_status` is empty, `refunded` or `manual_required`. The column's `pending` and `failed` are written by no path.
- `cart_quote.*`: `status` is `open`, `ordered` or `cancelled`; `expired` is only ever the computed `state`. From `cart_quote.applied` on, `order_id` is the cart the lines went into.
- `booking.*`: `requested`, `confirmed`, `cancelled` or `done`; a no-show is not announced.
- `order.shipped`: a parcel just recorded is `created`; `order.delivered`: its parcels are `delivered` with `delivered_at`.
- `shipment.problem`: `order_type` is the stored `orders.type` (`online`, `local`, `marketplace`), never `web`.

## What holds it?
- `tests/webhook_payload_values_test.php`: the subscription cases run the renewal plan; the other events are a table of what each can send. A new status an event can send goes into that table and into the field's meaning.

Related: docs/memory/api/api-webhook-event-payloads.md, docs/memory/commerce/subscriptions-renewal.md
