---
name: screen-figure-kept-figure-hunt
description: Bug hunt (2026-12-29) of sums, tax, hours and end times a script shows while somebody types, held against what the server keeps: what was fixed, what read clean, what was left
---

## What was the area?
- Every place where JavaScript adds up money, tax, a discount, a quantity, hours or an end time before the save, held against the PHP that writes it (PR #23445). The kept figure stands; the screen follows it.

## What was fixed?
- A price in the visitor's currency was drawn again a hundredth lower: 12.70 at 0.85 printed 10.80 and became 10.79 once `software.prepare_price` wrote it (product page with options, instalments, express order summary).
- Payment Received › fee: 0.080 was read as 80.00 and 1234.560 as 1,234,560.00, "The fee cannot be more than the sum" held the form back (`orders-bulk-payment-fee.md`).
- Add Expense: the preview took a rate of more than three decimals as typed, 12.45 at 8.8755 showed 1.10 and kept 1.11 (`erp/erp-expense-form-checks.md`).
- A task's estimate box opened at the nearest quarter of an hour: a task of 20 minutes opened at 0.25, and typing 0.25 changed nothing, as it looked untouched. It opens at two decimals now, which always read back to the same minutes (`estimateHours()`, `workspace.js`).

## How does a script round a half as PHP does?
- `toFixed()` rounds the exact float down where `number_format()` rounds up: 10.795 is 10.79 against 10.80.
- PHP itself changed: up to 8.3 the first 15 digits are rounded, from 8.4 the float itself, so 200.50 at 0.85 prints 170.43 on 8.3 and 170.42 on 8.4.
- `pg_money_format_json()` tells the page which one the server is (`float_halves`), and `software_money_hundredths()` (`frontend.src.js` and its hand-kept `.min` twin) follows it. On PHP 8.6 it met `number_format()` in all of 312,000 cases; `toFixed()` missed 14,436.
- Multiply in the server's order, `cents / 100 * rate`: another order gives another float.

## What read clean?
- ERP document editor: line and document discount, several rates, second tax, foreign currency; waybill, returns, bank statement.
- New order and counter sale: totals, cash rounding, split parts; the product price is asked from the server.
- Refund window and the returns stock form.
- Tax zone total, express order recompute, surcharge, gift card and credit.
- Classic express order: the script leaves a total with a gift card or surcharge alone.
- Cart quote summary: a quantity that is not whole is refused.
- Product builder price rules (`pgPriceRuleCompute()` is `pg_variant_price_compute()`), mass edit, bulk price templates.
- Form rules, custom form pages, booking screens, calendar moves, Workspace event and plan end times.
- No arithmetic in the browser: payout, make, purchase order, donation, tip, gift card box.

## What was left, and why?
- Data table and Flow cells round with `Math.round(x * 100)`: a cell is a number, no kept money.
- The counter sale reads 0.125 as 125.00 on the screen and on the server alike.
- An ERP transfer's rate text shows four decimals: display only.
- The first price of a product page's range is written without the currency code; the figures are right.

Tests: `tests/visitor_money_rounding_test.php`, `tests/order_payments_fee_reading_test.php`, `tests/erp_expense_preview_figures_test.php`, `tests/workspace_task_estimate_box_test.php`.
