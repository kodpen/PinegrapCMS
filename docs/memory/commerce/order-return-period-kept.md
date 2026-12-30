---
name: order-return-period-kept
description: An order keeps the shop's own return period it was sold under (orders.return_period_days): who writes it, who reads it, what NULL means, what a shorter setting does to orders already placed
module: return_period
---

## Does a shorter return period shorten orders already placed?
- No. The order keeps the shop's own period of the day it was completed, in `orders.return_period_days`; a buyer has the longer of that and today's setting. A longer setting still helps every order.
- The legal period is not touched: `legal` of `pg_return_period_days_of()` never reads the column.
- Before, the setting was read live: a shop that set 60 days for the holidays and 14 again in January shortened the time of those who bought in December.

## What does NULL mean?
- "Not kept": the settings were never saved, the shop's own period was empty or 0 that day, or the order is from before the column. Such an order follows the setting as it is now; nothing is guessed into it.

## Who writes it?
- `pg_return_period_keep($order_id)` alone, once the order is complete. Three places complete an order and each calls it: `pg_order_complete()` (site checkout, payment message, offline payment, renewal, form fee, booking deposit, exchange), `pg_local_order_complete()` (counter, Add Local Order, API, MCP) and `mp_order_write()` (marketplace import).
- A restored order keeps what it had: a cancellation does not clear the column.

## Who reads it?
- `pg_return_period_kept($order_id)`, called by `pg_return_delivery_state()`, which hands the days to `pg_return_window()` and that to `pg_return_period_days_of($delivered, null, $kept)`. My Account, the staff screens, the API and the mails read the window, so all show one day.
- The column comes with step 11.0.463 (#23721), which fills no row. On a database that has not run it nothing is written, every order reads as not kept, and the settings screen keeps its old sentence, that a shorter period also applies to orders already placed (`pg_return_period_shorter_text()`).

Tests: `tests/order_return_period_kept_test.php`.

Related: [[shop-return-period]], [[order-returns]], [[decisions-made-schema-141]]
