---
name: order-summary-sheet
description: The buyer's printed sheet and its button on the order page read Order summary, not Invoice; the sheet's payment state is the order page's; when the button reads Invoice and opens the ERP document
module: order_summary_sheet
---

## Why is the buyer's sheet an order summary?
- `order_invoice_print.php` prints the order, not an invoice: it has no invoice number. Headed "Invoice", with "Status: Complete" on an order nobody had paid, it told the buyer two untrue things.
- Architect (2026-12-23): the sheet and its button are "Order summary" (`lang('Order summary')`); the key `Invoice` keeps its other uses. It prints the organization's address under its name, both as they were on the day of the order (`platform/company-of-the-papers-day.md`). Bank details are not on it.

## Which state does the sheet print?
- `pg_order_customer_state()` gives the words and the badge stage to the order page (the order view widget) and the sheet alike: "Partially paid" when a part of the bank transfer came (`erp/erp-order-part-payment.md`), "Awaiting Payment" while `pg_order_awaiting_payment()` says so, else the order's status. A new kind of unpaid order goes into `pg_order_awaiting_payment()`, never into one of the two.

## When does the button read Invoice?
- When the buyer can already open the order's own ERP invoice: `pg_order_customer_invoice_url()` asks `erp_storefront_document()` for the signed-in member's account, the check `get_account_document.php` repeats. The button then opens that PDF.
- No ERP, no linked account, a draft, cancelled or unnumbered invoice, a return: the button stays "Order summary".

## How do the words change on a running site?
- The button's words are saved as text in each page's layout. `pg_order_summary_button_stamp()` replaces them when the page is drawn, only while they are one of the shipped defaults in a shipped language (`pg_order_summary_button_defaults()`).
- A button the shop has worded itself keeps its words and opens the summary, so words and document always agree.

Tests: `tests/order_summary_sheet_test.php`.

Related: docs/memory/commerce/order-invoice-print.md, docs/memory/commerce/order-view-timeline-invoice-card.md, docs/memory/erp/erp-invoice-document-pdf.md
