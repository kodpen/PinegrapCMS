---
name: invoice-several-overview
description: One invoice for several orders, start file: what it is, the decisions that bind it, its parts by their screens, which file holds what, what was left out, how a new reader is added
---

## What is it?
- One ERP invoice for two to 50 unpaid orders of one account, made on Accounting › Orders without an Invoice with "One invoice for the selected orders" (#20545; `[NEW] Added one invoice for several orders of an account, from Orders without an Invoice.`, #23916).
- The orders took the goods, so the invoice moves no stock. A cancel frees its orders; a return of one order finds its own lines.

## Which decisions bind it?
- Owner (2026-12-28, poll 614): the feature. In 2026.11.0 by his words of 2026-12-30 (`workflow/decisions-made-product-415.md`, `-484.md`, `-488.md`).
- Owner (2026-12-30, poll 13562): a line names its order, `erp_invoice_items.order_id` (`workflow/decisions-made-schema-145.md`).
- Owner (2026-12-30, poll 13573): only unpaid orders put on the account stand on one (`workflow/decisions-made-product-486.md`).
- Owner (2026-12-31): the account asks what the e-invoice says, so the minor units a document issued lower leaves are given up (`workflow/decisions-made-product-490.md`).
- Architect (2026-12-30, 2026-12-31): how it is kept and read, how one of its orders is paid, what the paper states; in the files below.

## Which file holds what?
- Kept and read, the writer and its refusals, an order paid apart: `invoice-several-orders.md`.
- Orders without an Invoice, the review window, the source test: `invoice-several-orders-door.md`.
- Payment Received, receipts, reminders, the aging: `-money.md`; which receipt is a payment service's: `-service-money.md`. Returns and cancel: `-returns.md`.
- Edit Invoice, the invoices list, print and mail: `-screens.md`. Delivery notes: `-waybills.md`.
- E-documents: `-edoc.md`, and the minor units given up: `remainder-edoc-lowered.md`.
- API, outbound, accounting sync, privacy, counter sale: `-outside.md`. A line's order: `-lines.md`.

## What was left out?
- An account setting "One invoice a month" that writes the draft by itself.
- An API route that makes such an invoice: the API reads one; no other screen, API call or job makes one.
- Orders with money received (a payment, a gift card, store credit): each takes its own invoice. A counter sale never shares one.

## What was weighed and not taken?
- A table joining invoices and orders: it would not say which line is whose.
- A receipt of one order's amount on the shared invoice that marks that order paid: every part payment would need an order's name, which the receipt screen does not ask.
- Refusing an invoice whose total Paraşüt cannot reach: its e-document goes down instead, never up.

## Which count stands behind the lowered e-document?
- By arithmetic alone (2026-12-31): each order's total was one Paraşüt reaches, yet the sum of 2 to 50 of them was not for 622 of 4,000 invoices at one rate of 20% and for 845 of 4,000 with mixed rates; the nearest total it reaches is one minor unit down for each rate. The step's test sends the same 4,000: none refused, none above the ERP total.

## How is a new reader of an invoice's order added?
- It asks `includes/erp/invoice_orders.php`, never `erp_invoices.order_id` alone: the header reads 0 on a shared invoice as on a typed one. `tests/invoice_order_readers_test.php` fails on a new function that names the column.
- A read that cannot be right for several orders (a paper for one order alone) refuses with a sentence and never picks the first order.

## Which page of the user documentation tells it?
- `/erp#order-flow-one-invoice` (`workflow/user-docs-pages.md`).

Related: docs/memory/erp/invoice-several-orders.md, docs/memory/erp/invoice-several-orders-door.md, docs/memory/erp/invoice-several-orders-edoc.md, docs/memory/erp/remainder-edoc-lowered.md
