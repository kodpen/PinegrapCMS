---
name: bug-hunt-areas-visitmap-position
description: Bug hunt 2026-12-10 on the Visitor map card's abroad share (#14781) and the average Google position's change in places (#14780): what was read, the one fault fixed, what was left
---

## What did the hunt read?
- `includes/dashboard/v2/cards/visitmap.php`: `pg_dashboard_v2_visitmap_home()`, `_countries()`, `_world()`, `_data()` and the card; `pg_erp_store_country()`; `pg_sales_map_country_code()` and `pg_sales_map_match_region()`; the renderer in `assets/js/pg_dash_cards_visitors.js`.
- `pg_gsc_position_change()` and `pg_gsc_totals()` (`includes/fn/search_console.php`), its three callers: `pg_dashboard_v2_position_change()` (`cards/gsearch.php`), `search_console_change()` (`search_console.php`), `pg_visitors_google_position_change()` (`includes/visitors/google.php`); widget 31 shows no position change.

## What was fixed?
- The position's change was measured between the unrounded positions, the tile shows them to one decimal: 7.06 now against 7.14 before (both read 7.1) said "up 0.1 places", 7.04 against 7.06 (7.0 against 7.1) said "no change". Now both are rounded to one decimal first (`pg_gsc_position_change()`), as `visitors/search-console-screen-messages.md` describes. Test: `test_gsc_position_change_between_shown_positions`.

## What read clean?
- Sign and direction: a smaller position is "up" and good on all three screens; the arrow and the colour follow `good`.
- No period before: `pg_gsc_comparable()` keeps the change off on every screen; a period before with no impressions has position 0, so no change (Visitors checks impressions too).
- A site with no country: home is the busiest located country; no located visit leaves no map and no abroad part. A set country with no located visits of its own turns the card to the world map with abroad 100%.
- Country codes: `countries.code` and the stored visit country are both ISO alpha-2 (XX and ZZ are dropped by `includes/geo.php`).

## What was left, and why?
- "abroad X%" rounds to a whole percent, so a few foreign visits among many read "abroad 0%" and a few home visits "abroad 100%". A wording such as "under 1%" would be a new text and a choice of form; not a wrong figure, left as is.
- The region map matches every city of the period against the home country's provinces, whatever country the visit came from; a foreign city spelled as a province would place a bubble. No such case was found among the Turkish names; older than this area's PRs.
