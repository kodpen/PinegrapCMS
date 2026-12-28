---
name: erp-statement-pdf
description: An account's statement for a period as a PDF: function and file, the door and the button on Edit Account, period rules, own-currency accounts, the 400-row limit, the address an assistant hands over
---

## Which function makes the statement of an account as a PDF?
- `erp_account_statement_pdf($account_id, $from, $to)` in `includes/erp/statement_pdf.php`; template `includes/erp/templates/statement_default.html`. The ERP's bootstrap does not load the file: a door does, with `require_once`.
- `false` means no such account or no PDF library. A caller that must tell the two apart calls `erp_statement_pdf_html()` and then `erp_invoice_pdf()`, as the door does.
- The figures are the ledger's: `erp_account_statement()` and `erp_reconciliation_balance()`. The words are `erp_outsider_statement_rows()`: a reason staff typed is never on the sheet.
- A deposit that is to be given back stands apart from what is owed: `erp-statement-papers-held-deposit.md`.
- It is written in the account's language and kept nowhere: each opening draws it again.

## Where does a person open it?
- ERP › Accounts › Edit Account, the Statement card: Start, End, PDF. The table on the screen still lists every movement; the period is the PDF's alone. The row is not printed with Ctrl+P (`erp-paper-off`).
- The door is `get_erp_statement_pdf.php?id=&from=&to=`; `&download=1` saves, `&html=1` shows the page. It asks `validate_erp_access()`, the screen's own right, so the accountant's read-only right opens it too.
- Without the PDF library the door says "The PDF library is not installed.", as the invoice's does.

## Which period does it show?
- An empty end is open. Ends the wrong way round are turned; a date that cannot be read is an error, never "everything".
- The closing balance is told as of End, or of today (or a later last movement) when End is empty or has not come.

## What does an account in another currency show?
- With foreign currencies on, the figures run in the account's currency. A movement in another one is listed in brackets and not added, as in the account's own-currency balance; a line under the table says so.
- Is there such money on the account, the closing sentence tells the whole in the store's currency first and the own-currency part after it, in the reconciliation letter's words.

## How many movements are listed?
- 400 (`ERP_STATEMENT_PDF_MAX_ROWS`); earlier ones are folded into the opening balance and the sheet says how many (with deposits: `erp-statement-papers-held-deposit.md`). Drawing 400 rows takes 1.2 s and 44 MB more memory, 1000 take 3.2 s and 116 MB (PHP 8.6 with OPcache, 2026-12-26; `pdf-long-table-speed`).

## How does an assistant hand it over?
- The account in `GET /erp/accounts` and `/erp/accounts/{id}` carries `statement_url`, the door's full address; `&from=` and `&to=` (YYYY-MM-DD) may be added. Pinegrap AI and Claude read the account through the same routes.
- The routes need `erp:read`, which a person holds only with the ERP right, and the door asks again: an API key does not open it.

## What does it not do?
- No mail, no copy kept, no notice about letters the PDF font lacks (the letter has one): `&html=1&print=1` prints such a sheet from the browser.

Test: `tests/erp_statement_pdf_test.php`.

Related: docs/memory/erp/erp-reconciliation-letter.md, docs/memory/erp/erp-statement-on-paper.md, docs/memory/erp/erp-movement-words-for-outsiders.md, docs/memory/erp/erp-document-language.md
