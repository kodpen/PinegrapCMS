---
name: bug-hunt-areas-visitor-statistics
description: The bug hunt of visitor statistics (2026-12-01): recording a visit, sessions and sources, the Visitors screens, their date ranges, totals and charts; the three faults fixed and what was read clean
---

## What was hunted?
- Given on 2026-12-01. Recording a visit: `init_tracking()`, `update_visitor_page_data()`, `pg_record_visitor_page_view()` (`includes/fn/seo.php`), `get_page.php`, `page_view.php`.
- The Visitors overview: `visitors.php` and `includes/visitors/` (shell, traffic, sources, conversions, content, places, alerts, pages); `includes/fn/visitor_periods.php`, `includes/fn/visitor_figures.php`.
- The API's `GET /reports/traffic`, `/reports/top-content`, `/reports/visitors`, and the dashboard's Visitor summaries card.
- Earlier hunts had read the retention (`bug-hunt-areas-13.md`) and the click and scroll map (`bug-hunt-areas-click-scroll-map.md`); those were left alone.

## What did it fix?
- The PR "Bug hunt — visitor statistics", three faults, each with its test:
- A crawler's page view on a drawn page was added to `visitor_stats_hourly` and `visitor_content_hourly`, though it opens no visitor row: the Traffic line's and the Content lists' page views ran above the visits' own. `update_visitor_page_data()` now returns first for `pg_request_is_automated()`, as the beacon already did (`tests/panel_preview_not_a_visit_test.php`).
- The dashboard's Visitor summaries card, for 7 and 30 days, set the days up to now against whole earlier days: every morning read as a fall. The earlier period's last day now stops at this hour (`pg_dashboard_v2_visitor_series()`; `tests/dashboard_v2_grid_test.php`).
- Places and Devices: "A place is known for N of M visits" added up only the 11 country rows read, so a site with visits from many countries showed far too few known. Now every visit but those without a country, from a 300-deep read (`visitors/visitors-places.md`; `tests/visitors_places_test.php`).

## Which issues did it open?
- None.

## What was read clean?
- The period presets and custom range, the earlier period cut at the same time when the period ends today, the month against the same days of the month before, buckets and grains (weeks from Monday), the query string that keeps a period, the calendar fields' date order.
- The day split between the daily summary and the raw rows, the days moved to the rows for a dimension added later, the merged top lists read deeper with both sources.
- The tiles' change against the earlier period (no earlier figure, no change), the hour cut of a line ending now, the tooltip notes, the conversions chart buckets, the alerts' windows, the content window by hour.

## What is no fault?
- A cookie-less client within 30 minutes on one IP, tracking and affiliate code is joined to the open visit on purpose (crawlers counted as thousands of visits before).
- The dashboard's "visits" figure sets today so far beside the whole of yesterday under that name.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/visitors/visitors-places.md, docs/memory/visitors/page-view-beacon.md
