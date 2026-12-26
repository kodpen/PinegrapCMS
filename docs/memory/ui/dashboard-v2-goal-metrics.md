---
name: dashboard-v2-goal-metrics
description: What a My goals goal may count (twelve metrics, each behind a figure gate), how the shop and member metrics are counted, and "Only for" one form, product group or page (#15663)
---

## Which metrics may a goal count?
- `pg_dashboard_v2_goal_metrics()` (`includes/dashboard/v2/personal.php`), the goal form's order: Visits, Form entries, Comments, New subscribers, New members, Files uploaded, Tasks done, Orders, New customers, Revenue, Average order value, Returns. Each behind a figure gate (`pg_dashboard_v2_figure_gate()`): visitors, forms, staff, staff, staff, files, workspace, shop, shop_summary, shop_summary, shop_summary, shop.
- visits, forms, comments, subscribers, files, tasks_done and orders count as the sign-in chips (`pg_dashboard_v2_chip_count()`); forms are what visitors sent (`greeting-forms-from-visitors.md`). `files` counts only the files the person's Files card shows (`pg_dashboard_v2_files_count_sql()`).
- The rest, and every narrowed goal, are counted by `pg_dashboard_v2_goal_sql()` (`cards/goals.php`, pure, the base-currency expression passed in), read by `pg_dashboard_v2_goal_value()`.

## How are New customers, Average order value, Returns and New members counted?
- New customers: customers whose first complete or exported order falls in the span, keyed as the Customers Report keys them (folded billing e-mail, else the contact; `commerce/customer-value-report.md`); a customer who gives an address later is counted once (`goal-new-customers-once.md`). Live, nothing stored.
- Average order value: base total of complete and exported orders over their count, in whole units (`pg_dashboard_v2_goal_average()`, 0 with no order); shown as money like Revenue.
- Returns: return requests (`order_returns.requested_at`) made in the span, whatever became of them.
- New members: accounts of the User role (3) made in the span (`user.user_created`, 0 on accounts older than the stamp, so never counted).

## What may "Only for" narrow?
- `pg_dashboard_v2_goal_narrowing()`: Form entries to one form (`forms.page_id`); Orders, Revenue and Average order value to one product group (orders holding a line of a product in it, directly in the group, not its sub-groups; revenue is those lines' price times quantity, before tax and shipping, without gift card lines: `commerce/gift-card-sales-apart.md`); Visits to one page (its views in `visitor_content_hourly` from the span's first hour); Comments to one page.
- Stored as `only` (the record's id) on the goal, only on those metrics. The save checks the record still exists (`pg_dashboard_v2_goal_only_known()`: a form page, a page outside the Recycle Bin, a product group not recycled) and drops a goal whose record is gone, as it drops one on a metric no longer counted.
- Drawn under the goal's figure as "Only for {name}", on Visits "Only for {name}, in page views" (also in the ring's label); a record deleted since reads "Only for a record that was deleted" and counts 0.

## How is the record picked?
- The goal form shows "Only for" under What it counts when the metric narrows: a search field asking `backend_search` (the panel search, its own access rules) for the metric's kind alone (`types`: `form`, `product_group` or `page`; `command-palette-ranking.md`); a pick shows its name with "Count everything" to undo it. Left empty, the goal counts everything.
- The card used to filter the first 20 results of every kind itself, so 20 better matches of other kinds made it say nothing was found (#17647, PR #17852). Another metric picked, or the query cut below two letters, drops the answer of a search still out; before, its records were offered under the new metric. Tests: `tests/dashboard_v2_personal_hunt_test.php`.

Related: docs/memory/ui/dashboard-v2-goals-card.md, docs/memory/ui/dashboard-v2-goal-drawer.md
