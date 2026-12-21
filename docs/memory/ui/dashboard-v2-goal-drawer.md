---
name: dashboard-v2-goal-drawer
description: A My goals goal's drawer (#15692): opened by its ring, the figures as value rows, the last six spans counted on reading, Edit and Delete; the bell line is in dashboard-v2-goal-bell
---

## What opens a goal's drawer?
- Its ring, a bare button `.pg-dash-goal-open` ("Open goal {name}"), on the card and in the "+{n} more" list's drawer; from the list it opens on top of it, in the same place (`ui/panel-drawer-default.md`).
- `goalDrawer()` in `assets/js/pg_dash_cards_personal.js`: `dialog.drawer#pg_dash_goal_one`, 420 px from the side, a sheet from the bottom under 576 px; it takes the dashboard's palette through `.pg-dash-goals-drawer`.

## What does it show?
- The ring large (8rem) over the goal's state ("On track · 17 days left"), and "Only for …" when narrowed.
- Value rows (`dl.pg-dash-goal-values`): Reached, Target, Still to go, Days left (a part of a day counts as one); sent with the card's data (`reached` is `value`; `target`, `left`, `days`).
- "Last six periods": `pgDash.bars()` with the target as a dashed rule (its fourth argument, `line`, counted in the scale), the running span last in indigo, a reached span in full cyan, the others pale; the spans' names under the bars, "Target {n}" under them.

## How are the last six spans counted?
- On opening, by `dashboard_goal_history` {index} (`includes/panel/dashboard.php`, read-only, every panel role, the caller's own goal by its place among the drawn goals, as the card's script numbers them from 0 (`pg_dashboard_v2_goals_drawn()`); a goal on a metric they can no longer count is not drawn and takes no number.): `pg_dashboard_v2_goal_history_answer()` in `cards/goals.php`.
- Nothing is stored: one count from each span's start with the card's own queries (`pg_dashboard_v2_goal_raw()`); a closed span is its count less the next span's (`pg_dashboard_v2_goal_less()`), the average order value as amount and orders apart. Spans: `pg_dashboard_v2_goal_spans_back()`, each starting where the one before ended.
- Names: a day or a week by its first day ("14 Dec"), a month "Dec 2026", a quarter "Q4 2026" (`Q{var:1} {var:2}`), a year (`pg_dashboard_v2_goal_span_name()`).
- Visits narrowed to a page read `visitor_content_hourly`; spans older than the rollup keeps read 0.

## What do Edit and Delete do?
- The foot, when the dashboard is not locked: Delete (`pg-button-danger`) saves the list without the goal; Edit puts the goal form in the drawer, filled, its fields `pg_dash_goal_edit_*` so it never clashes with the card's form. Cancel goes back to the view.
- A saved change closes the drawer and draws the card again (from the list, the list's drawer is closed too).

## When does the bell tell a reached goal?
- Once a span; the rules are in `ui/dashboard-v2-goal-bell.md`.

Related: docs/memory/ui/dashboard-v2-goal-bell.md, docs/memory/ui/dashboard-v2-goals-card.md, docs/memory/ui/dashboard-v2-goal-metrics.md
