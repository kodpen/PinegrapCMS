---
name: order-buyer-note
description: The note a buyer writes with an order (orders.notes): the one function that cleans and cuts it, the doors that write it, and every place that shows, prints, mails, exports, copies or erases it
module: order_note
---

## What is it?
- `orders.notes` (TEXT NULL, 2026.11.0): the buyer's own words about this one order, plain text, at most 1,000 letters (`PG_ORDER_NOTE_MAX`), NULL for none. Decision: `workflow/decisions-made-schema-99.md`.
- `pg_order_note_text()` (`includes/fn/order_note.php`) makes the stored text: tags out, line breaks kept, cut by letters, not bytes. Only what is written as a tag goes: "I <3 it", "< 5 kg", `<me@example.com>` and `<https://…>` stay, where `strip_tags()` would drop the rest of the note.
- A note stored earlier in a column added by hand stays as typed, so every reader escapes (`pg_order_note_html()`).

## Who writes it?
- The Express Order widget's field `notes` (`submit_order.php`), and a control named `notes` on the billing step, designed or a layout file (`billing_information.php`): `pg_order_note_save()`; an empty box clears it. The box gets `maxlength` 1000 unless the designer set less (`pg_order_note_box_limit()`).
- No starter or shipped template has the field: a site adds it in the designer, whose help says where the shop reads it.
- `POST` / `PATCH /orders/{id}` (`notes`): over 1,000 characters is refused with 422 on `notes`, never cut; an empty text removes the note.
- A Workspace change of an order (field flag `order_note` in `ws_change_types()`): cut like the checkout.
- Not the counter sale (`POST /orders`, the till), a marketplace import or a paid form.

## Where is it read?
- View Order ("Buyer's note", above the shipments), the printed order, the packing slip of every recipient (nothing says which parcel a note is about), the Pack screen and a wave (`pick-pack-notes.md`), a public note in ShipWorks (`shipworks-order-feed.md`). No heading and no empty box without a note.
- The order e-mail, of which the shop gets a copy: the generated receipt and the plain-text one print it. A designed page or a layout file that does not place it (`__order_notes`, `order_note`) gets it above the order, in the e-mail only: `pg_order_note_mail_html()`.
- The buyer's own order, as "Your note": the printed summary (`order_invoice_print.php`), the classic My Account order page, the order view widget above the order when the design does not place it. All three open only to the order's own account (the summary to an administrator too; the widget also to the browser that has just ordered).
- The orders export: `order_note`, the last column. There is no import of orders.
- The API's order and the `order.created` webhook: `notes`.
- The personal data export (every column of the order) and the erasure by hand, by request and by the retention rule (`pg_privacy_erase_tables()`), the audit trail's copy with it.

## Where is it not?
- Not carried to a renewal or to an order made again (Reorder): it is a word about the one order.
- Not in the search of the Orders list: the search reads what the cells show, and no cell shows the note.
- Not on Track Your Shipment (order number and e-mail, no sign-in): it shows no address, line or price either.
- Not on the carrier's label: nothing the buyer wrote goes there by itself. Not in the API's pick waves and packs, which carry no customer data.
- Not on a classic receipt page whose own layout file does not place `$order_note`; its e-mail has it.

## What about a site whose upgrade has not run yet?
- The checkout and the mails also run between an update's new files and its steps. Reading and writing go through `db_q()`, which fails quietly: the order is taken, without its note. The API's order answers `notes` null then (`api_order_state_columns()`).

Tests: `tests/order_note_test.php`, `tests/order_export_test.php`.

Related: docs/memory/commerce/express-order-notes-address-book.md, docs/memory/api/api-text-field-limits.md, docs/memory/release/upgrade-bridge-rule.md
