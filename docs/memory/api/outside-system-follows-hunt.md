---
name: outside-system-follows-hunt
description: Bug hunt (2027-01-01): a warehouse or bookkeeping program that keeps its copy of the shop from the webhooks and reads the API where an event tells it to; steps walked, fixed, clean, left
module: shipping, order_status, returns_kept, subscriptions, contact_merge_move, privacy_erase_state
---

## Can an outside program follow the shop by its webhooks?
- Yes, with a daily read of the lists beside them: `GET /orders` and `/returns` with `modified_since`, `/subscriptions` and `/products` with `updated_since`. Several changes have no event and are found only there.

## How was it tried?
- A sandbox with a subscription to every event and a payment service of its own. Each step: stamps set back, every order, return, subscription, product, contact and gift card read over the API before and after, the queued events and the lists compared with what changed.
- A record whose answer changed and that is in no list and no event is the fault looked for.

## What was fixed? (PR #24137)
- A parcel on its way, delivered or returned by the carrier moved `shipping_state`, and `GET /orders?modified_since=` did not list the order (`api/api-orders-list.md`).
- An erased person's orders, returns, withdrawals and subscriptions, and other people's orders that carried their answers, were not listed: a copy kept the person's data.
- Orders a merge of contacts moved were not listed: the copy named a contact that answers 404.
- A return whose exchange order was cancelled or restored was not listed.
- A subscription whose customer was told of another price (`new_amount`) was not listed.
- The event catalogue said `order.return.refunded` comes with `unclear: true`, and did not say that an export announces no `order.status_changed`.

## Where did copy and shop agree?
- Orders: placed, paid by card, transfer arrived and undone, cancelled, restored, notes; refunds by amount and by lines, unclear then paid and not paid, less given than asked, come back, all that was left.
- Returns: every move, without goods, refunded, unclear, sent again, exchange order made.
- ERP on: two halves of a transfer, a receipt cancelled, an order cancelled and restored while part paid, a counter sale in two parts.
- Stock: a sale, a cancel, a set by its parts, a transfer, a place closed to sale and opened, stock set over the API.
- Subscriptions: made, skipped, taken back, paused, resumed, renewed, refused and retried, held and given up, cancelled, cancelled with its order.
- A pre-order: placed, its day moved, opened early, cancelled.
- Store credit: issued, used, expired, given for a cancelled order; gift card made, used, changed.
- No record came twice in one list.

## What does a program have to know?
- An order's `followed_by` changes without the order being listed: the new order is, with `follows_order_id`, and its events name it too.
- `erp.receipt.cancelled` has `invoice_id` 0: the receipt's own id finds the invoice in the copy.
- An account's `balance` is no change of its card: receipts and invoices are.
- A subscription held for an unclear charge has no event; it is listed with `next_charge_at` null.

## What was left?
- No event for a refund of an order without a return, nor for one that came back: #24148.
- A contact deleted or merged in the panel or erased, and an order deleted, are told by no event and no `GET /changes/deleted`: #24149.
- Not tried: two orders on one invoice, a refund from the ERP card, a change of a subscription's product or address, the same event delivered twice or out of order (read in `webhook-delivery-hunt.md`), marketplace orders, a real delivery over HTTPS.

Tests: `tests/outside_system_follows_test.php`. Related: docs/memory/api/api-orders-list.md, docs/memory/api/webhook-delivery-hunt.md, docs/memory/api/api-deleted-records.md
