---
name: workspace-daily-digest-sheet-wider
description: The daily digest sheet's wider rows (DG2): tasks overdue or due today, unread forms, stock running out at the 30-day pace, coupons and campaigns ending; the two new topics ticked on an older row
---

## Which rows did DG2 add?
- In `includes/workspace/digest_sheet_ahead.php`, required by `digest_sheet.php`; plan `daily-digest-meaning` step DG2, owner (2026-12-21, `workflow/decisions-made-product-275.md`).
- Topic `tasks` ("Tasks and deadlines"): the digest channel's tasks not done or cancelled, overdue (kind waiting; also due today at an hour gone by) or due today (kind ahead), five of each, then "N more"; each is read on its own, so 200 overdue never hide today's. Binned tasks are left out (`ws_task_live_sql()` in `ws_digest_sheet_tasks_sql()`, the census of `tests/workspace_task_bin_census_test.php`).
- Also under `tasks`: form submissions unread for over a day, one row a form, five forms, then "N more", the oldest one's tag (kind waiting). Read state is the bell's (`pg_form_unread_condition()`), as the main menu's Forms count.
- Topic `stock` ("Stock and campaigns"): products sold in the last 30 days (orders `complete`/`exported`, not cancelled) whose stock lasts 7 days or fewer at that pace (`ws_digest_sheet_stock_days()`, the same rule in `ws_digest_sheet_stock_sql()`), the soonest first; enabled offers ending within 3 days, a coupon when it asks for its code, else a campaign. Kind ahead, five then "N more".
- Overdue tasks and unread forms are "waiting", not "ahead": they already wait for somebody, and the instruction words a waiting row as what waits and how long.

## Who gets which?
- `ws_digest_sheet_topics()`: `tasks` for a reader of the digest's channel (`ws_digest_sheet_tasks_readable()`) or a manager with forms; `stock` with `ecommerce` and products or offers readable (`ws_ai_readable_types()`); each part checks its own gate.
- Forms only for role < 3 (`ws_digest_sheet_forms_readable()`): Submitted Forms' folder rule (`check_edit_access()`) reads the signed-in session, which a digest written at its hour has not, so a lower role gets no form rows rather than a guess.

## Why are the new boxes ticked on an older row?
- The plan asks for "Tasks and deadlines" and "Stock and campaigns" ticked on a stored row. The `ws_daily_digest` JSON row has `known`: the topics it was stored with, ticked or not. A row without it knew `ws_digest_topics_first()`; `ws_digest_normalize()` ticks every topic the row did not know.
- `ws_digest_check()` writes `known` with every topic, so a box unticked on Save stays unticked. `ws_digest_changed()` compares the normalized rows, so leaving the new boxes ticked writes nothing. No schema; no topic key renamed.

## Tests
- `tests/workspace_digest_sheet_ahead_test.php`: each row's rule from fixtures. `tests/workspace_digest_test.php`: `known`, the card's labels and help line.
