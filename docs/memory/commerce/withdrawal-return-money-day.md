---
name: withdrawal-return-money-day
description: "A return opened from a statement of withdrawal: in time when the statement was, its money due on the statement's day, which may wait for the goods; readers, bells (#21937, #21939)"
module: returns, withdrawal_staff
---

## Did such a return come in time? (#21937)
- As its statement says: late only by a recorded arrival. `pg_return_statement_timing()` reads it, the third argument of `pg_return_timing()` puts it in place of the window's verdict; View Return, the API, MCP and the assistant all go that way. Before, an estimated delivery made the return red beside a statement in time.
- View Return says "within the legal period" or "after the legal period", with the statement's own sentence under it; also where no delivery day is known.
- The statement counts the legal period alone: a late one can lie inside a longer period of the shop's own.
- A cancelled order's statement tells nothing: the return keeps the window's verdict.
- A return without a statement keeps its verdict; where it rests on an estimate the red line reads "after the return period (estimated)", on Record a Return too.

## When is its money due? (#21939)
- `pg_return_refund_due()` alone decides, from `pg_withdrawal_money_due()` (14 days after the statement):
  - requested or approved, nothing sent: the statement's day, and `pg_return_refund_waits()` is true: it may wait for the goods, is never red and rings no bell, "due" neither.
  - sent, received or not wanted back: the statement's day, or the day that happened where the statement's had passed. The first of sent and received counts.
  - refunded, closed, rejected, given back, or an order cancelled or without money: none.
- Before, it was 14 days after the parcel, up to weeks later than the law's day, and nothing until the parcel left.
- The buyer's order page shows no day that may still wait.
- A return of its own keeps 14 days after its parcel, also where it is about goods somebody could have withdrawn from.

## What does the statement show once it is handled?
- `pg_withdrawals_money_due()`: the day until the money is paid, on its screen, in the Withdrawals tab and as `refund_due_by` of the API. Of several returns the earliest whose goods are back or sent; while none is, the statement's own.
- One marked handled with a note has no return, so no day.
- Two statements of one order: each return has its own statement's day.

## What does the API say?
- `OrderReturn` and the withdrawal have `refund_may_wait` beside the day: true while the goods are neither back nor sent, null without a day.
- `requested_in_time` can be true after `deadline` when `delivered_estimated` is true.

## What does it cost?
- `pg_return_rows_stated()` puts `stated_at` on the rows in one query, none where no row has a statement; every loader of return rows calls it beside `pg_return_rows_waived()`. A row without it is read on its own: a new loader calls it too.
- The Returns list: 7 queries with 8 rows and with 198 (sandbox, 2026-12-27).
- The API's lists read the timing once for each statement (`api_order_return_windows()`, key `statements`), as they read each delivery once.

Tests: `tests/returns_stated_money_test.php`.

Related: docs/memory/commerce/withdrawal-panel.md, docs/memory/commerce/order-returns-reminders.md, docs/memory/commerce/return-payment-not-recorded.md
