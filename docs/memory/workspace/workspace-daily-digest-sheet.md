---
name: workspace-daily-digest-sheet
description: The daily digest's sheet (DG1): what the site gathers without the assistant, its rows and kinds, the 30% figure rule, the brief's reads called, a quiet day that asks nothing
---

## What is the sheet?
- `ws_digest_sheet($asker, $topics, $now)` in `includes/workspace/digest_sheet.php`: rows gathered with no assistant and only what the asker may read. A row: kind (waiting, changed, ahead, broke), topic, facts (plain English), the record's tag. Sorted waiting, changed, ahead, broke.
- Why: owner (2026-12-21, `workflow/decisions-made-product-275.md`): the digest says what needs somebody and why, never the dashboard's counts; plan `daily-digest-meaning` step DG1.

## What does each topic give?
- E-mail: one row a mailbox, its conversations not closed whose newest mail came in over a day ago with no answer (`last_in_at > last_out_at`), their count and the oldest one's age; never a subject, a name or an address. Channels as `ws_mail_ai_channel_ids()`, not archived; a removed mailbox's mail is left out.
- Orders: paid and not shipped for over two working days (`ws_day_off()`: the site's week and holidays) since the payment came or a pre-order's day (`ws_digest_sheet_shipping_sql()`, the parcels of `pg_dashboard_ops_shipping_scope()`), cash on delivery in words of its own; a refund waiting (`pg_dashboard_ops_refund_list()`); a payment waited for over a day, 30 days back (the orders list's Awaiting payment).
- Waiting for approval: approvals and agent questions waiting for the asker, in channels `ws_runs_ai_channel()` passes, with their age; an approval's title only from a public channel or the digest's own.
- Flows that failed: per flow the asker reaches, the runs that ended failed since yesterday's midnight and the box the newest stopped at; the flow's id is in the facts (no flow tag exists).
- Figures (role < 3; orders also need `ecommerce`): visits (`visitor_stats_hourly.new_visitors`) and orders, yesterday whole and today's hours gone by, a row only at 30% or more (`WS_DIGEST_SHEET_DEVIATION`) from the same weekday's average of the four weeks before; visits need an average of 20, and figures kept for all four weeks (`ws_digest_sheet_days_kept()`).
- Every list names five, then "N more", the real number (`daily-digest-sheet-counts.md`); a name is one line of at most 80 characters (`ws_digest_sheet_name()`).
- Tasks and deadlines, Stock and campaigns (DG2): `workspace-daily-digest-sheet-wider.md`.
- Then the brief's reads: `pg_dashboard_brief_traffic_order_reads()` and the slow pages (`pg_dashboard_brief_perf_window()`, `_traffic_move()`, `_pages_slower()`, taken out of `pg_dashboard_brief()` so both call them).

## Which topics are read?
- `ws_digest_sheet_topics()`: the chosen ones the asker may read: mail `ws_mail_ai_offered()`, orders `ecommerce` and the order kind readable, approvals `ws_runs_ai_waiting_offered()`, flows `ws_runs_ai_flows_offered()`, figures role < 3, tasks a reader of the digest's channel or a manager with forms, stock `ecommerce` with products or offers readable.

## What is a quiet day?
- `ws_digest_ai_queue()` gathers the sheet before it queues; nothing on it (`ws_digest_sheet_asks()` false) queues no request and spends no token, and `ws_digest_sheet_mark_quiet()` writes `quiet` (Y-m-d) into the `ws_daily_digest` row as stored, so the sheet is gathered once a day. No topic readable still queues, so the failure says why.
- `ws_digest_ai_start()` gathers it again (a held request may run late); empty, it marks the day quiet and fails with "Nothing needs you today.".
- `quiet` is kept by `ws_digest_normalize()`, ignored by `ws_digest_changed()`, kept by `ws_digest_save()` when a settings save carries none.
- The Assistant card reads "Nothing needs you today." (`ui/dashboard-v2-ai-card-digest.md`).
- Claude's digest reads the same sheet with its own gates and the same quiet day: `workspace-claude-daily-summary-brief.md`.

## Tests
- `tests/workspace_digest_sheet_test.php`, `tests/workspace_digest_sheet_hunt_test.php` (`daily-digest-sheet-hunt.md`).
