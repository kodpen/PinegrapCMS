---
name: erp-bank-statement-currency-places
description: A bank statement's currency named in the amount's heading (Amount (USD)), above the table (Currency: EUR) or by a cell's number format; which place speaks, what is certain, what is asked
---

## What happens where the file names another currency outside its lines?
- The rule of [[erp-bank-statement-currency]] holds: the lines are left out, counted and named; a file with no line in the account's currency is refused with both currencies named; what is not certain is asked under "What the currencies mean" and nothing is taken in until it is answered.
- Symptom before (issue #22681): `Amount (USD)`, `Currency: USD` above the table and a cell formatted `[$€-407]` were taken into a TRY account one to one.
- A file that names the account's own currency, or none, reads as before.

## Which place speaks?
- Architect (2026-12-28, issue #22681): the nearest to the amount first. The line's own cells (Currency column, amount's cell, its number format), then the heading of its amount column, then the title above the table, then the account's own.
- So an empty Currency cell follows a heading or title that names another currency; with neither it is the account's own. Reason: a line left out is seen and named before the person confirms and can be taken in again, an amount booked in the wrong currency is silent.
- Heading and title naming different currencies: the heading holds. A place that leaves it open is asked, and its answer is kept with the column answers.
- An account whose currency is written `$` is not asked for its own sign: the dollars, and the pesos MXN, ARS, CLP, COP, UYU, DOP, CUP (`erp_bank_currency_shares()`).
- Two amount columns, `Amount (USD)` and `Amount (TRY)`: the account's own is guessed.

## What is certain, what is asked? (`includes/erp/bank_currency_places.php`)
- Heading, certain: a sign of one currency, brackets, a code in capitals, a first or last word (`amount_usd`, `AmountUSD`, `Betrag in EUR`, `Tutar ABD Doları`). ALL, TOP, CUP, PEN, MOP and STD are words, not codes.
- Above the table, certain: a label with the word currency (`Währung: EUR`, `Currency` and `USD` in two cells), or a label of the account whose value is the currency alone (`Hesap türü: USD`).
- Asked: `$` or `kr` where the account's currency is not one of theirs (one of theirs takes the sign as its own), `USD/EUR`, a balance or an account's text with a code in it (`Closing balance: 450,00 USD`), two places above the table against each other.
- Not read: a rate (`Kur USD: 41,20`), "Original currency", names of companies.
- `$` beside an amount of an account not written `$` is asked as well; it used to pass.

## Where does a number format's currency come from?
- `pg_sheet_rows()` gives a number cell `currency`: the format's text in .xlsx and .xls (`pg_sheet_format_currency()`), `office:currency` in .ods. Only the bank statement reads it, and writes the code behind the number (`1250 EUR`), as a CSV has it.
- `kr` and `lei` are told by the country in the format (`[$kr-41D]` is SEK). A format that shows two currencies, or `kr` without a country, says nothing.

## What is kept?
- A CSV keeps its lines, so its title is read each time. A workbook's title is cut off at upload; `raw_rows` then holds `{"rows": …, "named": …}` with only the currencies named, never the holder's name. Without one it stays a plain list of rows.
- `named` is never stored in `mapping`: the next statement copies it.
- An answer is remembered by the text it was asked for (`amount ($)`), as a value of the Currency column is.

## What is not read?
- A currency named only under the table or in the sheet's or the file's name; a heading in one word all in capitals (`TUTARUSD`).

Tests: `tests/erp_bank_statement_currency_places_test.php`.

Related: docs/memory/platform/sheet-reader.md, docs/memory/erp/erp-bank-statement-remembered.md
