---
name: dashboard-v2-sitesearch-card
description: New dashboard Site search card (DG6): its gate, the two tiles, five terms (three most searched, then those that found nothing), the period, the foot to the Site Search section
module: site_search_stats
---

## Where is it?
- Card id `sitesearch`, title "Site search", `bi-search`, category Visitors after Google Analytics, width S, period Last 7 Days (Today and Last 30 Days by the pill), no compare. Gallery line "What people look for on the site, and the words that found nothing", sketch `rows`, NEW. In no preset. Plan step DG6 of `dashboard-card-gallery`.
- `includes/dashboard/v2/cards/sitesearch.php` (`pg_dashboard_v2_card_sitesearch()`, pure `pg_dashboard_v2_sitesearch_rows()` and `pg_dashboard_v2_sitesearch_window()`), renderer `pgDash.renderers.sitesearch` in `assets/js/pg_dash_cards_visitors.js`, styles "Site search and Not found (404) cards" (`.pg-dash-found-*`) in `pg_dash.src.css`, `--pgd-*` only.

## Who is offered it?
- Gate `sitesearch`, `pg_dashboard_v2_sitesearch_gate()`: the Visitors screen's access (role < 3 or `manage_visitors`, `validate_visitors_access()`), while `pg_site_search_stats_ready()`; before the 11.0.147 table the card is not offered and the loader answers `denied`.

## What does it read and show?
- `pg_site_search_figures($from, $to, 5)`: the Site Search section's read (`visitors/site-search-rollup.md`) with five terms of each list instead of the section's 100. The period's days from `pg_site_search_period_start()`, today included.
- Tiles: Searches and Found nothing (the summary's `searches` and `zero_results`), as the section counts them; nothing else is counted.
- "Most searched terms": at most five terms (`PG_DASHBOARD_V2_SITESEARCH_ROWS`): the three most searched, then the terms that found nothing most often not yet listed, then the next most searched while there is room.
- Only a term whose every search found nothing shows the "Found nothing" tag in the warning tone instead of its count, whichever list it came from. The second list holds every term that found nothing at least once, so before #17115 a term found on 49 of 50 searches was tagged "Found nothing".
- The title of the count or tag is `pg_dashboard_v2_sitesearch_label()`: "1 search", "12 searches", and "50 searches, 1 found nothing" while some searches found nothing and some did not (it read "1 searches" before #17115).
- No search: the tiles at 0 and "Nobody searched the site in this period."
- Foot: "Site search" to `visitors.php?tab=search&p=<today|7d|30d>#site_search`, the Search tab on the card's period.

## How is a term kept safe?
- Terms are what visitors typed: plain text in the JSON, written with `textContent` only; the test refuses `innerHTML` in the script.

## Tests?
- `tests/dashboard_v2_found_cards_test.php` (entry, gate, rows and their bound, window, reads), `tests/dashboard_v2_site_cards_hunt_test.php` (the tag and the title), the ids in `tests/dashboard_v2_cards_test.php`.

Related: docs/memory/ui/dashboard-v2-notfound-card.md, docs/memory/visitors/site-search-rollup.md
