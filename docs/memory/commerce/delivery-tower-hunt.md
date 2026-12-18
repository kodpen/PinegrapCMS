---
name: delivery-tower-hunt
description: Bug hunt of the delivery tower (Delivery problems, Carrier Scorecard, segments, passes, alerts and events, API routes): what was fixed, what read clean, what was left
---

## Which hunt read the area?
- The delivery tower hunt of 2026-12-11 (`[iş] Bug hunt — Delivery tower`): both screens on a sandbox at 1,440 and 390 px, light and dark, with a parcel of every kind, a removed parcel, a marketplace order, a 20-character carrier and a long province; then the passes, events and API routes.
- The hunt of 2026-12-18 (`[iş] Bug hunt — delivery tower and delivery problems`): the pure rules, both passes, alerts and events, the desk's close labels, the scorecard and the two API routes, in code and unit tests; no screen opened.

## What was fixed?
- Delivery problems on a phone: the four close reasons ran past the drawer ("Other" cut off); now `pg-seg-wrap`.
- Delivery problems on a phone: the problem drawer opened as a sheet 30% high (three rows of facts). Now 88% (`tall`), body scrolling; Assign to… and Close… `fit`. A `fit` sheet with long content pushed its head and foot off screen, so the long drawer takes a fixed height.
- Carrier Scorecard › Last 12 months on a phone: the hidden "Too few parcels" spans (absolute) escaped the table's scroller and widened the page by 820 px; the frame is now `position-relative`. The figure choice wraps.
- A problem the pass closed for a status change read "Closed: Delivered" on the desk (and `close_reason` `delivered` in `GET /shipments/problems`) as soon as the parcel was delivered later: both read today's parcel row. `pg_delivery_problem_closed_by_delivery()` now counts a delivery only at or before `closed_at` (`delivered_at`, else a delivered `status_at`).
- A site's first problem walk that ended before reading a page (a failed query) saved `at` with `quiet` still 1, but the next walk was started loud (`quiet` came only from `at` 0), so every old problem would be announced to flows. `pg_delivery_tower_pass_start()` keeps a quiet record quiet until a walk ends.
- `shipment.problem_resolved` for a delivered parcel counted `days_in_transit` to the pass; it now stops at `delivered_at`, as the API does.

## What read clean?
- Desk filters and their WHERE, the save with `closed_at = 0`, audit lines, settings drawer and input, segments per right, the empty and filtered-empty states, the removed-parcel drawer.
- Nightly summary and hourly pass (lock, quiet first walk, hand-closed kinds, end-of-walk closing), alert tally, Excel export, `GET /reports/delivery` and `GET /shipments/problems` parameter checks.
- 2026-12-18: working days (checked against a day-by-day count over 14 start days and 40 lengths), not_handed_over's running day, stuck at p90 plus the setting, the summary's packed walk across ticks and its JSON round trip, `pg_delivery_tower_pass()` and held kinds, event payload days, the scorecard's tallies, shares and month keys, the arrival check, the carrier order rule.

## What was left?
- The Next month step at the current month leads to the same month, as on every report screen with the stepper.
- On a phone the desk's filters and Settings sit in the toolbar's sideways-scrolling row, as every `pg_screen_toolbar()` screen.

Related: docs/memory/commerce/delivery-tower.md, docs/memory/commerce/delivery-problems-desk.md
