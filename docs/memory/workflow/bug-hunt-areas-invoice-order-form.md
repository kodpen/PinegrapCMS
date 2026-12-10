---
name: bug-hunt-areas-invoice-order-form
description: The bug hunt of the Invoice an Order screen (add_erp_invoice.php, invoice_order_form.php) and the order-to-invoice writer it calls (2026-12-10): three faults fixed, what was read clean, what was left
---

## Which area was hunted?
- `add_erp_invoice.php` (Invoice an Order), `includes/forms/invoice_order_form.php` (the Order card, the Summary, the save bar) and what the screen calls in `includes/erp/order_bridge.php`. The writer's totals, lock and delivery note were hunted before: `bug-hunt-areas-order-to-invoice.md`.

## What was fixed?
- An order paid by a Stripe payment still processing or a pending PayPal capture got the order day as its invoice's payment date (VUK 509 internet sale field) before any money arrived: `erp_order_payment_date()` gives none for `pg_order_payment_may_pend()`, and settlement fills it when paid (`erp/erp-vuk-509-fields.md`).
- The Summary's Orders to invoice and Awaiting payment stopped at the picker's 500 rows and said nothing of older orders: a count query over every waiting order when the list is full, and a note (`ui/invoice-order-shared-form.md`).
- The notice after Create the Invoice read no `transaction_id`: a Stripe payment still processing got no notice, a pending PayPal capture and an order on the customer's account were told it awaited a bank transfer (`pg_invoice_order_form_created_notice()`).

## What was read clean?
- The gates: ERP access, the read-only accountant refused on arrival and on POST.
- The picker's filter matches the writer: billable status, a contact or an account, no live invoice (`orders.erp_invoice_id`, cleared by a cancel); a deleted contact with a linked account still offered.
- Labels escaped once, the charged currency's symbol, the empty first choice, Create disabled with nothing to pick, an array `order_id` refused, the order screen's refusal sent back to it.

## What was left?
- The picker lists the newest 500 first; the oldest waiting orders (the ones nearest the seven-day limit) are the ones left out. Sorting is a behaviour choice; the note now names the order screen as the way.
- An order whose lines were all saved for later or start later is offered and then refused by the writer; the refusal says why.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/invoice-order-shared-form.md, docs/memory/workflow/bug-hunt-areas-order-to-invoice.md
