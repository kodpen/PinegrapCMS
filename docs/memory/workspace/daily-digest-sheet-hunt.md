---
name: daily-digest-sheet-hunt
description: Bug hunt of the daily digest's sheet with data in every row (2026-12-22, #17642): eight faults fixed, among them orders, late flow runs and two digests a day; what read clean, what was left
---

## What was read?
- `digest_sheet.php`, `digest_sheet_ahead.php`, `digest_ai.php`, `digest_claude.php`, the reads they call, and the dashboard's Assistant card, on a sandbox with a row of every kind. The setting and the delivery were the earlier hunt's (`workspace-daily-digest-hunt.md`).

## What was fixed?
- "Visits yesterday: 100, 300% above the average" on a site two weeks old: the weeks before its first figure counted as zeros. Visits and orders now need figures over all four weeks.
- A flow run was read by its start, so one that waited five days and failed today was not told of, and 100 runs of one flow hid the others. Read by its end (`finished_since` of `ws_flow_runs_across()`), up to `WS_DIGEST_SHEET_RUN_PAGES` pages, then "or more".
- Payment waited for: the condition was a copy without the gift cards' unpaid part and with orders of nothing. Now `pg_order_list_quick_sql('awaiting_payment')`, the orders list's filter.
- "Paid and not shipped" named orders not paid yet, which stood under payment waited for too, and counted a late transfer from the order's day. It waits from the later of order and payment; an unpaid cash on delivery order reads "To be paid on delivery and not shipped" and has no payment row before it ships.
- Mail in an archived channel or of a removed mailbox (`Mailbox ""`) stood there every day, though nobody can answer it.
- An approval's title from a private channel went to everybody who reads the digest: `ws_digest_sheet_title_shown()`.
- Mailboxes, flows and forms had no limit, and a line break in a product's name began a row of its own.
- Two screens opened at the hour queued two digests: `ws_digest_queue_once()`.
- Tests: `tests/workspace_digest_sheet_hunt_test.php`.

## What read clean?
- Refunds, tasks (done and binned left out), forms, coupons and stock against their records; the topics the asker may read; a direct message and an assistant's talk never on the sheet.
- The first hours of a day on the days the clocks change (PHP counts wall clock hours); a deleted message's approval; the tags' records; the instruction; the card at 1440 and 390 px.
- 150,000 orders: each topic in 15 ms or less, no index missing.

## What was left?
- Issue #17639: tasks due today are pushed out by 200 overdue ones, and stock looks at 500 products in no order.
- Only the newest 50 approvals are read (`ws_approvals_waiting_sql()`), so the oldest of more is not named.
- A mailbox's, a flow's and a form's name is shown to everybody who reads the digest's channel, a guest it is shared with too: the setting says "Everybody who reads the channel sees the digest."
- A day marked quiet stays so when a topic is ticked later that day.
- A shop with one or two orders a day has an orders row most days: only visits have a floor.
