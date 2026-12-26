---
name: erp-on-behalf-writers
description: Every writer of an invoice line, a quote line, an expense or a product, and whether the mark "Paid on the customer's behalf" (on_behalf) arrives through it
---

## Who inserts an invoice line?
- Three places: `erp_invoice_draft_save()` (invoice_manual.php), `erp_invoice_from_order()` (order_bridge.php) and `erp_invoice_return()` (returns.php). All three write the mark; issuing rewrites the figures from the stored rows and leaves it.

## Does the mark arrive?
- Order to invoice: from the product, when the order charged no tax on the line.
- Quote to invoice, purchase order to purchase invoice, repeating invoice: from the stored line.
- Quote to order: an order line has no mark; its invoice reads the product.
- Quote and purchase order: kept in `line_data`. Quote template: in its JSON, where a missing key means "not said" and the product decides when it is used.
- Return and credit note: from the parent's line, with the parent's tax.
- Copied invoice: the form does not carry the field yet, so the product decides; the mark of a line without a product is not copied (it comes with rate 0).
- Delivery note, the assistant's typed lines, task time: no mark of their own, the product decides.
- Late fee: no product, not marked.
- Incoming e-document: its lines have no product, not marked. Choosing a marked product on the draft afterwards marks the line and leaves its tax as the supplier wrote it.
- Expense from the bank, from an order's payment, or typed: from the category. Repeating expense: from the last one written.
- Product copy, export, import and variant set: carry the column. An import file without the column changes nothing. Each of them, the product screen, the bulk edits and the list's cell leave a marked product without tax.
- API, MCP and Workspace: read and write it on an invoice, quote and purchase order line, a quote template's line, a product, an expense; a category is read (the API has no way to write one). Sent to a site whose update has not run, it is refused with 503.

## What do the screens do?
- A form that does not send the field keeps the stored mark. A tax rate typed on a marked sales line comes off on saving without a word until the form shows the switch.
- A quote template's explicit mark on an unmarked product is lost when the form loads the template, until the form sends the field.
