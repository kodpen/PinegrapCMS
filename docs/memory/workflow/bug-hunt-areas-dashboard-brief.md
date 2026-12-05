---
name: bug-hunt-areas-dashboard-brief
description: Bug hunt of the dashboard brief (the greeting sentence, 2026-12-05, PR #13616): three faults fixed, one issue, what read clean
---

## Which area was it?
- `includes/dashboard/brief.php`: `pg_dashboard_brief()` (signals, advice, readings, tips, closers, workspace strip) and its helpers, read against `ui/dashboard-v2-brief.md`, `ui/greeting-counts.md`, `ui/dashboard-card-figures.md` and `ui/dashboard-sales-map-panel.md`. A code read with unit tests; no sandbox run.

## What was fixed?
- "More visits than yesterday, and the same orders as yesterday." was said whenever orders did not rise, so also with 0 orders against 5. Now `pg_dashboard_brief_traffic_order_reads()` says "the same" only when the counts are equal, and "though fewer orders than yesterday" when they fell.
- A sales-map row with no billing state was named "Unknown" ("Unknown leads the week with 5 orders"), and the newcomer's link sent only the state, so a state-less one listed the whole month and a shared state name listed both countries. `pg_dashboard_brief_map_place()` leaves a state-less row out of the leader and the newcomer (its orders still count in the totals) and links by country, code and state, as the Sales Map card does.
- "N forms came in this week" opened the forms list with its session's Unread, Not answered, payment, last-24-hours and date-type filters still on, so it could show fewer forms than it counted. `pg_dashboard_brief_forms_url()` resets them as `pg_dashboard_v2_counted_list_url()` does.
- Tests: `tests/dashboard_brief_hunt_test.php`.

## What went to an issue?
- #13622: low system health advice ("the security checks") linked Passwords and sessions, where no check is listed; now it names and links the worst check (`ui/dashboard-brief-health-advice.md`).

## What was read clean or left as decided?
- "Today" in the brief is the last 24 hours against the 24 before (`ui/dashboard-card-figures.md`), so "No orders yet today, and there are hours left in it" was left.
- The count keys, the advice tiers and rotation, the closers' claims only with no advice, the tips and feature gates (each screen's own gate), the baskets, refunds, shipments, contacts and Sales Map links, the workspace strip and the countdown under the clock.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/dashboard-v2-brief.md, docs/memory/ui/dashboard-sales-map-panel.md
