---
name: assistant-chain-many-orders
description: One job for many orders (invoice, delivery note, label, shipped) as one card of rows: limits, what it says first, a run cut off, one row corrected, functions to reuse
---

## How are many orders invoiced, labelled or marked shipped in one go?
- One bulk card of kind `order`: `action` `update`, `operation` `run`, `value` the steps (`invoice`, `waybill`, `label`, `ship`, comma apart), `ids` or `filter` (status, from, to, paid). `values`: order id => address_id, parcels, ship_date.
- `includes/workspace/bulk_orders.php`, on the card of rows of tasks (`bulk_work.php`, `assistant-bulk-work.md`): no engine of its own. No application rule, job, leave or automatic tier applies it: a person presses.
- A row is one step of one order and, for a delivery note, label or shipped mark, of one address. Tracking numbers of an order with several addresses need `address_id`; without it the row is refused by name (#22610). An order's rows stand together in the order they are worked: invoice, delivery note, label, shipped.
- What the assistant is told of it: `ws_bulk_orders_guide()`, only when a request is about orders (`assistant-change-kinds-on-demand.md`).
- `from` and `to` are days in the site's time zone.

## What does a row do?
- What the order's own card does: checked by `ws_changes_input()` when proposed and again when applied, written by `ws_change_write()` (`assistant-chain-order-documents.md`). A step the order cannot take is named under "Not proposed" with its reason; the rest stay. A failed row is listed as `#<number>: <reason>` and holds no other.

## What are the limits?
- 200 rows a card (`WS_BULK_CREATE_MAX`), 20 labels (`WS_BULK_ORDERS_LABELS`, the Orders list's own bulk limit); the rest are left out by name.
- A run is 10 rows or 15 seconds (`WS_BULK_PRESSED_SECONDS`), whichever is first.

## What does the card say before the press?
- An invoice's row: the order's own currency; the heading's total: base (#24033).
- Steps with their counts, orders, total (only orders with a waiting row), what is not undone for each step, that the carrier may charge (on the label's row), that the customer is told by e-mail (shipped), the rows left out.
- "Apply" asks once for the whole card, for one waiting row too. "Apply … alone" asks its own step's sentence first (`asks` of a row), in a channel and in the Assistant column (`assistant-card-asks-once-more.md`). No Undo.

## What if a run is cut off?
- The row in hand is `lost`, saved before the write. The next run settles it (`ws_bulk_orders_settle()`): the invoice, delivery note or label is there: applied; an invoice or delivery note is not there: not applied, ask again. A label or a shipped mark nobody can tell stays "Not known", never written again: the carrier may have charged.
- Two processes never take one row: `ws_bulk_step()` holds a lock, the second answers busy.

## What happens to the card when one row is corrected?
- A newer card for one order's step takes that row alone (`change_twins.php`); the older card keeps the others, with a new total, and says that a row stands on another card.

## Who sees it?
- Whoever manages orders: the asker every row, others the first five. Without that right the card is closed, with no name and no amount.
- Pinegrap AI needs `orders:read`, and takes ids only of orders it read; a filter needs none.

## How does another kind of rows join?
- As overdue reminders did (`assistant-chain-overdue-reminders-many.md`): a file with its own find, input, count, summary, confirm and settle; it joins `ws_bulk_pressed_is()`, `ws_bulk_work_is()` and the dispatches in `bulk_work.php`.

## Where is it tested?
- `tests/workspace_bulk_orders_test.php`: a failed row, two processes, a killed run, one row corrected. 200 invoices: card in 0.6 s, each run about 0.2 s (sandbox). PR #21960.

Related: docs/memory/workspace/assistant-bulk-work.md, docs/memory/workspace/assistant-chain-order-documents.md, docs/memory/workspace/assistant-chain-order-label-restock.md, docs/memory/workspace/assistant-replaced-card-told.md
