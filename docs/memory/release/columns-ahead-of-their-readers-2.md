---
name: columns-ahead-of-their-readers-2
description: Four more columns 2026.11.0 adds before their readers: visitors.ip_match, erp_stock_moves.stock_changed, subscriptions.address_book_id, order_reports level offer; what a dropped job does
---

## Which columns are there before the code that reads them?
| Column | Poll | The job that reads it |
|---|---|---|
| `visitors.ip_match` with index `idx_ip_match (ip_match, stop_timestamp)` | 410 | tells the visits of two IPv6 visitors apart (#19059) |
| `erp_stock_moves.stock_changed` | 394 | a cancelled or returned ERP sale puts back only what it took (#18854, `workflow/decisions-made-schema-87.md`) |
| `subscriptions.address_book_id` | 393 | the renewals go to the chosen address (#18856, `workflow/decisions-made-schema-88.md`, `plans/subscription-address.md`) |
| value `offer` of `order_reports.summarize_by_1`, `_2`, `_3` | 405 | a saved order report keeps the level "Offer" (#18977, `workflow/decisions-made-schema-92.md`) |

- The three columns are NULL on every row until their job writes them; nothing is filled in backwards.

## What happens when such a job is dropped?
- It takes its column out of the open version's step and of `baseline.sql` before the release: a released version's schema stays (`released-vs-open-version.md`). A job that lands removes its row above.

## What does a move of the visitor table do with a new column?
- A copy under way (`pg_visitor_move_run()`) is started again: `pg_visitor_move_same_columns()` finds that the copy lacks the column. So the step needs no check of its own.

Related: docs/memory/release/how-to-add-migration.md, docs/memory/workflow/schema-step-prs-one-at-a-time.md
