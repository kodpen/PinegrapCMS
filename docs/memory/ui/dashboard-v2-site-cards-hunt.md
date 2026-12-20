---
name: dashboard-v2-site-cards-hunt
description: Bug hunt of the new dashboard's visitor and site cards (2026-12-20, #17115): 404 "1 times", Site search terms wrongly tagged Found nothing; what read clean; issues left
---

## Which area was it?
- `includes/dashboard/v2/cards/visitors.php`, `visitmap.php`, `notfound.php`, `sitesearch.php`, `seo.php`, their renderers in `assets/js/pg_dash_cards_visitors.js` and the SEO renderer in `pg_dash_cards_content.js`. Opened on a sandbox as admin, manager and a role 3 user with the Visitors right, 1,440 and 390 px, light and dark.

## What was fixed?
- Not found (404): an address asked for once read "1 times"; now "1 time" (`dashboard-v2-notfound-card.md`).
- Site search: every term from the "found nothing" list was tagged "Found nothing", though that list holds any term that found nothing once; a term found on 49 of 50 searches was tagged. Now only a term whose every search found nothing is tagged; the title says "50 searches, 1 found nothing" and "1 search" for one (`dashboard-v2-sitesearch-card.md`).
- Tests: `tests/dashboard_v2_site_cards_hunt_test.php`.

## What read clean?
- Gates: Visitor summaries, Visitor map and Site search follow the Visitors screen's access, as `visitors.php` and `view_visitor_report.php` do; Not found and SEO health are role < 3, as `view_not_found_log.php` and the add short link screen. A role 3 user with the Visitors right was not offered either on the sandbox.
- Visitor summaries: visits are `new_visitors` of the hourly rollup (a visit counted at its start hour, never twice); the change sets today up to this hour against the same hours before; an empty period sends `empty`, pages per visit guards zero.
- Visitor map: reads `pg_visitor_breakdown()` (summary days, raw rows for today), home is the site's country else the busiest, abroad against home, no map and its line when no visit has a country; the world map's quantile steps are the Sales map's (one country alone takes the top step).
- Not found: the log's own `who=visitors` read, Redirect only while nothing answers, the short link screen filled in and back to the log; paths as text with an ellipsis and the full path in the title.
- SEO health: the Pages screen's shared read; no scored page draws "–" and no bar.
- Every visitor-typed text (term, address, city) is written with `textContent`; no console error or PHP notice on the sandbox.

## What was left?
- #17121 (fixed by #17146): the greeting card's "Average SEO score" tile showed 0 with no page scored and counted other pages than the SEO health card; it now reads `pg_seo_site_score()` (`dashboard-v2-seo-tile.md`).
- #17122: the Visitor map drops Turkish districts (Gebze, Bodrum, Alanya) that match no province, and a foreign city with a province's name lands on the Turkish map.
- Not changed (as written in the card's memory): the 404 card keeps an address a short link now answers until it ages out of the 7 days, with its "Short link" state.

Related: docs/memory/ui/dashboard-v2-notfound-card.md, docs/memory/ui/dashboard-v2-sitesearch-card.md, docs/memory/workflow/bug-hunt.md
