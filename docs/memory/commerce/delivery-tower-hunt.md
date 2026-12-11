---
name: delivery-tower-hunt
description: Bug hunt of the delivery tower (Delivery problems, Carrier Scorecard, segments, passes, alerts and events, API routes): what was fixed, what read clean, what was left
---

## Which hunt read the area?
- The delivery tower hunt of 2026-12-11 (`[iş] Bug hunt — Delivery tower`): both screens on a sandbox at 1,440 and 390 px, light and dark, with a parcel of every kind, a removed parcel, a marketplace order, a 20-character carrier and a long province; then the passes, events and API routes.

## What was fixed?
- Delivery problems on a phone: the four close reasons ran past the drawer ("Other" cut off); now `pg-seg-wrap`.
- Delivery problems on a phone: the problem drawer opened as a sheet 30% high (three rows of facts). Now 88% (`tall`), body scrolling; Assign to… and Close… `fit`. A `fit` sheet with long content pushed its head and foot off screen, so the long drawer takes a fixed height.
- Carrier Scorecard › Last 12 months on a phone: the hidden "Too few parcels" spans (absolute) escaped the table's scroller and widened the page by 820 px; the frame is now `position-relative`. The figure choice wraps.
- `shipment.problem_resolved` for a delivered parcel counted `days_in_transit` to the pass; it now stops at `delivered_at`, as the API does.

## What read clean?
- Desk filters and their WHERE, the save with `closed_at = 0`, audit lines, settings drawer and input, segments per right, the empty and filtered-empty states, the removed-parcel drawer.
- Nightly summary and hourly pass (lock, quiet first walk, hand-closed kinds, end-of-walk closing), alert tally, Excel export, `GET /reports/delivery` and `GET /shipments/problems` parameter checks.

## What was left?
- The Next month step at the current month leads to the same month, as on every report screen with the stepper.
- On a phone the desk's filters and Settings sit in the toolbar's sideways-scrolling row, as every `pg_screen_toolbar()` screen.

Related: docs/memory/commerce/delivery-tower.md, docs/memory/commerce/delivery-problems-desk.md
