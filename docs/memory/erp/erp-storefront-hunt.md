---
name: erp-storefront-hunt
description: Bug hunt of My Invoices (storefront.php) and the ERP code read beside it (2026-12-15): a future-dated invoice read Paid; what read clean, what was left
---

## Which area was hunted?
- `includes/erp/storefront.php` (the "My Invoices" widget's documents and figures, account prices in the shop, pay on account), read with the outgoing İşbaşı invoice payload (`edoc/isbasi.php`), the incoming UBL reader (`edoc/ubl.php`), the send checks (`edoc/service.php`), the bank statement amount and date readers, aging, quote status moves and signatures, and the accounts import merge.

## What did the hunt fix?
- A sales invoice dated after today read "Paid" with nothing open in My Invoices: the aging scan stops at today, and a document without an aging row was taken as owing nothing. `erp_storefront_document_figures()` now gives such an invoice its total less what was collected and returned, not late, so it reads Open (or Partly paid). Its base figure is the open share of `grand_total_base`. Tests: `tests/erp_storefront_future_invoice_test.php`.

## When does an invoice read "Returned"?
- When its own returns alone closed it: nothing open, nothing settled, a return raised (`erp_storefront_document_state()`, the one place that decides). It read "Paid" before #19120; the panel's list keeps it "Issued".
- A part paid and the rest returned: "Paid". So does one closed by a credit from another document (an advance, a gift card, store credit): that is a settlement (`paid_total`), the customer's own money spent on it. A small remainder given up counts as settled too.
- Row flag `invoice_is_returned`. A My Invoices widget saved before the flag has no element for it: `_pg_acct_invoices_returned_badge()` shows its Paid badge with the status text, in grey.
- There is no filter in the widget, no customer view of invoices in the Site API and no paid stamp on the PDF (the copy kept at issue).

## What was read clean?
- `erp_storefront_price()` and the account terms pick, `erp_storefront_on_account()` and its hold under the credit lock, `erp_storefront_document()` ownership.
- İşbaşı payload: line discount as rate or amount, the withholding item code, the walk-in final-consumer TCKN, the internet-sale fields; a second tax is refused before sending (`erp_edoc_invoice_can_send()`).
- `erp_ubl_unpack()` / `erp_ubl_read()`, `erp_bank_amount()` / `erp_bank_date()`, `erp_aging_*`, `erp_quote_status_refusal()` / `erp_quote_to_invoice()`, `erp_import_merge()`.

## What was left?
- Edit Sales Quote's screen signature still stores the drawing outside a lock and ignores the status move's answer (as `erp-quotes-hunt.md` left it); only a cancel landing in the same instant meets it.
- `erp_edoc_waybill_send()` claims nothing before calling the driver; no driver offers `send_waybill` yet, so nothing reaches it.

Related: docs/memory/erp/erp-file-map-features.md, docs/memory/workflow/bug-hunt.md
