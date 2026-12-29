---
name: api-visitor-reports
description: The visitor report routes under visitors:read (traffic, top-content, visitors, search, pages, ai-visibility, vitals, page-clicks): what each reads, the window, linked false
---

## Which routes are there?
- All `GET`, scope `visitors:read`, handlers in `includes/api/resources/visitors.php`, window from `api_visitors_window($params, 400)` (from/to as datetimes, the last thirty days by default, counted in calendar days so a clock change does not move the first day; at most 400 days).
- `reports/traffic` (hourly rollup), `reports/top-content` (content rollup; records ranked among the pages with `title`, `record_id`, `form_name`, the drawing page left out, `visitors/visitor-record-rows.md`; what an owner with role 3 is given, here and in `reports/pages`: `visitors/visitor-records-named-everywhere.md`), `reports/visitors` (`pg_visitor_breakdown()`, `by=channel` included; `sort` visits, page_views, forms, orders or order_total), `reports/ai-visibility`, `reports/vitals`.
- `reports/search` (`SearchReport`): totals, every day, top `queries` and `pages` (`limit`, default 25; `sort` clicks or impressions) from `seo_search_daily` through `pg_gsc_totals()`, `pg_gsc_daily()`, `pg_gsc_top()`. `latest_day` is the last day Google has figures for; the asked window is answered as asked, later days are zeros.
- `reports/page-clicks` (`PageClicksReport`, `includes/api/resources/page_clicks.php`, CM3 #9913): the figures of the Clicks and scrolling section through `includes/fn/page_clicks.php`. Without `page_id`, `pages` (views, `half_tenth`, `top` element, `trouble` sums) up to `limit` (default 50, at most 200); with it, `page` (`reach` per tenth 0-10, `elements`, `other`, `trouble`) and 404 for no such page; `device` filters. Labels and addresses are visitors' text. 503 before the update.
- `reports/pages` (`PagesReport`): `pg_visitor_pages()` (`includes/fn/visitor_pages.php`, the Visitors overview's pages section), sorted by `clicks`, `visits` or `score`, `limit` default 50, `total` before the limit (for role 3 of the rows they are given), `summary_days`/`summary_to` of the visit figures; a record address carries `title`, `record_id`, `form_name` (null otherwise).
- `reports/pages` with `page_id`: that page's own row alone, `days` (`PageDay`: its page views a day, `pg_visitor_page_days()`) and `busiest_day`, 404 for no page (`workspace/assistant-screen-block.md`). All home pages share the root's row; asked for any of them, that row answers with the asked page's id and score (`api_reports_pages_of()`).

## What does linked false mean?
- The site is not linked to Search Console, or the `seo_search_daily` table is not there yet. `reports/search` answers 200 with zero totals and empty lists, `reports/pages` with every Google field null. Never 503: the Google side is optional, the visit side still answers.

## How does a page row look?
- `path` is `/` + `pg_visitor_page_key()`: no host, query, trailing slash or `.html`, decoded, lower-cased; `home` true for the root and every home page name. `page_id` null when no page has the name (a product or form address, a deleted page). Google fields and `seo_score` are null, not 0, when that side does not know the page.
- `ctr` is a fraction rounded to four places, `position` to two, as in `reports/search`.

## Why do the files load on demand?
- `search_console.php` and `visitor_pages.php` (which loads `seo.php`) are `require_once`d inside the handlers: the resource file is loaded for every API call and the OpenAPI build, and keeps only function definitions at top level (`api-openapi-declarations.md`).
