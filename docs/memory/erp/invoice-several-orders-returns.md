---
name: invoice-several-orders-returns
description: Returns, refunds and cancel of an invoice of several orders: which order a credit note's line names, how one order's lines and totals are found, what a cancel frees
module: returns, return_tickets, shipment_correction, order_refund_attempts, refund_money_elsewhere
---

## Which order does a credit note name?
- Each line names the order of the line it gives back; the header repeats its invoice's, so it is 0 for an invoice of several orders. With 0 on the lines too the note would read as typed (`erp_invoice_typed_sql()`) and its goods would come into the stock twice.
- A line written before the column holds 0 and is read through the header (`erp_invoice_line_order()`); its return line names the order.

## How is one order found on an invoice it shares?
- `erp_invoice_shares_order($invoice, $order_id)`: header 0 and a line names the order. False for the order's own invoice, so every one-order path stays as it was.
- `erp_invoice_order_lines($invoice, $lines, $order_id)`: its lines. `erp_returnable_lines()` gives every line its resolved `order_id`.
- `erp_invoice_order_sold()` and `erp_invoice_order_returned()`: its totals. The header's `grand_total` and `erp_invoice_returned_total()` are the whole paper's: with them another order's return would pass for this one's.
- In SQL: `erp_invoice_names_order_sql()` (this order's invoice or credit note?), `erp_invoice_line_order_sql()` (this line's order?).
- `erp_order_refund_lines()` holds the order's own lines; its key `shared` is the order's id there, 0 otherwise.

## How is a return over several orders worked out?
- `erp_return_build()` works each order out alone and adds them up, as the invoice was summed. A credit line below zero comes back with its own order's goods, never with those of another order at the same rate. One order refused refuses all.
- Whether prices held their tax is asked per order.

## What if only one order of the invoice is cancelled?
- The invoice is not cancelled for one order: that would take it from the others. The order's own lines are taken back with a return invoice; the Workspace's "cancel the invoice" change is refused with that sentence.

## What does the one-press return of an order take?
- `erp_order_flow_return_rest()` (the Workspace's "return invoice" change) takes what is left of the order's own lines, and measures "refunded in full" by what the order sold there. `ws_order_document_facts()` says the order's own amount left and counts only a return invoice that names the order as made.

## What of an order a payment service was paid for, with no receipt?
- Its return, its refund and its credit note go as for any order: the refund is limited by the order's own total less `refunded_amount` and what was paid back for that order, and the credit note takes its lines off the account.
- `erp_invoice_cancel()` leaves `orders.paid_at` alone: the order stays paid, waits for an invoice again, and no receipt or refund is written. Its ERP card says so (`erp_auto_receipt_freed_note()`) until a receipt or a new invoice is there.

## What does Return an Invoice show for such an invoice?
- "Order #…" under each line. Opened from an order, the form is filled with what is left of that order, the others' lines empty.
- The notes about goods not sent yet and about valid tickets lead to each order that has them.

## What does a cancel free?
- Every order `erp_invoice_orders()` names: each waits on Orders without an Invoice again. An order that stands on another invoice by then keeps it.

## What do the reports do?
- Order profit takes a return's share by the lines of the order (`erp_order_profit_return_shares()`). Goods lost keys such a sale by invoice and order (`erp_profit_goods_lost_sale()`), so one order's return never covers another's lost goods.

## What of a corrected shipment?
- `pg_shipment_correction_invoiced()` finds the shared invoice too; `erp_invoice_ship_date_follow()` decides what day it states.

Related: docs/memory/erp/invoice-several-orders.md, docs/memory/erp/erp-order-documents-flow.md
