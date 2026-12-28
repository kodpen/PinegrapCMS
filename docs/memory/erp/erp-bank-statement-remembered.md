---
name: erp-bank-statement-remembered
description: When the columns a bank account's last statement was taken in with are kept for the next file, and when its headings make them be read anew (Balance over Money in)
---

## When is a remembered column not kept?
- When this file's heading over it names something else (`erp_bank_headings_against()`, `includes/erp/bank_guess.php`): "Balance" or "Amount" over Money in, "Credit" over Money out, "Original currency" over the Currency column. One such column and all of them are read anew, as for a first statement, and the screen says so (`reread`).
- Also when the last file's heading now stands over another column, or a Direction column (D/C) stands beside the amounts that the last file did not have: a plus alone would book its payments as money in.
- Symptom before (issue #22663): after a file with Debit, Credit and Balance, one with Amount and Balance opened with the balance as Money in, and amounts in no line of the file could be taken in. The running balance could not refuse it, its column being taken.

## When is it kept?
- Under the heading the last file had there, whatever that says: the person may have taken the amounts from a column headed "Fee". `erp_bank_statement_build()` keeps a mark of each heading in the `mapping` (`headings`, a cut md5 of the folded text). Not the text: a row taken for the headings may hold a name.
- Under another word for the same thing (Debit, Soll, Money out), under a word no list knows, and in a file without headings.
- A `mapping` without `headings` (stored before) is judged by the words alone, so a choice against a heading is asked once more.

## What of two kinds of export used in turn?
- Each is read anew after the other, since only the last statement's columns are remembered; an answer the file does not give (what a plus means, `$` in the Currency column) is asked again then.

Tests: `tests/erp_bank_statement_remembered_test.php`.

Related: docs/memory/erp/erp-bank-statement-column-guess.md, docs/memory/erp/erp-bank-statement-currency.md, docs/memory/erp/erp-bank-statement-money-side.md
