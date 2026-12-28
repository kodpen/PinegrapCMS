---
name: erp-bank-statement-line-rate
description: Recording a bank statement's line of a foreign-currency account on a day without a recorded exchange rate: the Exchange Rate box beside the Record buttons, what it takes
---

## How is a line recorded when no exchange rate is known for its day?
- An Exchange Rate box stands beside "Record for …", "Record as a collection / payment" and "Record as an expense" of a line whose account is in another currency than the store's, with foreign currencies on and no rate for that day or before it (`erp_bank_line_needs_rate()`).
- It takes what every rate box takes ([[erp-fx-rate-typed-check]]); the money is booked with the source `manual` and the line's day (`erp_fx_rate_pick()`). Nothing is added to the rate history.
- Symptom before: the refusal said "Run Update Exchange Rates or enter the rate", and the statement had no box for one.
- "Record the N suggested lines" has no box: such lines are named with the refusal, and each is recorded with its own button.

Tests: `tests/erp_bank_statement_steps_test.php`.

Related: docs/memory/erp/erp-bank-statement-lines.md
