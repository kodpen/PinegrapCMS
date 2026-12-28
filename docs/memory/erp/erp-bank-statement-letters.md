---
name: erp-bank-statement-letters
description: A letter in the amount's own cell of a bank statement (800,00 D, 1.250,00 CR) or on its running balance (200,00 DR): told from a currency, asked, remembered, never read as the bare number
---

## Is a letter beside an amount read as a direction? (PR #21576)
- Yes. Every letter or word beside an amount that is no currency is shown under "What the directions mean" with its number of lines, mapped to "Money in" or "Money out", with a guess from the same words, pairs and balance as the Direction column's ([[erp-bank-statement-money-side]]).
- Symptom before: with "A plus is money in" a payment written `800,00 D` was booked as 800.00 money in; `1.250,00 EUR CR` was refused at the upload.
- A letter nobody mapped is never read as its bare number: `erp_bank_line_read()` gives no line, the column screen and `erp_bank_statement_build()` refuse the whole statement.
- Amounts without a letter among ones that have one are a value of their own ("Amounts without a letter"): a card may mark the payments only. They are asked, or read from the balance.
- A Direction column beside such amounts is refused; the guess leaves it out.
- In a money-out or money-in column a letter goes before its column (20,00 CR in the debits is money back).
- "What a plus means" is not asked beside letters; `sign` is stored as `letters`, the answers as `letters`.

## How is a currency told from such a letter?
- `erp_bank_currency_words()`: ISO codes and common names and signs are a currency anywhere (TL, EUR, CRC, S/, B/., R$).
- `kr`, `DT`, `R` and the like are a currency where every amount has it and nothing else; beside another letter, or on some lines only, they are asked.
- D, C, B, A, S, H and the other pair letters are always asked. "A currency, no direction" is the third answer, for a word the list does not know.

## What if the amounts name another currency than the account's? (PR #22500)
- The column is refused with both currencies named (`erp_bank_other_currency()`), by an ISO code in the amount's own cell or €, £, ₺, TL. `$`, `kr` and the like belong to several currencies and are not judged. £ passes in an account of another pound (EGP, SYP).

## What does a letter on the running balance do?
- It gives the balance its sign, by the same answers. Unmarked balances beside ones marked money in only are on the other side.
- Such a balance follows the lines whichever way round the letters are taken, so the screen says that it does not prove which letter is money in.

## What is remembered?
- The answers, with the account's columns. A letter the last file did not hold is asked without a guess. Where the balance contradicts them they are read anew, or asked.

Code: `includes/erp/bank_letters.php`, loaded for an amount that holds a letter; tests: `tests/erp_bank_letters_test.php`.

Related: docs/memory/erp/erp-bank-overview.md, docs/memory/erp/erp-bank-statement-column-guess.md
