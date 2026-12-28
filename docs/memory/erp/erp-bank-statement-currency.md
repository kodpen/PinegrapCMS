---
name: erp-bank-statement-currency
description: A bank statement's Currency column, and a currency in the amount's own cell: lines of another currency are left out, counted and named; what is asked, the balance
---

## What happens to a line in another currency than the bank account's?
- Architect (2026-12-28): one rule for both places a currency can stand, the Currency column and the amount's own cell. The line is left out, counted and named by currency before "Take the lines in"; it is never converted.
- A file without one line in the account's currency is refused with the currencies named. An empty cell is the account's currency, unless the heading or the lines above the table name another.
- Symptom before (issue #22510): `1.250,00;USD` in a TRY account was taken in as 1.250,00 TRY, and recorded so.
- A line is left out when either place names another currency, also where the other place names the account's own.
- A file of a multi-currency account is taken in once per bank account: each keeps its own lines (`line_hash` holds the account). A cell left empty then counts for each of them.

## Where is it written?
- `includes/erp/bank_currency.php`: `erp_bank_own_rows()` gives the rows kept and the lines left out. The guess, `erp_bank_mapping_check()`, the preview and `erp_bank_statement_build()` all read through it, so the sides, the signs and the running balance are worked out over the kept lines.
- The form posts what the preview named (`others_seen`); where the file says something else, nothing is taken in and the screen names it first.
- In the statement's `mapping`: `currency` (the column) and `currencies` (a value => own | other).

## What does a cell of the Currency column say? (`erp_bank_currency_read()`)
- Certain: a code in any letter case, `€ £ ₺`, `US$`, a full name (Türk Lirası, TL, Amerikan Doları, Schweizer Franken), or two that agree (`TRY - Türk Lirası`). TRL and YTL are TRY, as beside an amount.
- Asked under "What the currencies mean": `$`, `kr`, Dollar, Lira, `949`, `-`, any other word; also `£` where the account is kept in another pound. The answer is remembered for the values the last statement had.
- A column with texts too long, numbers, or more than 8 unknown values is refused as no currency column.
- In an amount's own cell `$` is asked where the account's currency is not written so; `kr` is not judged ([[erp-bank-statement-letters]]).
- A heading, the lines above the table, a number format: [[erp-bank-statement-currency-places]].

## Which column is guessed?
- By its heading and values; of two (the balance's own currency) the one right behind the amounts. "Original currency" and a currency behind a foreign amount are not it; "Transaction currency" is left to the person.
- Left at "—" while a column names other currencies: the preview warns with the column's number. A statement stored without the column has it looked for again.

## What if the running balance counts the lines left out?
- The balance is checked over the kept lines, so it differs. Where it follows all lines together, the refusal says so: choose no currency column (the amounts are the account's own) or no running balance.

## What is not read?
- MT940 and CAMT files, the API and MCP take no statements.

Tests: `tests/erp_bank_statement_currency_test.php`.

Related: docs/memory/erp/erp-bank-overview.md, docs/memory/erp/erp-bank-statement-money-side.md
