---
name: api-follows-order
description: The Site API, MCP, the webhooks, the flows and the assistant name an order and the one that follows it (an exchange, goods sent again): the fields, who is told, what a page of orders and returns costs
module: order_follow_fields
---

## Which fields say it?
- Order (`orders.list`, `orders.get`): `follows_kind` ('' for a sale of its own, `exchange`, `resend_…`), `follows_order_id`, `follows_order_number`, `return_paid` (minor units a return paid of it) and `followed_by` (`order_id`, `order_number`, `follows_kind`, `status`, oldest first; an order not completed is left out). `totals.total` stays the order's own.
- Return (`OrderReturn`): `exchange_order_id`, `exchange_order_number`; null while the exchange order is cancelled or not completed.
- Events `order.created`, `status_changed`, `shipped`, `delivered`, `packed`, `pack_short`, `cancelled`: the kind, id and number, added to all of them in one place, `pg_event_order_follow()` in `pg_announce()`; an announcing place writes none. The return events carry the exchange order.
- A flow's order record: "A sale of its own", "Exchange or sent again", "Follows order", "Covered by a return"; the same names can be searched by in Find records.

## Who is told of the other order?
- A key with `orders:read`. `orders:write` alone sees the order's own kind and `return_paid`, the other order's id and number as null and `followed_by` empty; nothing is read for it. The storefront API names no other order.
- A webhook subscription hears order events only while its application may read orders (`api-webhook-event-scopes.md`). A flow gets the number only where its owner may read that order (`ws_change_allowed()`). The assistant gets the exchange order as a `<#order:id>` tag.

## What may a storefront return answer?
- `status_label` can read "Exchanged" and `refund_deadline` can be null once the exchange took the whole worth; the schema says so.

## What does it cost?
- A page of orders asks `pg_orders_follow_chain()` once: one query, a second only where an order of the page follows another.
- A page of returns goes through `pg_return_rows_exchanged()` BEFORE `api_order_return_payments()`: the payments ask each row whether its refund still falls due, and an unprepared exchanged return answers with ten queries of its own.
- 100 exchanged returns: 1,129 queries and 190 ms before, 135 and 91 ms now; 250 orders 28 queries, now 29, or 30 with followers, the time within 2 ms (measured 2026-12-27, 4,000 orders).

## Tested?
- `tests/order_follow_fields_test.php`: each door above, the number of reads, the order of the two calls.

Related: docs/memory/commerce/order-follow.md, docs/memory/commerce/order-follow-named.md, docs/memory/api/api-returns.md
