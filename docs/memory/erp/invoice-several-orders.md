---
name: invoice-several-orders
description: Which orders an invoice stands for (includes/erp/invoice_orders.php): on its header or on its lines (erp_invoice_items.order_id), when it is typed, what a writer of lines sets
---

## Where does an invoice say which orders it stands for?
- An invoice of one order names it on its header (`erp_invoices.order_id`), and each line names it too (`erp_invoice_items.order_id`). Lines written before 2026.11.0's step 11.0.465 hold 0 and are read through the header; no row is filled.
- An invoice of several orders holds 0 on the header and an order on every line; each of those orders holds the invoice in `orders.erp_invoice_id`.
- A typed invoice (written by hand, by a repeat or over the API) holds 0 in both.
- A cancel leaves the lines as they are, so the paper still says whose they were. `erp_invoice_cancel()` frees the order of the header alone: the orders of a shared invoice stay tied to the cancelled one until it asks `erp_invoice_orders()`.

## How is one invoice written for several orders?
- `erp_invoice_from_orders($order_ids, $options)` (`includes/erp/invoice_from_orders.php`): two to 50 orders. Refused by name: a counter sale, one invoiced here or outside, not complete, not put on the account (`orders.erp_on_account`), without an account, or with anything received (payment, gift card, store credit, refund, receipt).
- The first order left, by day and number, sets the account, currency and price mode; one that differs is refused. The rest is written while two are left. One total that does not match refuses them all.
- Under every order's invoicing lock, in ascending id. The payment of an order does not wait for that lock, so the last `UPDATE` of the orders asks again, and one changed order takes all back, the number too.
- The rate is the issue day's, not the orders' own. A header fact (payment method, ship day, carrier) stands only where every order says the same. An earlier delivery note is tied, but writes no ship day back.
- `erp_invoice_orders_review($order_ids)` answers who may stand on it and why not, and writes nothing: a screen asks it.
- Shared with the invoice of one order (`order_bridge.php`): `erp_order_invoice_items()`, `erp_order_invoice_build()`, `erp_order_invoice_write($head, $parts)` (inside the caller's transaction, 0 when it failed), `erp_order_invoice_take_waybill()`.

## Who is asked?
- `includes/erp/invoice_orders.php`, never the header's column alone: it reads 0 on an invoice of several orders, as on a typed one.
- `erp_invoice_orders($invoice)`: the orders, in the order of the lines. The row given must hold `id` and `order_id`. `erp_invoice_orders_from($invoice, $lines)`: the same from lines already read.
- `erp_invoice_line_order($invoice, $line)`: a line's order.
- `erp_invoice_is_typed($invoice)` and `erp_invoice_typed_sql($alias)`: no order on the header and none on a line. Such a sales invoice takes its goods out of stock; one from orders does not, the orders took them.
- `erp_invoice_of_order($order_id)`: the order's sales invoice that is not cancelled, by its header or by a line; `erp_invoice_for_order()` asks it. Order 0 has none.

## What does a writer of invoice lines set?
- `erp_invoice_line_order_set_sql($order_id)` in the `INSERT`: empty while the column is missing, so an invoice is written before the upgrade has run too.
- Order's invoice (`erp_invoice_from_order_locked()`): the order. Typed invoices, repeats, quotes and purchase orders: 0.
- A return (`erp_invoice_return()`) writes 0 on its lines and takes the header from its invoice. Right for one order. For several both would be 0 and the return would read as typed: its lines have to take the order of the line they give back.

## What happens while the column is missing?
- `erp_invoice_line_orders_ready()` is false then, no statement names the column, and the header answers alone, as before.

Related: docs/memory/erp/erp-order-documents-flow.md, docs/memory/erp/erp-books-start-date.md, docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/workflow/decisions-made-schema-145.md
