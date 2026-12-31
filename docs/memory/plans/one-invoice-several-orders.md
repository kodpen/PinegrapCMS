---
name: one-invoice-several-orders
description: Plan (#20545; owner 2026-12-28, into 2026.11.0 on 2026-12-30): one sales invoice for several orders of one account, made on Orders without an Invoice; steps OI1-OI10
---

## What is asked?
- Owner (2026-12-28, poll 614): one invoice for several orders of one account; in 2026.11.0 by his words of 2026-12-30 (`workflow/decisions-made-product-415.md`, `-484.md`, `-488.md`). A café buys on account four times a month and gets one invoice.
- Today an invoice is made from one order: four papers a month, or one typed invoice that takes the goods out of stock again.

## How is it kept? (Architect, 2026-12-30)
- Owner (2026-12-30, poll 13562): `erp_invoice_items.order_id` (INT UNSIGNED NOT NULL DEFAULT 0, `KEY idx_order`), a new step of 2026.11.0 (`workflow/decisions-made-schema-145.md`).
- A combined invoice: `erp_invoices.order_id` is 0, every line names its order, each order's `erp_invoice_id` is the invoice. An invoice of one order keeps its header; its new lines name the order too, older lines stay 0 and are read through the header.
- The lines keep the tie after a cancel frees the orders. "Typed" (moves stock): no order on the header and none on a line.
- One module, `includes/erp/invoice_orders.php`: the orders of an invoice, the order of a line, "typed" as a function and as SQL, an order's live invoice (`erp_invoice_for_order()` asks it). Once a group's step has landed none of its files asks `erp_invoices.order_id` itself.

## Which orders may stand on one?
- Owner (2026-12-30, poll 13573): "Yalnız ödenmemiş, hesaba yazılanlar" (`workflow/decisions-made-product-486.md`).
- Two or more, at most 50; one ERP account, one currency, one price mode (with or without tax); billable, no invoice, not marked "Invoiced outside Pinegrap"; nothing received on them (no payment, gift card or store credit); no counter sale.
- Each refused order is named with its reason; with fewer than two left nothing is written.

## What does the invoice hold?
- The orders by day, then number; each order's lines as `erp_order_lines()` builds them, its charges with it; each order's total checked as today, one mismatch refuses all.
- One number, one issue day, one due day by the account's terms, the rate of the issue day, one movement on the account; one transaction, under every order's lock taken in ascending id.
- No stock moves: the orders took the goods.

## What happens after?
- Paid in full: every order is marked paid, each as its own invoice does it today. Part paid: none.
- Cancelled: every order is free again and waits on Orders without an Invoice.
- A return of one order finds its own lines; its credit note names that order.
- Print and mail group the lines under "Order <number>, <day>"; each order's screen shows the shared invoice.
- An e-document goes out as a typed invoice's does, with every order's delivery notes. Where a paper needs one order's facts and the orders differ, the send is refused and the difference named.

## What are the steps? The architect marks lines `free`.
- OI1 (M) `free` The column's step and baseline line; the module and its tests; `erp_invoice_from_order_locked()` writes each line's order. Memory `erp/invoice-several-orders.md`.
- OI2 (M) `free` after OI1: `erp_invoice_from_orders()` with the refusals above, called by nothing yet; the stock group of `one-invoice-several-orders-readers.md`.
- OI3 (M) `free` after OI2: the money group.
- OI4 (M) `free` after OI2: returns and cancel.
- OI5 (M) `free` after OI2: screens, print, mail.
- OI6 (M) `free` after OI2: delivery notes.
- OI7 (M) `free` after OI2: e-documents.
- OI8 (M) `free` after OI2: the rest. OI3 to OI8 run side by side.
- OI9 (M) `free` after OI3-OI8: the door and the source test, as that file says.
- OI10 (S) after OI9, by the architect: close-out; both files are deleted.

## What is left out?
- An account setting "One invoice a month" that writes the draft itself; an API route that makes one (the API reads it); orders with money received.

Related: [[erp-order-documents-flow]], [[erp-books-start-date]]
