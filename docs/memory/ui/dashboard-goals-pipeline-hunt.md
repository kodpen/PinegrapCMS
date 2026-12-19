---
name: dashboard-goals-pipeline-hunt
description: Bug hunt of the new dashboard's My goals and Pipeline cards (2026-12-19): Pipeline box fixes (Forms, Carts, Delivered links; Orders average currency), what read clean on both cards
---

## Which area was it?
- `includes/dashboard/v2/cards/goals.php`, `includes/dashboard/v2/personal.php` (goals part, `dashboard_personal_save`, `dashboard_goal_history`) and `includes/dashboard/v2/cards/pipeline.php`, read against `dashboard-v2-goals-card.md`, `dashboard-v2-goal-metrics.md`, `dashboard-v2-goal-drawer.md` and `dashboard-v2-pipeline-card.md`. A code read with unit tests; nothing drawn changed, so no sandbox run.

## What was fixed on the Pipeline card?
- Forms box: its link kept the submitted forms list's Unread, Not answered, payment, last-24-hours and "Last modified" date filters from an earlier visit, so it could list fewer forms than the box counted. It now opens through `pg_dashboard_v2_counted_list_url()` (`pg_dashboard_v2_pipeline_forms_url()`), as the brief's forms link does.
- Carts box: it counts every order started in the period (the note tells how many are still open), but its link opened the Orders list on `incomplete` only, so "Carts 12" opened a list of 2. The link now opens every status (`status=any`) on the period.
- Orders box: "Average" averaged `orders.total` as stored, so an order charged in another currency was read as base money. It now averages `pg_order_base_sql('orders.total')` (`pg_dashboard_v2_pipeline_average_sql()`), as the Ecommerce Summary card sums it.
- Delivered box: it counts parcels delivered in the period (`delivered_at`) but opened every order. It now opens the Orders list on the "Delivered" quick filter over the period, every status (`pg_dashboard_v2_pipeline_delivered_url()`). The list has no delivery-date filter, so the period is the order date: an order placed earlier and delivered in the period is not listed, and the list counts orders, not parcels.
- Tests: `tests/dashboard_goals_pipeline_hunt_test.php`, the Carts and Delivered cases in `tests/dashboard_v2_pipeline_test.php`.

## What read clean on My goals?
- Span edges in the site's time: today, Monday 00:00 (a Sunday stays in its own week, the next Monday starts a new one), quarter, year, and the DST weeks of Istanbul, New York and Berlin; the last six spans each start where the one before ended.
- "Ahead of the time gone by": at the span's first minute 0 of a target is On track, at its last minute anything short is Behind; a new month starts at 0% by design.
- Targets: whole, 1 to 1,000,000,000, else the goal is dropped; money goals in whole base units over `pg_order_base_sql()` minor units.
- The twelve-goal cap is enforced in `pg_dashboard_v2_goals_clean()` on save, not only in the form. `dashboard_personal_save` checks the token and writes only the caller's row; a locked layout is refused; a failed save answers an error the card shows. Two tabs saving: the last save wins.
- A goal on a switched-off module or a metric the reader lost is not drawn and takes no history index; a failed query reads 0, never an error.

## What read clean on the Pipeline card?
- The eight spans always sum to the box's figure (the figure is their sum); each step behind its gate (Designer 1 above Manager 2 via `role < 3`/`< 2`); the Orders, Subscribers and New contacts links open the period with the box's own conditions.

## What was left?
- The goal script's `fill()` uses `String.replace` with a string, so a goal name holding `$&` reads oddly in its button labels; cosmetic, not fixed.
