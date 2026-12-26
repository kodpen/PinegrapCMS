---
name: erp-bank-statement-column-guess
description: How the column screen of an ERP bank statement comes with its columns chosen: the headings' words, the values, the running balance; what is left unchosen; the date order and the decimal mark
---

## Who chooses the columns of a bank statement? (PR #21223)
- The person, on "Which column is which" (`erp_bank_statement.php`). The screen opens with the choices made; nothing is stored or booked before "Take the lines in". Before, every new bank account started with empty selects.
- The columns the bank account's last statement was taken in with come first (`erp_bank_screen_mapping()`), as long as they read a line of this file. Otherwise `erp_bank_guess()` guesses, and each guessed choice carries the "Guessed" pill until it is changed.
- The guess lives in `includes/erp/bank_guess.php`, loaded by the screen alone, never by the ERP's `bootstrap.php`. It only reads; `tests/erp_bank_guess_test.php` holds the made-up statements.

## How does a heading count?
- `erp_bank_heading_words()`: words of about twenty languages, folded without case and marks (`erp_bank_heading_fold()`, no intl needed). No bank's name is in it. A new language is words added there and a row in the test.
- `=word` is the whole heading only: "in", "af", "ma" mean something else inside a longer one ("Amount in EUR"). `*word` may end a longer word (Buchungsdatum).
- A heading is believed only where the values agree. Fee, rate, tax and reference columns are never the amount; "Debit/Credit" in one heading is one column of amounts.
- Dates: booking day, then transaction day, then a plain "Date"; the value date last.

## What do the values decide?
- The running balance (`erp_bank_balance_proof()`): from line to line, oldest or newest first, it moves by the amount. That names the amount column without a heading, tells money out from money in, and overrules a heading that says the opposite (the choice is then left open).
- The description, between equal headings or without one: the text column at least 1.5 times as long as the next.

## What is left unchosen on purpose?
- One amount column without any minus and without a balance that agrees: which way the money went is not in it (a D/C letter column is not read). It would book every payment as a collection.
- Two amount columns without headings, balance or minus; two date columns of different days without headings; two texts of one length.
- A credit card's single amount column: one bank writes a purchase as a plus, another as a minus, and the balance is a debt. Only a money-out and a money-in heading are believed there.

## Day or month first, comma or point?
- By the whole column (`erp_bank_date_order()`, `erp_bank_decimal_mark()`; the balance helps with the mark). What the file says wins over what is remembered. Dates with points are day first when no cell says otherwise.
- Open in the whole column: "Choose" stands in the select, and `erp_bank_mapping_check()` refuses the statement until it is chosen. "Decimals are written" is drawn only where an amount reads both ways (1,234); it is stored as `decimal` in the statement's `mapping`.

## What does the preview show?
- Under the choices, the first six lines as they would be taken in and how many of the whole file are read and left out. A changed choice posts `erp_action=preview`, which writes nothing; the build and the preview share `erp_bank_line_read()`.
- 3,000 lines of eight columns: guess 40 ms, preview 50 ms (PHP 8.3, 2026-12-26).

Related: docs/memory/erp/erp-bank-statements.md, docs/memory/erp/erp-bank-statement-lines.md
