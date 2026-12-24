---
name: erp-transfer-two-currencies
description: A transfer between tills of two currencies takes what left and what arrived: which currency, amount and base figure each row keeps, and what the rate did between them
---

## What does a transfer between two currencies keep?
- Both amounts: what left the From till and what arrived in the To till (#19398, PR #19562). Each row of the pair holds its own till's currency, amount, rate and `amount_base`; no column was added. `erp_transfer_sides()` in `includes/erp/cash.php`, asked through `erp_transfer_money()` by the screen, the API and its dry run.
- What the rate did between them, the exchange difference, is the arriving row's `amount_base` less the leaving row's, on the transfer's date; below 0 is a loss. The pair holds it: no account row is written, since no account takes part, whatever the automatic exchange difference setting says.
- Before, it was refused: a card provider's payout in the store's currency could not leave the till kept in the charged one, and foreign currency could not be sold at the bank.

## Which base figure does each till move with?
- A row in the store's currency: its own amount. A foreign row: its amount at the rate recorded for the day, as every other movement of a foreign till.
- Not the till's own average: its opening figure has no base value, and a movement dated back later would change what was already written.
- A foreign row with no recorded rate takes the other row's base figure (source `manual`), so there is no difference. Two foreign tills with neither rate: refused.

- Known: a foreign till emptied to 0 can keep a small base figure in the cash flow report, since money came in and left at the rates of different days. An expense paid out of such a till does the same.

## Where is the difference counted?
- In the all-tills cash flow report, on the transfer's date, as "Exchange difference": neither money in nor out, but in the opening, the balance, the CSV and Excel files and the API report (`exchange_difference`). Its column and card show only in a period that has one. For one till the transfer is its money in or out (`erp-cashflow-report.md`).
- In the accountant's pack: a row under Receipts and payments of the Summary sheet.
- In Profit and loss, with the differences written on accounts (`erp-profit-exchange-difference.md`).

## What does the form ask?
- Transfer shows "Amount that arrived" only while the two tills hold two currencies, and the rate the two amounts make under it, the dearer currency as the one. No rate is asked for.
- Two tills in one currency take one amount; another figure sent as arrived (`amount_received`) is refused, not dropped.

## How is a wrong one put right?
- With a transfer the other way, the two amounts swapped, on the same date: both amounts and exactly the difference come back. A transfer has no cancel; the Transfer screen and the API's text say so.

## What about currencies without decimals, or with three?
- Every amount is kept in hundredths, so JPY works as it is, and KWD with two decimals: three digits after a separator read as thousands (`erp_kurus()`).

Tests: `tests/erp_transfer_two_currencies_test.php`.
Related: docs/memory/erp/erp-transfer-blank-till-currency.md, docs/memory/erp/erp-money-and-currency.md, docs/memory/erp/erp-cashflow-report.md
