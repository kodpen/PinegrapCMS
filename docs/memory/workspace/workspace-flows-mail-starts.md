---
name: workspace-flows-mail-starts
description: The seven flow starts of the shop's automatic e-mails (order.abandoned, order.review_due, credit.expiring, access.ending…); flows only, the _key, waiting
module: events
---

## What are they?
- `pg_event_mail_starts()` (fn/events.php): "A cart is left", "An order is ready to be reviewed", "A product is ordered", "Store credit ends soon", "Bought access ends soon", "A subscription's price changes", "A subscription is changed": each the moment an automatic e-mail is due.
- For flows alone: recorded with `pg_event_record()`, never `pg_announce()`; no webhook, nothing in `includes/api/`, no line in a watching channel. Kept only while an active flow starts on it (`pg_event_workspace_on_demand()`).
- Announced: a due review and an ordered product ([[workspace-flows-review-due-start]]), "A subscription's price changes" and "A subscription is changed" ([[workspace-flows-subscription-change]]), `access.ending` by its job pass ([[workspace-flows-access-ending-start]]), "A cart is left" and "Store credit ends soon" ([[workspace-flows-cart-credit-starts]]). Those no code announces are named in `tests/workspace_profile_start_events_test.php` (`workspace_profile_start_events_unannounced()`).

## What may the payload hold?
- Ids and plain facts, the `ws_flow_event_outputs()` of the event; `order_number` stands beside every `order_id` (`pg_event_number()`). Never a link or a text made for the customer: those are built at send ([[workspace-flows-email-record-fields]]).

## How does a record start a flow once?
- `_key` in the payload, lower case, names the record. `ws_events_start()` takes it out of the values and `ws_flow_event_own_key()` makes the run's `start_key` of it, so the same record told twice starts each flow once.

## Over a flow's 60 starts an hour?
- None is dropped: they wait and start in order, as joins do (`ws_starts_event_waits()`, [[workspace-flows-starts-wait]]).
