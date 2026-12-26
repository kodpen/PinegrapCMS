---
name: order-staff-note
description: The note the staff keep on an order (orders.staff_note, never the buyer's orders.notes): where it is read and written, who may, how two savers are kept apart, and every place that must not show it
module: order_staff_note
---
## Which note is this?
- An order has two notes. `orders.notes` is the buyer's (`order-buyer-note.md`); `orders.staff_note` (TEXT NULL, 2026.11.0) is the staff's: plain text, at most 2,000 letters (`PG_ORDER_STAFF_NOTE_MAX`), NULL for none.
- Owner (2026-12-26, poll 576): an order gets a note of the staff.

## How is it written?
- Only through `includes/fn/order_staff_note.php`. A person's edit: `pg_order_staff_note_save($id, $value, $was)`. Words the software adds (why goods were exchanged): `pg_order_staff_note_add($id, $value)`, a new line under what stands there; it never replaces.
- Both write only when the stored text is still the one they read (compare in the `UPDATE`). A save from a screen opened earlier answers `conflict`: nothing is written, the other's words are shown and the typed ones stay in the box.
- Every change is an audit entry of the order with the words. "Changed by" on the card is read from the newest one (`pg_order_staff_note_changed()`): no column holds it, so a trail that was cleaned names nobody.
- The site log names the order number alone, never the words.

## Who reads and writes it?
- View Order: the "Staff note" card, saved by `edit_order_staff_note.php` with a form of its own; empty, it is one quiet "Add a note". Whoever opens the screen has commerce access and may edit: there is no read-only View Order. The card is not printed with the screen.
- The API's order (`staff_note`): read with `orders:read`, written with `orders:write`; over 2,000 letters is refused with 422, an empty text removes it. MCP answers the same.
- A Workspace change of an order (`ws_change_types()`), asked of the person like its other fields. A channel a customer may read along in is not told that the note changed (`ws_change_decision_left_out()`).
- The orders export: `staff_note`, the last column, only when an order of the file has one.
- A person's data export (every column of the order) and the erasure (`includes/fn/privacy.php`).

## Where must it never be?
- Anything a buyer reaches: My Account, the order view widget, the classic order view, receipt, printed order, packing slip, invoice, e-mails, the storefront API, feeds, page data; also webhooks, flow events and the fields a flow reads (`ws_scheduled_record_types()`), since a run may write to the buyer. No flow or scheduled action writes it either: it would replace people's words unread.
- `tests/order_staff_note_test.php` lists the only files that may name the column: a new reader is red there until it is added on purpose. A reader of the whole `orders` row names its fields one by one; it never walks the row into an answer.
- Not copied to an order made again, combined, renewed or imported. Not searched, sorts nothing.

## What about a site whose upgrade has not run yet?
- `pg_order_staff_note_ready()` is false: no card; the API answers null and refuses a write with a text that says to run the update.

Tests: `tests/order_staff_note_test.php`.

Related: docs/memory/commerce/order-screen-overview.md, docs/memory/release/columns-ahead-schema-batch.md
