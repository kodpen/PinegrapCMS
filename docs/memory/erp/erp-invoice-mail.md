---
name: erp-invoice-mail
description: E-mailing an issued ERP invoice (4.97): the attachment, erp_document_mails rows, the automatic send decided at the invoice's announcement and sent after the response, testing on dev.
---

## How does an invoice e-mail go? (`includes/erp/mail.php`, 2026.4.4 step 4.97)
- A short covering e-mail with the PDF attached: the provider's official copy once GİB accepted an e-document (kept once, as the invoice screen keeps it), the store's kept PDF otherwise. A list of hours goes too (`erp-mail-attachments.md`). At most `ERP_MAIL_MAX_RECIPIENTS` (5) addresses.
- Issued sales documents only (`erp_mail_invoice_refusal()`: no purchase, draft or cancelled one). The account's invoice address (`erp_accounts.invoice_email`) goes first, its main address otherwise; a paper that is no invoice the other way round (erp-papers-recipient.md).
- The body's "Amount due" is `erp_mail_invoice_amount_due()`: total less `paid_total` less live returns (`returned_total`, read by `erp_mail_invoice()`), as the invoice screen counts it; nothing owed gives no amount and no due date (tests/erp_mail_invoice_amount_due_test.php).
- Architect (2026-12-28): the e-mail of a paid order's invoice says Status: Paid and asks for nothing, though the invoice waits for its receipt; `erp_storefront_paid_ids()` decides, as for My Invoices. An exchange: `erp-exchange-invoice-owed.md`.
- Every e-mail is an `erp_document_mails` row, written `queued` and settled `sent` or `failed`: the invoice screen lists them, a failed one can be sent again, one that never finished shows as queued.
- Send the e-mail (invoice, quote and purchase order screens) sends synchronously inside the request, so its form sends once per press (`data-erp-send-once`, ui/send-once-screens.md).

- The covering text is the store's own (Site Settings › Accounting), else a built-in one: "Thank you for your purchase…" for an invoice, "Your return invoice is attached…" for a return (`erp_mail_default_message($invoice)`), which the automatic e-mail sends too.
- The answer of Send the e-mail (sent, a wrong address, a failed send) is drawn on the e-mail card the page lands on (`$output_mail_result` in `edit_erp_invoice.php`, as on the purchase order), not at the page top, where it was out of sight.

- The subject, the built-in covering text and the figures of an order's invoice are in the language the customer ordered in (`erp_mail_invoice_lang()`, also in the form the screen opens with); an invoice without an order is in the account's Document language, else the site's. The PDF drawn beside it speaks the same one; a PDF kept at issue stays as it was made (`erp-document-language.md`).

## When does the automatic e-mail go? (`config.erp_invoice_mail_auto`)
- One door: `erp_event_invoice()` calls `erp_mail_auto_consider()` on `erp.invoice.created` and `erp.invoice.edoc_changed`. Nothing else sends an invoice on its own.
- `erp_mail_auto_target()` decides: without e-documents at the issue; with e-documents in use (`erp_edoc_in_use()`) only once GİB accepted it, so the customer gets the official copy. Not when the account's `invoice_mail` is off, not without a valid address, never twice (an automatic row or any sent row exists).
- The row is written inside the writer's transaction; `erp_mail_defer()` sends after the response (`register_shutdown_function()`, `pg_finish_request()` where the server can), when what was committed can be read back. A row whose invoice rolled back is dropped as not sent. The queue empties as it runs, so an invoice written during shutdown gets its e-mail (erp-auto-invoice.md).

## Who hears of an automatic e-mail that did not leave?
- The bell, as `erp-mail-failed-bell.md` says; an e-mail sent by hand answers on the screen.

## How is it tested on dev?
- `email()` works, but the owner's dev machine has no mail server: check the screen, the PDF attachment and the address checks, not the delivery. On a live site no real e-mail is sent without the owner's permission.
- Repeating invoices in issue mode trigger it too (erp-recurring-documents.md).
