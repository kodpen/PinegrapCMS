---
name: daily-digest-sheet-counts
description: How the daily digest's sheet counts "N more" (#17639): the rule is in each query, six rows read and the rest counted, so 200 overdue tasks no longer hide the one due today; costs on 150,000 orders
---

## What was wrong?
- Reads stopped at a row limit before the rule was applied: 211 overdue tasks gave no row for the one due today and "195 more"; stock looked at 500 sold products in no order; parcels, refunds, payments and coupons counted at most 100, forms and approvals 50, and the oldest approvals went unnamed.

## How is a list read now?
- Its rule is in the query. `ws_digest_sheet_list_sql($select, $from, $order)` gives `rows` (one past `WS_DIGEST_SHEET_NAMED`) and `count` under the same FROM and WHERE; `ws_digest_sheet_read()` asks the count only when there are more than five. The `*_rows()` functions take the total, and `ws_digest_sheet_named()` words the rest.
- A new list on the sheet follows this: never a `LIMIT` and then a rule in PHP.
- Tasks: `ws_digest_sheet_tasks_sql(…, 'late' | 'today')`, two reads. The minute counts, not its seconds, as the rows' own rule.
- Stock: `HAVING` lays the stock against the pace, ordered by the days left. The pace counts the pieces sold inside bundles too (`order_item_components`, #19827), each half of the union on the window's orders alone.
- Parcels: "over two working days" is one midnight in the query, `ws_digest_sheet_two_working_days()`, tested against `ws_digest_sheet_working_days()`; both take the day off rule, `ws_day_off()` on a site, Monday to Friday without one. A cash on delivery order and one on the ERP account are left out of the payment rows while their parcel is here, in the same query.
- Refunds: `pg_dashboard_ops_refund_list()` for the names, a count on `pg_dashboard_ops_refund_states_sql()`.
- Approvals: counted by channel, each channel's right asked once, then the five oldest of the allowed channels (`ws_approvals_waiting_from_sql()`; `ws_approvals_waiting()` elsewhere still reads the newest 50).

## Which are still read whole?
- Forms and mailboxes: one row each, as many as the site has.
- Agent questions: whom one waits for is read from its message, so every open one is looked at anyway.
- Failed flow runs: ten pages of 100, then "or more", on the count of other flows too.

## What does it cost?
- MariaDB 10.11, 150,000 orders, 40,000 tasks, 3,000 products sold in the month: tasks 43 ms, stock 72 ms, orders 74 ms. Every order query runs on `order_date` or `idx_refund_status`, the tasks on `idx_channel`; no index was missing.

## Tests
- `tests/workspace_digest_sheet_ahead_test.php`, `tests/workspace_digest_sheet_hunt_test.php`: the queries run on SQLite.
