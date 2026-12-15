---
name: erp-expense-currency-kept
description: An expense keeps the currency it is given while foreign currencies are off; one other than the home currency is refused, never rewritten as the home currency
---

## Which currency does an expense save with foreign currencies off?
- The one it is given: `erp_expense_save_check()` (`includes/erp/expenses.php`) no longer puts the home currency in its place. Off, `erp_fx_currency_allowed()` allows only the home currency, so a foreign one is refused with "That currency is not enabled for the ERP." on `currency`.
- The change form (`add_erp_expense.php`) draws no Currency box while foreign currencies are off; for a stored unpaid expense it sends that expense's own currency, rate, rate date and source.

## What did it fix?
- An unpaid 100 USD expense changed after foreign currencies were switched off (a new description, in the panel or through `POST /erp/expenses/{id}`) was kept as 100 TRY at rate 1, its base figures and the profit and VAT reports with it. A USD repeat wrote its next expense the same way; now the run records the refusal as the repeat's last error and tries again later.
- The same rule as the invoice draft editor (`erp-manual-invoice-issue-checks.md`).
- Test: `tests/erp_expense_currency_kept_test.php`.

Related: docs/memory/erp/erp-expenses.md, docs/memory/erp/erp-money-and-currency.md
