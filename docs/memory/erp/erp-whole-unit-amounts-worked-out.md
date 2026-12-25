---
name: erp-whole-unit-amounts-worked-out
description: In a shop whose currency has no decimals (JPY) the amounts the ERP works out (late fee, order profit, Profitability, Profit and loss, stock value, Net price) are whole units: where each is rounded, what keeps its fraction
---

## Which amounts that the ERP works out itself are whole units?
- In a yen shop, on the screen, in the Excel, in the PDF and in the API: the late payment fee and its average debt, order profit (the Profit card, the Profit column, Profitability), Profit and loss, every value of the stock, and an account's Net price (#21060, #21065, PR #21071).
- Before, the late fee invoice printed a unit price of ¥552.56 over a total of ¥553, and the reports printed ¥123,586.09.
- A currency with decimals, a three-decimal one (KWD, kept to hundredths) too, is not changed: its step is 1.

## With which function?
- `pg_round_to_step($minor, erp_home_unit())` (`includes/fn/order_currency.php`, `includes/erp/home_figures.php`); outside the ERP the step is `pg_shop_money_step()`. `erp_money_out()` prints a stored fraction, so a figure worked out from unit costs is rounded before it is printed.

## Where is each rounded?
- Late fee: where it is worked out, as it becomes an amount on a document. Each invoice's fee is whole and the draft's line is their sum, so the notes add up to it. The line has quantity 1, so its unit price is the amount and is whole too; a unit price typed on a document may hold more (`erp-price-more-than-two-decimals.md`).
- Order profit: `erp_order_profit_whole()` rounds the revenue and each cost, the net is the rest, the margin stays that of the exact figures. `erp_order_profit` and `erp_order_costs` keep their fractions.
- Profitability: groups and totals are added up exact and rounded last, in `erp_profitability_report()`. A break-even price is worked out from the exact report (`$unit` 1) and rounded up to a whole unit: one below it would lose.
- Profit and loss: the cost of goods sold is the one figure with a fraction; `erp_profit_finish($figures, $unit)` rounds it before gross and net, a product's and an account's cost before their profit.
- Stock value: `erp_stock_worth()` is exact, `erp_stock_worth_whole()` is what is printed, for a row and for the sums; "for sale" is the total less "closed to sale". Dashboard: `pg_dashboard_stock_summary_from_row()`, rounded once.
- Net price: `erp_account_price_net($row, $rate, $unit)`, as the store charges it.

## What keeps a fraction?
- A unit cost: Average cost, Last purchase, the Unit cost of a movement.
- A document in a foreign currency with decimals, in its own currency.

## Why can a total differ from its rows by a yen?
- What is added up is exact and only the printed figure is rounded, so three products of ¥10.40 print ¥10 each and ¥31. Months against the period, products against the total and the stock's rows against its sum may differ by a yen or so; lines of one order's profit and of one document never do.
- A late fee draft written before the change keeps its fraction until it is deleted and written again.

Tests: `tests/erp_whole_unit_reports_test.php`, `tests/erp_late_fee_test.php`.

Related: docs/memory/erp/erp-home-figures-whole-units.md, docs/memory/commerce/own-currency-whole-units.md
