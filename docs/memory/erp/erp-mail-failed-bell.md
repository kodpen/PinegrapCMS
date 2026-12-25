---
name: erp-mail-failed-bell
description: The bell notice (mail_failed) of automatic ERP invoice e-mails that did not leave: one names its customer, several ring once with their number, and who sees it
module: erp_notice_texts
---

## When does an invoice e-mail that failed ring the bell? (#19634)
- Architect (2026-12-24): every automatic invoice e-mail that fails, not only a repeating invoice's, for those who may use the ERP. One failure in a run names the customer and links to the invoice; several ring once with their number and link to the invoices list. A mail server that is down must not ring a hundred times.
- Before, the failure stood only on the invoice's own e-mail list, so a customer without an invoice went unseen.
- `erp_mail_send_queue()` (`includes/erp/mail.php`) sends the e-mails of one request or job run and calls `erp_alert_invoice_mail_failed()` once. An invoice cancelled or rolled back in between tells nobody.
- An automatic e-mail is tried once per invoice, so no invoice rings twice.

## What do several runs make?
- One notice: a later run joins it by the mail queue's rule (`pg_mail_refused_fold()`): for a day while nobody opened it, for its first hour once somebody did. It then shows the number instead of the customer. Without it a shop that invoices each order would ring once per order while the server is down.

## What does the row hold?
- `action` `mail_failed`, `order_total` `erp_invoice` (the mark that tells it from the mail queue's, whose `order_total` is an address), `form_id` the invoice when it is one, `title` the number.
- No name and no sentence: `erp_notice_invoice_mail()` (`includes/fn/erp_notice_texts.php`) words it in the reader's language when the bell is drawn. It stands there because the bell does not load the ERP's own files.
- Seen with `manage_erp`; the mail queue's stay with managers and above.

## What is missing?
- The invoices list has no filter for invoices whose e-mail did not leave; the reason and Send the e-mail are on each invoice.

Test: `tests/erp_invoice_mail_failed_bell_test.php`.

Related: docs/memory/erp/erp-invoice-mail.md, docs/memory/core/mail-refused-kept.md
