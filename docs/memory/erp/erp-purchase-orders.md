---
name: erp-purchase-orders
description: ERP purchase orders (10.58): own table and series, the line key that ties invoice lines back, status read from purchase invoices, the draft made from an order, API line keys.
---

## Why a table of its own? (`includes/erp/purchase_orders.php`, `erp_purchase_orders`)
- Like a quote it moves no money, stock or tax and is never written into `erp_invoices`; stock and cost move only with its purchase invoice (`includes/erp/stock.php`).
- Number: `erp_next_number()`, series `ERP_PURCHASE_ORDER_SERIES` or the invoice series + `P` (`S` is the delivery notes'). Purchase invoices have their own: `erp_invoice_series('purchase')`, `ERP_PURCHASE_INVOICE_SERIES` or the invoice series + `A`.
- Printed from `includes/erp/templates/purchase_order.html` (`get_erp_purchase_order_pdf.php`) and e-mailed (erp-papers-recipient.md).
- Typed in the shared editor: `erp_invoice_form_cards($liveform, ['purchase_order' => true])`. An empty expected date stays empty: read before `erp_invoice_form_read()`, which puts the payment term there. Two editors at once: `erp-purchase-order-double-press.md`.

## How do invoice lines point back to the order?
- Each order line has a lasting key, `source_line` (up to 16 letters and digits, `erp_source_line_key()`), kept by `erp_purchase_order_line_keys()`; a used key is never given to another line.
- A purchase invoice line made from the order writes it to `erp_invoice_items.source_line`, the invoice the order to `erp_invoices.purchase_order_id`. The editor keeps the key in a hidden field; a path that rewrites lines must carry it, or the order cannot count the line.
- The column also names a task (`task<id>`) on a sales line that bills hours; `erp_source_line_task()` tells them apart.
- API (`includes/erp/api_purchase_orders.php`): the key is `lines[].key` on an order and `lines[].purchase_order_line` on a draft (`erp_api_lines_in()`'s third argument). A key the order does not carry is refused.

## How is the status kept?
- `open` and `sent` (e-mailed, or marked by hand) are set; `partial` and `received` are stored but read from the purchase invoices: `erp_event_invoice()` calls `erp_purchase_order_refresh_for_invoice()` → `erp_purchase_order_refresh()` when a purchase invoice is issued or cancelled. Any other code that writes an order-linked invoice must fire it. `erp.purchase_order.received` is announced once (a guarded update).
- Refusals shared by screen and API: `erp_purchase_order_status_refusal()`, `erp_purchase_order_invoice_refusal()`. Changed after it was sent or part came in: `erp-purchase-order-changed-later.md`.

## How is an invoice made from an order?
- Only `erp_purchase_order_to_invoice()`: a purchase invoice draft dated today for what has not come and is not on another draft, at the order's prices. One draft per delivery. Built by `erp_purchase_order_invoice_data()`. Announced as `erp.purchase_order.invoiced`; a save as `.changed` (else the audit trail misses them).

## Which accounts can an order go to?
- Suppliers and accounts kept as both: the form lists only those (`erp_accounts(['kind' => 'supplier'])`), `erp_purchase_order_save()` refuses a customer-only account with `erp_purchase_order_account_refusal()` on `account_id` (screen and API), and the account card offers New purchase order only to them. An order already written to such an account stays editable.

## What does the order's document say about its status?
- A cancelled order prints `label.cancelled` under the title (`invoice.is_cancelled`, set by `erp_invoice_document_data()` from the source row's status). Every quantity carries its unit's name (`lines[].unit_name`, `erp_waybill_unit_label()`), on the PDF and on the screen's tables (#5504, #5505).
- An order whose goods have all come (`received`) is not e-mailed or marked sent again: `erp_purchase_order_status_refusal($order, 'sent')`, by which the screen hides the form too (#5505).
- The screen's `pg_screen_toolbar()` shows supplier, dates and status in the grow slot, status moves in ⋮; the e-mail answer is drawn in the `#erp-mail` card. The editor hides the sales-only Campaign % column (#5506).
