---
name: erp-bank-line-invoice
description: Which bank statement line is offered an open invoice: one that names its account closes that account's one invoice of the amount, before any line that names nobody (#22990)
---

## Which line gets an open invoice?
- A line that names one account is offered that account's one open invoice of the amount, by the same query as a line that names nobody; with none or two of the amount, the account alone. Its reason says both.
- The first line that names the invoice's account takes it; a later one keeps the account alone, or nothing when its opening balance covers the day. A line that names nobody gets the invoice only when no line of the statement names its account.
- Before (#22990), a named line carried no invoice: recorded, the money stood on the account, the paid invoice stayed open and overdue, and the exchange difference was not the invoice's. A nameless line of the same amount took the invoice first.

Tests: `tests/erp_bank_line_named_invoice_test.php`. Related: [[erp-bank-statement-suggestions]], [[erp-receipt-not-for-return]]
