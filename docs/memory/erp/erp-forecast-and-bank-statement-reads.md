---
name: erp-forecast-and-bank-statement-reads
description: What the ERP cash forecast and a bank statement cost to open: the accounts' terms, the open invoices of the lines' amounts and the accounts of one name are each read once, not once a repeat or a line
---

## Which rows do the two screens read together?
- Cash forecast (`erp_cashflow.php?view=forecast`): `erp_cash_forecast_terms()` reads the payment terms of the accounts with a repeating invoice in one query. Before, `erp_account_due_date()` read the account once a coming repeat.
- Bank statement: `erp_bank_open_invoice_finder($lines)` reads the open invoices of all the open lines' amounts on the first line that asks, one query a direction (sales, purchase). Before, one query a line, each adding up all returns.
- Bank statement buttons: `erp_bank_suggestion_labels()` reads the accounts of the suggested names in one query. The database groups the names, so its collation still says which ones are one name.

## How does the forecast keep the due date's rule in one place?
- `erp_cash_forecast_repeat_due()` hands `erp_invoice_recurring_due_date()` the account's own term as days to pay, or account 0, for which `erp_account_due_date()` takes the store's default without a query. A change of the rule for an account's own term is made there too.

## How long does a finder live?
- One working out of the suggestions (`erp_bank_statement_suggestions()` makes it). Kept longer it would offer an invoice paid since. `erp_bank_line_suggestion()` asked without one reads for its line alone.

## Where did the bank statement's CPU go?
- Each line folded every account's name and cleaned its tax number again. `erp_bank_account_keys()` does it once an account (`name_fold`, `tax_digits`, `tax_mixed`), the line's words are folded once a line.

## What did it cost before and after?
- Sandbox, PHP 8, MariaDB, Performance Log figures, average of five openings: 772 accounts, 4,270 invoices, foreign currencies on. Queries, CPU ms, time ms.

| Screen | Before | After |
|---|---|---|
| Cash forecast, 45 repeats, 90 days | 125, 21, 49 | 56, 20, 48 |
| Statement, 1 line naming an account | 46, 9, 20 | 46, 9, 20 |
| Statement, 60 lines naming an account | 105, 87, 113 | 46, 17, 32 |
| Statement, 1 line naming none | 48, 8, 22 | 48, 9, 24 |
| Statement, 45 lines naming none | 136, 70, 173 | 49, 14, 32 |
| Statement, 101 mixed lines | 173, 129, 240 | 49, 20, 39 |

- The pages were the same before and after, also with foreign currencies off and with the books locked.
- The forecast's CPU is its open documents, not the repeats: nothing was gained there.

Tests: `tests/erp_forecast_and_bank_statement_reads_test.php` (every line and repeat against its own query, and the count).
