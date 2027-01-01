---
name: invoice-several-orders-edoc
description: An invoice of several orders as an e-document: what Paraşüt and İşbaşı are told of its orders, how its total is kept there, and the order screen's Paraşüt buttons on an order that shares an invoice
module: parasut
---

## Whom do the drivers ask which orders an invoice stands for?
- `includes/erp/invoice_orders.php` ([[invoice-several-orders]]), never `erp_invoices.order_id`: it reads 0 on an invoice of several orders, as on a typed one.
- `erp_edoc_with_orders()` (`includes/erp/edoc/order_facts.php`) puts the orders on the invoice: one order as the fields `order_number`, `order_date`, `order_shipment_id`, `order_parasut_invoice_id`; several as `order_facts`, a row an order. `erp_edoc_order_rows()` reads both. One order or a typed invoice sends the same bytes as before.

## What does the document say of its orders?
- The description, at both providers: the invoice number and every order number ("Orders #5001, #5002"), cut at 255 characters with the rest counted (`erp_edoc_document_description()`). An unanswered create is found again by these words.
- Paraşüt's `order_no` and `order_date` hold one order: with several neither is sent.
- An internet sale's payment day and dispatch day: the last of the orders'; one unknown day leaves the issue date. An order's day and carrier are read as for the invoice's row, its open delivery note included (`erp_invoice_order_shipments()`). Different payment methods go as `DIGER`. What the invoice holds goes first. Decided in `erp_edoc_orders_sale_decided()`, for the send and for "what is missing".
- Internet sales beside other orders are refused for an e-Archive buyer (`erp_edoc_orders_mixed_refusal()`): the document states those facts for the whole invoice. An e-Invoice goes.
- The carrier, name and number, is the one of the dispatch day's shipment; where no order left that day, or two carriers did, it is missing and the sentence names them. A person writes one in the e-Document card.

## How is the total kept at Paraşüt?
- The invoice is the sum of its orders; Paraşüt computes VAT once a rate on the sum, so a rate's total can be one no amount reaches. `erp_edoc_parasut_goes_lower()` sends an invoice of several orders a kuruş lower a rate, as one of an order whose prices hold their tax ([[prices-with-tax-parasut-kurus]]); once issued, the kuruş is given up ([[remainder-edoc-lowered]]).
- Measured on 4,000 random invoices of 2 to 12 orders, prices without tax: without this 17.0% were refused (2 to 50 orders: 22.8%), the same orders alone 0%; with it none, none higher, never over one kuruş a rate. Orders write no withholding, so none waits for that.
- İşbaşı's driver has no such refusal.

## And orders the order screen already sent to Paraşüt?
- Each order is asked: one with a Paraşüt invoice of its own, or an unsure mark, refuses the whole invoice in a sentence naming that order.
- Shipment documents (E-Shipment): all orders that hold counted goods shipped, the invoice names every document and goes without shipment; only some shipped, it is refused naming the others (`erp_edoc_parasut_part_shipped_refusal()`), since `shipment_included` is one value for the invoice.
- Not seen live: more than one document in `shipment_documents`.

## What do the order screen's Paraşüt buttons do on such an order?
- `parasut_order_erp_invoice()` finds the shared invoice and says `shared`, also before it was sent: Create Invoice is not drawn and is refused, on the order screen and in the Workspace. An invoice of one order kept on paper still leaves the button.
- Send, cancel, unsure and retry are once an invoice; each of its orders reads the state from it.
- Orders > Export for Paraşüt leaves such an order out, unmarked, and names it with its invoice in a warning.

## Tests?
- `tests/erp_edoc_several_orders_test.php`, `tests/parasut_order_gates_test.php`. Walked on a sandbox against a stand-in, not a real company.

Related: docs/memory/erp/invoice-several-orders.md, docs/memory/erp/erp-edoc-overview.md
