---
name: erp-papers-recipient
description: Which address of an ERP account a paper is e-mailed to: an invoice the invoice address first, a quote, purchase order and reconciliation letter the main address first; reminders the main one alone
---

## Which address does each paper start with?
- Architect (2026-12-25): a link to sign must not go to an accounts department because of a default. A paper that is no invoice takes the account's main address (`erp_accounts.email`) first and the Invoice e-mail address (`invoice_email`) only when there is no other.
- `erp_mail_paper_recipient($main, $invoice)` (`includes/erp/mail.php`, pure) is the one answer for papers that are no invoice; a new one asks it.

| Paper | Address | Before issue #20699 |
|---|---|---|
| Invoice, return invoice, by hand, API and automatic (`erp_mail_invoice_recipient()`) | invoice address, else main | the same |
| Sales quote, with or without the guest link, screen and API (`erp_quote_mail_defaults()`) | main, else invoice address | invoice address first |
| Purchase order, screen and API (`erp_purchase_order_mail_defaults()`) | main, else invoice address | invoice address first |
| Paper of a receipt or payment (`erp_receipt_mail_defaults()`, #21478) | main, else invoice address | there was none |
| Reconciliation letter, the statement (`erp_reconciliation.php`) | main, else invoice address | main alone: an empty box without one |
| Payment reminder of an unpaid invoice (`includes/erp/notify.php`) | main alone; an account without one is passed over | the same |

- A delivery note is not e-mailed, and a quote running out reminds staff only (`erp-alerts.md`): there is no address to choose.

## What wins over the default?
- What a person typed on the card, or `to` in the API call. The default is only what a new form starts with, also when the paper has been e-mailed before: the earlier address stands in the list under the form.
- The API's answer and its dry run name the addresses in `to`, whether they were sent or chosen.

Tests: `tests/erp_papers_recipient_test.php`.

Related: docs/memory/erp/erp-invoice-mail.md, docs/memory/erp/erp-account-contact-address.md
