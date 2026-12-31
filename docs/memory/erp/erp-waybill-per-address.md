---
name: erp-waybill-per-address
description: An order sent to several addresses takes delivery notes for each of them (erp_waybills.ship_to_id): which lines enter, when a second note is refused, how the invoice is tied, the API's ship_to_id
---

## How many delivery notes does an order take?
- Notes of its own for each shipping address (`ship_tos` row) that has a line, one for each part its goods go in (`erp-waybill-in-parts.md`); the pair is `erp_waybills.order_id` + `ship_to_id`. A note holds only that address's lines; a line without an address then enters none.
- An order none of whose lines has an address (a counter sale, a store with shipping off, an order brought in without one) takes one note, `ship_to_id` 0, with all its lines at the account's own address; from its invoice too. A recipient's row without an address, as an old counter sale has, does not count as one.
- A donation (`products.selection_type`) is on no note, whatever its address: it is money, no goods (architect, 2026-12-23, #19217). An order or invoice of nothing but donations is offered none (documents card, the order list of Delivery Notes, the issued invoice's button) and refused one: `erp_waybill_goods()`, code `no_goods`, `POST /erp/waybills` 409 `no_goods`. Before, "One-Time Donation" was written on a note.
- A recipient without an address beside one with an address keeps its goods on a note of its own.
- `erp_waybill_order_deliveries($items, $recipients, $ship_to_id)` picks the lines: one address answers unasked, several without an id are refused (`ship_to_required`), an address no line goes to is `ship_to_unknown`. An address nothing, or only a donation, goes to does not count as one of several.
- Before PR #18689 an order took one note for all its addresses, addressed to the first.

## When is a second note refused?
- `erp_waybill_create_locked()` reads the address again before a number is taken; a note is refused where nothing is left on none, or more is typed than is left (`erp-waybill-in-parts.md`). Where the units are not known, the address's own open note refuses it (`erp_waybill_address_note()`).
- An open note with `ship_to_id` 0 on the order was written for the whole order, before the column: it refuses every address until it is cancelled. The upgrade changes no note.
- `ship_to_id` 0 is also a note typed by hand, for an invoice without an order, or for an order without an address.

## How are the notes tied to the invoice?
- The order has one invoice; `erp_order_invoice_take_waybill()` ties all its open notes to it, not the first only. The invoice's ship date and carrier come from the first note that has them.
- `erp_waybill_invoice_other_notes()` leaves the notes of the invoice's orders out of the "one invoice, one note" check; a typed invoice still takes one. An invoice of several orders: [[invoice-several-orders-waybills]].
- The write-back dates that recipient only (`ship_tos.id`), and the note's carrier and ship date are that recipient's (`erp_order_shipment($order_id, $ship_to_id)`).

## What does the API take?
- `POST /erp/waybills` takes `ship_to_id` with `order_id`, or with the invoice of an order; one address fills it. Several without it: 422 `ship_to_required`, field `ship_to_id`. An address of another order or without a line: 422 `validation_failed`. The note answers `ship_to_id`.

## Where does an address longer than 255 characters go?
- The note's address is cut at 255; the whole of it goes first into the note's Notes (`erp_waybill_long_address_notes()`), once. Before, the end (door number, floor) was lost without a word (#18645).

## Which screens write a note for each address?
- The order's documents card and New Delivery Note: erp-waybill-per-address-screens.md.
