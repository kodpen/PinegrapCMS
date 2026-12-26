---
name: erp-fx-difference-date
description: The date an ERP exchange difference carries: the day the debt was settled, the first open day in a locked period, the day one is taken back, and what a rewritten one follows
---

## Which date does an exchange difference carry?
- The day the debt was settled, never the day somebody typed it (architect, 2026-12-24): the latest of the invoice's own date and the dates of the movements that closed it (receipt, return, closed remainder). `erp_fx_settled_day()` (`includes/erp/fx.php`), pure.
- A deposit set against the invoice pays from the day it was set, not the day it came in (#21606): the difference stood in a month in which the invoice was still open.
- Money that came before the invoice gives the invoice's date, money after it gives its own. A movement made once the invoice was covered closed nothing and moves no date.
- An account whose movements in a currency came to zero: the day of its last movement in it (`erp-fx-square-account.md`).
- Before, an invoice's difference took today's date: a receipt of November typed in December put its gain in December's profit.

## And when that day is in the locked period?
- The first open day, the one after the lock date (`erp_fx_open_day()`), not today. The press "Write the exchange difference" follows it too.

## On which day is a difference taken back?
- On the day the movement it belongs to leaves the books. A cancelled receipt, return or remainder is turned round by a row of the day of the click, a bounced cheque by one of the bounce's date; the difference goes with that row (`erp_fx_taken_back_day()`).
- An allocation that is only removed turns no movement round: the difference leaves its own day, or the first open day when that one is locked.

## And one that is written again?
- An invoice that stays paid with an allocation less has its difference written again on the day the rule gives.
- After a cancel that is not before the day the old one was taken back: until then the old one stood, and both would count in the month of the receipt.

## What about rows from before?
- They keep the day they were typed. No step rewrites them.

Tests: `tests/erp_fx_difference_date_test.php`. Related: docs/memory/erp/erp-period-lock.md, docs/memory/erp/erp-fx-square-home-account.md, docs/memory/erp/erp-money-and-currency.md
