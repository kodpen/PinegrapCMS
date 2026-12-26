---
name: erp-statement-papers-held-deposit
description: Which papers and files made from an ERP account's statement show a held deposit apart from what is owed, as the Statement of Edit Account does, and what each one says of it
---

## Which papers of an account's statement show a held deposit apart?
- The Statement card of Edit Account and its print (Ctrl+P), the statement's PDF (#21648), the reconciliation letter with its e-mail, and "Account statement" on My Invoices, which is that letter. All take their rows from `erp_held_deposit_statement()`.
- The API and MCP give the ledger's rows (`GET /erp/accounts/{id}/transactions`), not a statement: `held_deposit` marks a deposit, `closes_deposit` the row that gives one back or cancels it. What was set against an invoice is no ledger row and is not among them. `statement_url` opens the PDF.
- There is no CSV or Excel file of one account's statement, and no mail of the PDF. The accountant pack has one balance an account, the ledger's.
- Two screens still show the ledger's rows as they are: the account's drawer and "Ledger account" of a counter sale.

## What does the statement's PDF say of a deposit?
- The opening balance is "without the deposits". Then the payments, "Total owed, without the deposits", "Deposits held before this period" when there were any, the deposits, and the ledger's closing balance.
- The closing sentence begins "Without the deposits:" and names what is owed, then each deposit in its own currency, then that the closing balance counts the deposits too. Two sums are never one figure without a word. Before, it told the closing balance alone as what was owed.
- Once nothing is held any more the sentence is the ordinary one; the rows of a deposit given back in the period stay apart.
- An account in another currency has the same lines in it (`erp_statement_pdf_own_rows()`). A deposit in a third currency is in brackets, adds nothing, and gets no "held before" line there.

## What happens past 400 movements?
- The statement's PDF and the reconciliation letter fold by one rule, `erp_statement_fold()` (`includes/erp/statement_fold.php`): each part is cut by itself, the earliest payments go into the opening balance, the earliest deposits into the line "Deposits held before the movements below". The deposits take at most half of the room while the payments need it. The note under the table counts both.
- Only the limit is each paper's own (`ERP_STATEMENT_PDF_MAX_ROWS`, `ERP_RECONCILIATION_MAX_ROWS`, both 400). A new paper of the same rows calls this function and `erp_statement_fold_sentence()`.
- The Statement card of Edit Account cuts by a rule of its own on purpose (`erp_statement_card_cut()`): it keeps every deposit and reads the older rows when asked for them.

## What does an account without a deposit cost?
- Nothing: whether it has one is read with the account (`has_deposit`, `erp_statement_pdf_account()`), no query more, and the PDF is the same bytes.
- 30,000 movements (MariaDB, PHP 8.6, 2026-12-26): the figures take 0.18 s with deposits and 0.13 s before, the PDF 0.8 s, the peak 183 MB and 182 MB before.
- 200 deposits on an account with 20,000 till rows: 2.6 s, as the letter takes. The time is in `erp_held_deposit_given_sql()`, which reads the account's till rows once for each deposit (`transfer_pair_id` has no index).

## How does the total owed stay with the deposits at a page break?
- `page-break-after: avoid` on that row in `statement_default.html`: dompdf keeps it for table rows, with `pdf_long_table.php` too. Tried with 15 to 70 rows before it; without the rule it stood alone at a page's foot at 22, 23, 55 and 56.

Tests: `tests/erp_statement_pdf_test.php`, `tests/erp_statement_fold_test.php`.

Related: docs/memory/erp/erp-statement-pdf.md, docs/memory/erp/erp-held-deposit-readers.md, docs/memory/erp/erp-reconciliation-letter.md
