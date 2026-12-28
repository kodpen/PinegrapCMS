---
name: workspace-order-ship-change
description: The order kind's ship action (plan step AR7): Mark as shipped for one address proposed on a card, its fields, checks, writer, tier 3 and the e-mail line
module: order_ship_mark
---

## What is it?
- Action `ship` of the `order` kind in `ws_change_types()`, beside `update` and the documents (`assistant-chain-order-documents.md`); its fields are the kind's `ship` list, read by `ws_change_fields_for()` and `ws_change_field()`. Code: `includes/workspace/change_order_ship.php`.
- Proposed like every kind: Claude's `changes`, Pinegrap AI's `propose_change` (action `ship`, field may be empty), an application's `workspace.changes.propose`. The person applies it on the card.

## Which fields?
- `address_id` (int): the ship_tos row. Left out, the order's only address is written into the stored list (`ws_order_ship_fill()`), so the card names it; with two or more the refusal lists them as "id (name, city)", which is how a model learns the ids.
- `parcels` (value kind `parcels`, [20, 100]): a list of {number, carrier}; plain numbers, comma lines or a JSON list are taken (`ws_order_ship_parcels_value()`). Carrier at most 20 characters, the row's width; '' leaves the parcel's own.
- `ship_date` (date): today at apply when left out; a day after today is refused.
- None has a column, so a stale proposal is caught by the check, not by comparing values.

## What is checked, at proposal and at apply?
- `ws_order_ship_check()` from `ws_change_check()`: `ws_order_ship_refusal()` (cancelled, no address, which address, comma in a number, future date), then View Order's own rule read again: `pg_order_ship_mark_read()` must say `offered` (not incomplete, no number on the address its customer was told of, a carrier label's aside, a line left to ship), else "This shipment can no longer be marked shipped."
- Goods that are not in the shop yet: refused with the units that wait. With `parcels`, and nothing counted before, it goes on (`ws_order_ship_takes()`): a number is recorded wherever it is told, with 0 shipped.
- The rest of a pack closed short, its box counted already, is refused with the same text (`commerce/left-the-shop-counted-once.md`).

## How is it written?
- `ws_change_write_order()` hands it to `ws_order_ship_write()`: `update_order()` with `ws_order_ship_request()`, which is `pg_order_ship_mark_request()` (every line shipped as far as it is in the shop, less what a pack closed short left out) on the ship date, each number with `pg_shipment_carrier_value()` of its carrier as a chosen carrier. So the shipped event, the customer's e-mail, SMS and the invoice on shipment follow as they do for the button. Audit line: an order update.

## Tier and card?
- Tier 3 in `ws_change_tier()` and `ws_assist_change_tier()` (action list with delete and invoice): it mails the customer, so it is always asked and never undone.
- Card: action label "Mark as shipped"; parcels shown "number (carrier)"; the address as name and city (the name in the order its country writes it; `ws_order_ship_address_label(…, false)`; refusals put the id first, for a model). Line "The customer is told by e-mail." only where `pg_order_shipped_mail_status()` is `ready`, the order is not a marketplace's and it has an address to write to (`pg_order_ship_mail_address()`) (`ws_order_ship_mail_warning_of()`).
- What waits before it (a box to open, units on their way) stands before that line. A row of a card of many orders says it of the address it ships alone (#22547); a single order's card names each address.
- Not taken (plan): refund, store credit, Mark as paid, deleting an order.

Test: `tests/workspace_change_order_ship_test.php`.
