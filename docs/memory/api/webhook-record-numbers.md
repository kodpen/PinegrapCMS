---
name: webhook-record-numbers
description: Every webhook event that names an order, invoice or quote by its id gives the number beside it (order_number, invoice_number, quote_number), null for none; where each is read, what a flow offers
module: events
---

## Which number does an event give?
- Beside every `…order_id`, `…invoice_id`, `…quote_id` of an event stands `…_number`, the number people know the record by. An order's id is another order's number, so a message written with the id named the wrong order.
- A text; null for none: no record, a cart, a draft. `pg_event_number()` in `includes/fn/events.php` decides it (empty and 0 are none). Older exceptions stay: `calendar_event.reserved` and `ticket.checked_in` give an integer.
- `remote_order_id` is the marketplace's own number and has none beside it.

## Where is it read?
- With the event's own row, by a subselect: `cart_quote.*` (`pg_cart_quote_announce()`), `erp.invoice.*` (order, returned invoice, quote), `erp.waybill.*`, `erp.receipt.*`, `erp.quote.*` (`includes/erp/events.php`).
- Handed over by the caller, no read: `credit.used`, `referral.rewarded`, `form.submitted` of a record an order made.
- One read when the status moved: `commission.status_changed`.
- `pg_credit_event_data()` makes a whole number of every numeric extra, but `order_number` stays a text.

## What about an invoice's quote?
- `erp.invoice.*` had no quote at all: `quote_id` and `quote_number` came together, named as in `GET /erp/invoices/{id}`.

## What does a flow offer?
- The number wherever it offers the id (`ws_flow_event_outputs()`): `form.submitted`, `erp.invoice.*` and `referral.rewarded` "Order number", `erp.receipt.created` "Invoice number".

## What about a new event?
- `tests/event_order_numbers_test.php` fails on an event, or a flow's list, with such an id and no number.

## Who sees it?
- Whoever is sent the event: no permission is asked beyond the event's own, as for the events that had the number before.
- Architect (2026-12-31): this stays, although an API answer gives an order's number only to a key that may read orders (`api-record-numbers.md`). The events with a number are released and running automations read it. An event tells the news of one record to an application connected for that event; an answer pages through every record.
- Asking the record's permission for an event too would change a released behaviour: the owner's decision, not a fix.

Related: docs/memory/api/api-webhook-event-payloads.md, docs/memory/api/api-webhook-event-scopes.md, docs/memory/workspace/assistant-record-numbers.md
