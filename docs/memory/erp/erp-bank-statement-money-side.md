---
name: erp-bank-statement-money-side
description: Which way the money of a bank statement went: what a plus means, the Direction column (D/C, B/A, S/H, Af/Bij) and its values, the running balance that holds the taking in, what is remembered
---

## What does a plus in the amount column mean? (PR #21375)
- The person says it under "What a plus means", beside a single amount column: "A plus is money in" or "A plus is money out" (`sign` in the statement's `mapping`). It is never assumed: without it neither `erp_bank_mapping_check()` nor `erp_bank_statement_build()` takes the lines in.
- It comes filled in where the running balance gives one meaning only (`erp_bank_sign_guess()`). A minus somewhere in the file does not say it.
- On a credit card it is always asked: the balance is a debt at one bank and a negative sum at the next.
- Symptom before: a card's file that writes a purchase as a plus booked purchases as money in.

## What is the Direction column?
- A column of letters or words beside the amounts (`direction`), each value mapped to money in or money out (`directions`). A value without a side, an empty cell included, holds the whole statement.
- Guessed from words (the money-out and money-in headings, plus and minus as words and signs) and from pairs of letters (`erp_bank_direction_pairs()`). A letter is read by its pair, since the A of B/A is money in and the A of Af/Bij money out; a letter alone in its column is read by the heading, else asked. The balance's word goes before the letter's.
- A statement's debit is money out of the account; the ledger's side reads the other way.
- A minus beside a direction: it repeats it (every payment has one) or turns it round (a payment taken back). Where the file leaves it open, "A minus beside a direction" is asked (`minus`).
- At most 8 values of 24 characters, no word with a number in it, not another one on every line: a description chosen by mistake is refused, and its texts are not stored in `mapping`.

## What stops a wrong choice?
- The running balance ("Running balance", `balance`): `erp_bank_balance_check()` reckons it from the chosen columns and compares it with the file's own on every line, for one amount column, a direction and a money-out and money-in pair alike. The first line that differs is named in the preview and refuses "Take the lines in".
- Orders tried: down or up the file by its days, and the lines of a day turned round. The first line is checked only under an opening balance. A card's balance may move with the lines or against them, but one way all along.
- A person who chooses no running balance goes unchecked; for the next file the column is looked for again.

## What is remembered for the next statement?
- All of it, tried on the new file. Where the balance does not follow, the side is read anew from the balance or asked again, and the screen says so (`refit`).
- A `mapping` without the key `sign` is from before PR #21375: its side and its "day first" were never asked, so both are asked once.

## What is left?
- A letter in the amount's own cell (`800,00 D`, `1.250,00 CR`) is not read as a direction; without a balance the file asks what a plus means as if all were one way.
- A balance that turns to a debt by a letter (`200,00 DR`) reads as a plus and holds the statement.

Code: `includes/erp/bank_side.php`, `bank_guess.php`; tests: `tests/erp_bank_side_test.php`.

Related: docs/memory/erp/erp-bank-statement-column-guess.md, docs/memory/erp/erp-bank-statements.md
