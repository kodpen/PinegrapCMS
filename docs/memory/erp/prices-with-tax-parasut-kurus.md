---
name: prices-with-tax-parasut-kurus
description: "Prices include tax": an order whose rate total Paraşüt cannot reach goes there a kurus lower while the ERP invoice stays the payment; where the kurus is named, what gives it back
module: parasut
---

## Which orders go to Paraşüt a kurus lower?
- An order placed under the mark (`orders.prices_include_tax`) with a rate whose total no amount reaches with Paraşüt's own VAT: 57.93 at 20% goes as 57.92. At 20% one total in six, at 10% one in eleven. Each such rate of an order gives up its own kurus.
- Before, the driver refused the invoice ("a total Paraşüt cannot reach"), and so did the order screen's Create Invoice: one plain order in six had no e-document.
- An order without the mark invoiced alone is as before, refused if it comes to that; Architect (2026-12-31): an invoice of several orders goes lower with or without it, only down and to the nearest total; a withheld rate is not moved ([[invoice-several-orders-edoc]]). A charge that can be settled is lowered first, by the checkout or on the invoice (`erp-order-charges-vat.md`); only what is left after it is lowered here.
- Why: `workflow/decisions-made-product-371.md`.

## Where does the kurus come off?
- `erp_edoc_parasut_lowered_lines()` (includes/erp/edoc/parasut.php, pure): off the rate's largest line, as discount, on the lines about to be sent. Two readers call it: the driver's send, and `parasut_order_invoice_lines()` for the order screen's button.
- Nothing stored is lowered: the ERP invoice, its account entry and the order stay what was paid, so a second send starts from the same figures and a return of the whole order gives back what was paid. On an invoice of several orders the kurus is given up on the account once the document is issued: [[remainder-edoc-lowered]].

## What is Paraşüt's answer held to?
- The invoice's total less the kurus: `parasut_left` on the invoice row in the driver (send, status question, a record the order screen wrote earlier), `document` beside `expected` in `parasut_order_invoice_lines()`. Any other figure deletes the record as before.

## Where is it named?
- The answer to Send and a line in the e-Document card of the ERP invoice (`erp_edoc_parasut_left_text()`), worked out from the invoice's lines each time, so a later status answer does not wipe it.
- View Order, under the total: "Invoice at Paraşüt" with its amount (`parasut_order_document_lower()`), only while the order's own invoice goes to Paraşüt or is there, not for a shared one. In code `totals['rates_left']`, beside `charges_left`.
- `GET /orders/{id}`: `parasut_invoice_total`, the invoice's amount in minor units once it is at Paraşüt and only where it is lower, else null; read only (`api_order_parasut_invoice_total()`). The orders list and the answers of a change do not carry it.
- Not on the buyer's papers, the printed invoice or the storefront API: they state the payment. İşbaşı, Xero, QuickBooks and a shop without Paraşüt see none of it.

## Tests?
- `tests/prices_with_tax_parasut_test.php`, `tests/order_charges_test.php` (1,500 random orders under the mark). Tried on a sandbox against a stand-in with Paraşüt's rounding, not on a real Paraşüt company.

Related: docs/memory/erp/erp-parasut-invoice-lines.md, docs/memory/erp/prices-with-tax-books.md, docs/memory/erp/erp-order-charges-vat.md
