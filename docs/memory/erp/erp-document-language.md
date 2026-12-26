---
name: erp-document-language
description: The language an ERP document and its e-mail are written in: the account's "Document language", else the site's; an order's invoice keeps the order's; which readers and holder to ask
---

## Which language is a customer or a supplier written to in?
- The account's Document language (`erp_accounts.language`, ERP › Accounts › the card), chosen among the site's languages. Blank, or a language the site no longer serves, is the site's source language. Never the panel's language and never that of the job which sends.
- It holds for the quote, the invoice without an order, the purchase order, the paper of a receipt or payment, the payment reminder and the reconciliation letter: the e-mail and the PDF beside it speak one language.
- An invoice made from an order speaks the order's language, its PDF too, whatever the account's card says.
- The delivery note follows its order's language, and the overdue text message (SMS) the account's.
- There is no language choice on the document itself. Owner (2026-12-24, poll 456): the field is on the account card; no country sets it.

## What does a new mail or document to an outsider call?
- `erp_outsider_lang($language, $build)` (`includes/erp/accounts.php`) runs `$build` in that language; `erp_account_language($account_id)` answers which: nothing else reads the column. An invoice asks `erp_mail_invoice_lang()`, which picks between the order and the account.
- Only what is written is inside: subject, covering text, body, document HTML. `email()`, a failure's sentence and the log line stay outside, or staff would read them in the customer's language.
- A date goes through `erp_document_date()`: while a language is held it is in that language's form, the month a word where the site's order differs (core/paper-date-month-as-word.md), else in the site's.
- A site whose files are newer than its database has no column: `erp_account_language_ready()` is false, the field is not drawn and every account reads as blank.

- The line "Quote <number>" a quote's invoice draft carries under its notes is written in it too (`erp_quote_invoice_data()`); before #20256 it took the language of the person who pressed.
- So are the drafts made for a customer without one typing them: the late fee invoice (`erp_late_fee_invoice_texts()`) the draft from a channel's hours (`ws_task_time_account_texts()`) and the one from a delivery note (`erp_waybill_invoice_note()`), since #20492.

## Which doors write the field?
- The card's select, `POST` and `PATCH /erp/accounts` (a code the site does not have is refused with 422, "" clears it) and the accounts CSV: the last column, "Document language", read back by the import; an empty cell changes nothing, an unknown language is an error of the row.
- An account opened from an order takes the language ordered in.

## What if the mail is in one language and the kept PDF in another?
- The PDF kept at issue is served as it was made (`erp-document-archive.md`). When the account's language is changed after the issue, the e-mail speaks the new one and the attached invoice the old one: an issued document is not redrawn.

## What stays in the staff's language?
- The digest of overdue invoices, the accountant's mail, and the store's own covering text from Site Settings › Accounting, which is sent as typed.

Test: `tests/erp_document_language_test.php`.

Related: docs/memory/erp/erp-address-country-language.md, docs/memory/erp/erp-invoice-mail.md, docs/memory/erp/erp-account-save-partial-writes.md
