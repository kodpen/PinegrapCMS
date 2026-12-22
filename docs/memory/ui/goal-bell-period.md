---
name: goal-bell-period
description: The period a "Goal reached" bell line names (pg_notification_goal_period()): "This year" while the goal's span runs, "2026", "Q4 2026", "Dec 2026" or its first day once it ended (#17950)
---

## Which period does a "Goal reached" line name?
- The bell words the line when it is read, from the span key in `form_id` and the line's own `timestamp` (`pg_notification_goal_period()`, `includes/notifications.php`).
- While the span that holds the line's time still runs: "Today", "This week", "This month", "This quarter", "This year" (`pg_dashboard_v2_goal_span_labels()`).
- Once it has ended: the span's own name, `pg_dashboard_v2_goal_span_name()`: "2026", "Q4 2026", "Dec 2026"; a day or a week by its first day ("21 Dec", in the site's date order, without a year), as under the bars of the goal's drawer.
- A line without a time keeps the running words; an unknown span names nothing.

## Why?
- Before (#17950) only the span key was read, so a goal reached on 31 December said "This year" on 2 January, and a day's goal "Today" the next morning.

## Who else reads it?
- The API's notifications, through the same `pg_notification_display()`. The function loads `includes/dashboard/v2/layout.php` first: it defines the constant `cards/goals.php` checks.

Test: `tests/goal_bell_period_test.php` (each span on both sides of its end).

Related: docs/memory/ui/dashboard-v2-goal-bell.md, docs/memory/ui/dashboard-v2-goal-drawer.md
