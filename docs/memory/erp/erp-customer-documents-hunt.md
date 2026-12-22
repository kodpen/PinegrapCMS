---
name: erp-customer-documents-hunt
description: The bug hunt of how an ERP document reaches the customer (2026-12-22): invoice and quote links, signatures, kept files, the e-mail; what was fixed, what read clean, what was left
---

## Which area was it?
- `includes/erp/invoice_public_link.php`, `quote_links.php`, `signatures.php`, `files.php`, `archive.php`, `mail.php`, the quote e-mail of `quotes.php`, `erp_invoice.php`, `erp_quote.php`, the send and sign cards of `edit_erp_quote.php` and `edit_erp_invoice.php`, the customer's overdue reminder in `notify.php`. On a sandbox at 1,440 and 390 px, light and dark; mail handed to a local file, none sent.

## What did it fix?
- A quote's notes changed while the signing page was open were signed unread (`erp_quote_shown_hash()`; erp-quote-link-accept-lock.md).
- A quote e-mail lost its words when the guest link was refused, and its guest link switch after any failure.
- The invoice screen's answer to Send the e-mail stood out of sight at the page top; a return invoice's e-mail thanked for the purchase (erp-invoice-mail.md).
- A second press of Sign and accept showed a refusal above the thanks.
- The invoice e-mail history's Recipient cell was 60px wide on a phone, its row over 600px tall: `min-width:14rem`, as on the quote.
- Pins: `tests/erp_customer_mail_test.php`, `tests/erp_quote_links_test.php`.

## What was read clean?
- Invoice link: draft, cancelled, deleted, purchase, taken back, wrong or shortened token all give one bare 404; the kept PDF is served.
- Quote link: replaced, stopped, expired in the site's zone, moved date, accepted elsewhere, cancelled, invoiced; unknown and revoked tokens give one answer. A drawing over the size limits is refused; Turkish letters and quotes in the name hold the seal.
- Kept files: random name, the ERP right in `get_file.php`, one row a document, no rename or delete; nobody uploads a file to an invoice or a quote (receipts belong to expenses).
- E-mail: several addresses, a doubled one, none, a wrong one; one send a press; the link in the text part; the automatic e-mail goes once.
- Overdue reminder: no panel link, own currency, no second mail for one notice.

## What was left?
- The notes are not part of the hash kept with a signature: a signed quote opened again with other notes still prints the signature (issue #17585).
- A drawing with no ink is refused by the pad, not by the server: only a hand-made request gets one through.

Related: docs/memory/erp/erp-quotes-hunt.md, docs/memory/erp/erp-document-archive.md
