---
name: invoice-several-orders-waybills
description: Delivery notes and the ship date of an invoice that stands for several orders: which goods, which address, which order a note is of, and which day and carrier the invoice states
---

## Which order does a delivery note of a shared invoice belong to?
- One: `erp_waybills.order_id` names it, and the note holds the goods of one of its addresses, as a note made from the order itself does. Orders with different addresses never share a note.
- `erp_waybill_data_from_invoice()` takes the order as its last argument, or finds it from the address (`ship_to_id`). With neither it refuses (`order_required`), with an order that is not on the invoice too (`order_unknown`); it never takes the first (`erp_invoice_waybill_pick()`, `includes/erp/invoice_waybills.php`).
- The save asks the same: a note tied to a shared invoice without an order is refused, as it would list goods the orders' notes list too.
- Before (#23826) such an invoice was read as typed: one note listed the goods of every order at the account's address.

## What is not offered twice?
- Units are counted by the order and its address, so a note made from the invoice, from the order or before the invoice counts the same. With nothing left the answer is `nothing_left` and the notes' numbers.
- `erp_waybill_invoice_other_notes()` leaves out the notes of all the invoice's orders; "one invoice, one note" holds for a typed invoice alone.

## What does New Delivery Note show for such an invoice?
- `add_erp_waybill.php?invoice_id=`: "Which order is the note for?", a row for each order with goods on no note, then that order's own question about its addresses. `&order_id=` names the order; a refused save keeps it.
- One order left opens at once. None left goes to the first note with a notice, or back to the invoice with the reason where no order takes a note (cancelled, no goods). A row that waits for a proof or for stock is no link.
- `erp_invoice_waybill_orders_left()` reads all orders together: 20 queries for 50 orders, one by one it was 903 (confirmed 1, 2026-12-31).

## Which ship date and carrier does the invoice state?
- Those every order says: the rule it is written by (`erp_invoice_orders_sale()`), used after the issue too (`erp_invoice_shipment_stated()`). Orders that left on different days, or one that has not left, give no day; each order's day is on its own note.
- A saved note fills an empty date or carrier only once all orders agree: an order's own ship day (`erp_order_shipment()`) first, else its first open note's.
- `erp_invoice_ship_date_follow()` compares the common day before and after a save, so an invoice whose orders no longer agree loses the day it had from them. A day of its own stays.
- The line about another date and "Use the order's date" speak of "the orders" and appear only when all agree.

## Can a note of a shared invoice be cancelled?
- No, as with any invoiced note (`erp_waybill_cancel_refusal()`): the invoice is what is reversed. One cancelled before the invoice is written gives its goods back.

Related: docs/memory/erp/invoice-several-orders.md, docs/memory/erp/erp-waybill-overview.md, docs/memory/erp/erp-shipment-date-follows-order.md
