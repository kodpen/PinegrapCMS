---
name: erp-profit-exchange-difference
description: The line "Exchange difference (realised)" of ERP Profit and loss: which rows it holds, its sign, the month a cancelled one counts in, when it is shown, which other figures carry it
---

## What does "Exchange difference (realised)" in Profit and loss hold?
- What the rates did to money that has really moved, read by `erp_profit_exchange_by_month()` (`includes/erp/profit.php`), the only reader:
  - the exchange differences written on accounts: every ledger row of kind `fx_diff`, whatever wrote it (a paid invoice, an account that came to zero, a cancelled order's store credit);
  - the transfers between tills of two currencies: what arrived less what left, in the store's currency (`erp-transfer-two-currencies.md`).
- Nothing is in both: a transfer writes no account row, and an account's difference moves no till.
- Owner (2026-12-24, poll 451): the report gets this line. Before, neither was in any profit figure, so a sale of 100.00 EUR invoiced at 1.10 and paid at 1.16 showed 110.00 of profit where 116.00 had come in.

## What is not in it?
- A valuation: an open foreign invoice or a foreign till at today's rate. An invoice paid in part counts when it closes, as its difference is written then.
- A difference nobody wrote: with the automatic exchange difference switched off (`erp_fx_auto_diff()`) only the transfers are left.
- What a foreign till's own balance gained between the day money came in and the day it left (the "Known" line of `erp-transfer-two-currencies.md`).

## Which sign does it have?
- Above 0 is a gain and is added to the net profit, below 0 a loss. On an account a debit is the gain and a credit the loss, for a customer and a supplier alike (`erp_fx_post_difference()`).
- It stands under Gross profit, beside the costs and not in them: "Costs and expenses" does not hold it.

## In which month does a cancelled one count?
- The row counts on its own date, and the row that takes it back on the date of the taking back, as with a closed small remainder (`erp-close-remainder.md`). Leaving both out would change a month already closed, and a difference taken back and written again would move to today.
- An invoice's own difference is dated the day the receipt is entered, not the receipt's date (`erp_fx_post_difference()`): a receipt of November typed in December counts in December. One written when an account comes to zero has the movement's date.

## When is it shown?
- The line in the statement and its column in By month, on the screen and in the Excel file, only when the period has such a row (`exchange_rows` of the report); a shop with one currency never sees it. Gains and losses that cancel out still show it, at 0.
- With the column, By month stands under the statement at every width: beside it at 1600 px the table scrolled inside its card.
- The Site API always answers it, as `exchange_difference` in `totals` and in each month.

## Which other figures carry it?
- "Net profit this month" on the ERP dashboard and the API's dashboard: both read `erp_profit_report()`.
- Not Profitability and the order's Profit card: they work out orders one by one. By product and By account stay at gross profit.
- The cash flow report and the accountant's pack show the transfers' part alone.

Tests: `tests/erp_profit_exchange_difference_test.php`.
Related: docs/memory/erp/erp-profit-report.md, docs/memory/erp/erp-money-and-currency.md, docs/memory/erp/erp-fx-square-account.md
