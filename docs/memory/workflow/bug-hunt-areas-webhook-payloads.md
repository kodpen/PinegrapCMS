---
name: bug-hunt-areas-webhook-payloads
description: The bug hunt in outgoing webhook bodies (webhook_payloads.php and what announces each event): what was fixed, what was read clean, what is left
---

## Which area was it?
- The bodies each event sends: `includes/api/outbound/webhook_payloads.php` (fields, types, samples) set against every place that announces the event. The queue and delivery were hunted before (`bug-hunt-areas-webhooks-out.md`).
- `tests/webhook_event_payloads_test.php` already holds that the keys match; this hunt looked at the values: types, null, money in minor units, dates in UTC.

## What was fixed?
- `inventory.changed`'s `source` named neither `cancel` nor `marketplace`, the sources of a cancelled order's stock put back (`pg_order_stock_put_back()`): an integration filtering on the listed keys dropped every restock. Both are listed now (`tests/webhook_payload_values_test.php`).
- `order.shipped` from the order screen's save sent `ship_date: ""` when the date was cleared in the same save as a new tracking number; the field is a day or null. `update_order.php` now uses `pg_shipment_event_ship_date()` (`includes/fn/shipping.php`).
- `order.created` sent `order_number` as an integer from a counter sale (`local_order.php`) and for a shop's very first order (no `next_order_number` row yet); every other order event and the field list give a string. Both paths cast to string; the "a counter sale sends it as a number" note is gone from the field.

## What was read and found clean?
- Every payload function of the payload test run on its fixture: each value has its declared type and nullability.
- Money: `amount`, `balance`, `amount_used`, `expired_amount`, `expected_value`, refund and commission amounts are integer minor units; dates are `gmdate('Y-m-d\TH:i:s\Z')` or null, days are `YYYY-MM-DD`.
- The literal payloads of customers, users, pages, product groups, zones, shipping methods, offers, files, forms, courses, mail bounces and order status moves cast their ids to integers.
- Left out as promised: quote links, store credit codes, booking manage tokens, form answers, card tokens.

## What is left?
- `calendar_event.reserved` and `ticket.checked_in` send `order_number` as an integer (declared so), while the order events send a string. Changing either breaks receivers built on it.
- `order.cancelled`'s `refund_status` lists `pending` and `failed`, which no path writes today (`pg_payment_cancel_outcome()` gives `refunded` or `manual_required`).
- `order.shipped`'s `tracking_numbers` says only a marketplace import sends one number; ShipWorks does too.
- `experiment.*`'s `goal_kind` does not list its keys (`form`, `order`, `click`, `page`, `pg_experiment_goal_kinds()`).
