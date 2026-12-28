---
name: erp-bank-statement-currency-places
description: A bank statement's currency named in the amount's heading (Amount (USD)), above the table (Currency: EUR) or by a cell's number format; which place speaks, what is certain, what is asked
---

## What happens where the file names another currency outside its lines?
- The rule of [[erp-bank-statement-currency]] holds: the lines are left out, counted and named; a file with no line in the account's currency is refused with both currencies named; what is not certain is asked under "What the currencies mean" and nothing is taken in until it is answered.
- Symptom before (issue #22681): `Amount (USD)`, `Currency: USD` above the table and a cell formatted `[$€-407]` were taken into a TRY account one to one.
- A file that names the account's own currency, or none, reads as before.

## Which place speaks?
- The Currency column, the amount's own cell (with its number format) and the amount's heading: another currency in the column, or in the cell, is enough. The heading speaks only where the cell names none.
- What stands above the table speaks for a line none of those says anything of, also for an empty cell of the Currency column.
- Two amount columns, `Amount (USD)` and `Amount (TRY)`: the account's own is guessed.

## What is certain, what is asked? (`includes/erp/bank_currency_places.php`)
- Heading, certain: a sign of one currency, brackets, a code in capitals, a first or last word (`amount_usd`, `AmountUSD`, `Betrag in EUR`, `Tutar ABD Doları`). ALL, TOP, CUP, PEN, MOP and STD are words, not codes.
- Above the table, certain: a label with the word currency (`Währung: EUR`, `Currency` and `USD` in two cells), or a label of the account whose value is the currency alone (`Hesap türü: USD`).
- Asked: `$` or `kr` where the account's currency is not one of theirs (a dollar account takes `$` as its own), `USD/EUR`, a balance or an account's text with a code in it (`Closing balance: 450,00 USD`), two places above the table against each other.
- Not read: a rate (`Kur USD: 41,20`), "Original currency", names of companies.
- `$` beside an amount of an account that is in no dollar is asked as well; it used to pass.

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
