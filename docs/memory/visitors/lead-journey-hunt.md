---
name: lead-journey-hunt
description: Bug hunt of the visitor journey (#14999): blank contact screen from the Visitors gate, cut Interest figures, Journey filter on a phone, Hot Contacts fixes; what read clean
module: lead_journey_view, lead_score, contact_list, visitor_retention
---

## What was fixed? (#14999, 2026-12-11, seen on a sandbox)
- Contact screen blank for every contact with a tied visit: `pg_lead_journey_channel_label()` required `includes/visitors/sources.php`, whose gate `exit`s unless `PG_VISITORS_SCREEN` is defined. Also hit: the Workspace customer card's journey, the Lead sources report and `GET /reports/lead-sources` once a channel row exists. The channel names are now `pg_visitor_channel_labels()` in `includes/fn/visitor_retention.php` (loaded on every request); `pg_visitors_sources_channel_labels()` returns it.
- Interest card read "96 / …": `.pg-figures-sm` always laid four a row. The compact grid now reads `--pg-figures`; `pg_lead_score_figures_html()` asks for 2.
- Journey card's filter (All, Visits, Forms and bookings, Orders) scrolled the contact screen sideways at 390 px: `pg_lead_journey_filters_html()` uses `pg-seg-wrap`.
- Hot Contacts row button read "Açık": it takes `lang('Open it')` ("Aç"), as `workflow/decisions-made-panel-9.md` says.
- Followed by: two chips were cut at the 12rem column's edge; they now wrap in one `d-flex flex-wrap` row.
- Remind me: after the save the row's Followed by stayed empty until a reload; `pg_hot_contacts.js` now reloads the row's list (`pgListTable.reload()`).

## Why did the tests miss the blank screen?
- Other tests define `PG_VISITORS_SCREEN`, so a required gated file loads in the test run. `tests/lead_journey_view_test.php` now runs the label in a fresh PHP.

## What read clean?
- Hot Contacts at 1440 and 390, light and dark: empty line and its settings link (opens Interest score), a row of every kind (name and company, company only, e-mail only, no reason, no last visit), the longest name, the user role (no Remind me, only its groups' contacts), a failed save (the day's message in the dialog).
- `GET /customers/hot` keyset and limit bounds; `includes/fn/lead_journey_store.php` sync, tie and forget paths (read, not run).

## What was left?
- At 390 px the Followed by column sits behind "Details" (the list driver's card rule), not a fault.
