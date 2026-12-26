---
name: erp-mail-attachments
description: Which files an ERP invoice's e-mail carries and under which names (erp_mail_invoice_attachments()), and what the API's rehearsal of it (erp.invoices.email, X-Dry-Run) names and does not foresee
---

## Who decides which files go?
- `erp_mail_invoice_attachments($invoice, $rehearse)` in `includes/erp/mail.php`, for the e-mail sent by hand, on its own and over the API, and for the API's rehearsal: the invoice's own file, then its list of hours. A new attachment is added there and nowhere else.
- Whether the list goes is `erp_hours_list_goes()`, which only reads; the e-mail card of the invoice asks it too.
- The names are the recipient's: the official number on an official copy (`erp_mail_invoice_attachment_name()`), the invoice's number with `-hours` on the list.

## What does the API say?
- The rehearsal's `detail` and the send's answer have the same fields: invoice_id, to, official, `attachments` (names alone). No hours, no fees, no link, no name of the kept file. Before it the rehearsal said nothing of the list.
- A draft is refused with 409 with a list or without.

## What does a rehearsal not foresee?
- It makes, keeps and asks the e-document provider for nothing: a PDF that cannot be made and an official copy the provider refuses are met by the send alone (503).
- A kept list that cannot be read is 503 in both: the invoice does not go without it. A list still to be drawn for good is named when it agrees with the invoice, as the send draws it.

Related: `erp-hours-list.md`, `erp-invoice-mail.md`, `erp-api-dry-run.md`. Tests: `tests/erp_invoice_mail_attachments_test.php`.
