---
name: one-invoice-several-orders-edoc
description: Plan one-invoice-several-orders, the e-document of a joint invoice (OI7, OI7b): its total and tax, sent lower where Paraşüt cannot reach it, the facts that take the latest, the minor units given up
---

## Why this file?
- The rulings on the e-document of an invoice of several orders, made while OI7 is written. The steps' PRs write theirs into `erp/prices-with-tax-parasut-kurus.md` and `erp/invoice-several-orders.md`; OI10 deletes this file with the plan's others.

## The total and the tax? (OI7; Architect, 2026-12-31)
- A joint invoice's total is the sum of its orders' totals, to the minor unit. Tax is never worked out again as rate times total.
- Counted before the step, by arithmetic alone: each order's own total was one Paraşüt reaches, yet the sum of 2 to 50 of them was not for 622 of 4,000 invoices at one rate of 20% and for 845 of 4,000 with mixed rates. The nearest total it reaches is one minor unit down for each rate.
- Such an invoice is never refused for it. Its e-document goes down, rate by rate, to the nearest total Paraşüt reaches, never up; the ERP invoice and everything stored stay as they are.
- It holds for invoices of several orders alone. A single order's rule is unchanged (`erp/prices-with-tax-parasut-kurus.md`); withholding rates stay as today and the PR counts their refusals.
- Send's answer and the e-Document card say that the document went lower and by how much. View Order's "Invoice at Paraşüt" line and the API's `parasut_invoice_total` stay empty for an order of a joint invoice.
- The step's test sends the same 4,000 invoices: none refused, none above the ERP total.
- Why: Owner (2026-10-21) "the customer never pays more than the page showed and the invoice is the payment"; `workflow/decisions-made-product-371.md`.

## Which facts of the paper take the latest? (OI7; Architect, 2026-12-31)
- The e-Arşiv internet sale block reads one shipment day, one carrier, one payment day and one method. For a joint invoice the shipment day is the latest shipment's and the carrier is read with that shipment; the payment day is the latest payment's, else the issue day; methods that differ go as `DIGER`.
- A header typed by hand wins. Orders sold on the internet and others on one invoice are refused, as the plan says.
- A single fact with no latest and no "other" still refuses the send when the orders differ; the PR lists such fields.

## What does the account ask after a document issued lower? (OI7b)
- Owner (2026-12-31): "E-faturadaki tutarı". The account asks what the e-invoice says (`workflow/decisions-made-product-490.md`).
- When the driver records the document as issued, the minor units between are given up: the record of "Close the remainder" (`erp/erp-close-remainder.md`), written by an entry function of its own in `includes/erp/remainder.php`, `created_by` 0, not held by the shop's limit, never above the open amount, nothing where the invoice is paid in full.
- No new type, column or table; a step that needs one stops and asks.
- Taken back by itself when the invoice is cancelled, or its document is deleted or cancelled at Paraşüt.
- A locked period does not stop the document: one Site Log line, and the card says the minor units are open.
- The Settlement row names the reason. Invoices of several orders alone. OI9 does not wait for this step; the cut does.

Related: docs/memory/plans/one-invoice-several-orders.md, docs/memory/plans/one-invoice-several-orders-rulings.md
