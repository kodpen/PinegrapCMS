---
name: invoice-several-orders
description: Which orders an invoice stands for (includes/erp/invoice_orders.php): on its header or on its lines (erp_invoice_items.order_id), when it is typed, how an order on a shared invoice is paid
---

## Where does an invoice say which orders it stands for?
- An invoice of one order names it on its header (`erp_invoices.order_id`), and each line names it too (`erp_invoice_items.order_id`). Older lines hold 0: the header is read.
- An invoice of several orders holds 0 on the header and an order on every line; each of those orders holds the invoice in `orders.erp_invoice_id`.
- A typed invoice (by hand, repeat or API) holds 0 in both.
- A cancel leaves the lines, so the paper still says whose they were. What it frees, and how one order is returned: `invoice-several-orders-returns.md`.

## How is one invoice written for several orders?
- `erp_invoice_from_orders($order_ids, $options)` (`includes/erp/invoice_from_orders.php`): two to 50 orders. Refused by name: a counter sale, one invoiced here or outside, not complete, not put on the account (`orders.erp_on_account`), without an account, with anything received (payment, gift card, store credit, refund, receipt).
- The first order left, by day and number, sets the account, currency and price mode; one that differs is refused. The rest goes while two are left. One total that does not match refuses all.
- Under every order's invoicing lock, in ascending id. A payment does not wait for that lock, so the last `UPDATE` of the orders asks again; one changed order takes all back.
- The rate is the issue day's. A header fact (payment method, ship day, carrier) stands only where every order says the same.
- Architect (2026-12-31): an e-document states the last ship and payment day (one unknown: the issue day), that shipment's carrier, `DIGER` for mixed payments; no "last" or "other": refused; a person's entry goes first.
- `erp_invoice_orders_review($order_ids)`: who may stand on it and why not; writes nothing.

## Who is asked?
- `includes/erp/invoice_orders.php`, never the header's column alone: it reads 0 on an invoice of several orders, as on a typed one.
- `erp_invoice_orders($invoice)`: the orders, in line order. The row holds `id` and `order_id`. `erp_invoice_orders_from($invoice, $lines)`: the same from lines already read.
- `erp_invoice_line_order($invoice, $line)`: a line's order. `erp_invoice_one_order($invoice)`: the order of an invoice of one, else 0. More, for SQL and money: `invoice-several-orders-money.md`.
- A module of `includes/fn/` may load the file itself.
- `erp_invoice_is_typed($invoice)` and `erp_invoice_typed_sql($alias)`: no order on the header and none on a line. Such a sales invoice takes its goods out of stock; for one from orders the orders did.
- `erp_invoice_of_order($order_id)`: the order's sales invoice that is not cancelled, by its header or by a line; `erp_invoice_for_order()` asks it. Order 0 has none.

## How is an order of a shared invoice paid?
Architect (2026-12-31):
1. A person's record on one of its orders is refused, in one sentence that names the invoice; the payment is recorded on the invoice. The API's Payment Received counts as a person. Reason: such a receipt would have to name one order, and the receipt screen has no such field.
2. Money a service reports marks that order alone paid; the invoice stays open and no receipt is written by itself. The order's ERP card says so until the receipt is on the invoice. Reminders, late fee and credit limit ask at most the sum of the unpaid orders.
3. A part receipt is the invoice's. Paid in full, the orders left are marked paid; one paid through the service is not touched.

Related: docs/memory/erp/invoice-several-orders-money.md, docs/memory/erp/invoice-several-orders-waybills.md, docs/memory/erp/invoice-several-orders-returns.md, docs/memory/erp/invoice-several-orders-lines.md, docs/memory/erp/erp-order-documents-flow.md, docs/memory/erp/erp-books-start-date.md, docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/workflow/decisions-made-schema-145.md
