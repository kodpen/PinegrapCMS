---
name: bank-currency-month-hunt
description: Bug hunt of one month of a lira firm with a euro and a dollar bank account (2026-12-28): from the bank's file to the ledger, what was fixed, what read clean
---

## Which sums of a month on a foreign-currency bank account were wrong?
- The walk: import the statement, match its lines, settle a euro invoice in dollars, move money between the firm's own accounts, close the month, undo a wrong match.
