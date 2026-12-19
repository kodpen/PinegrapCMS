---
name: visitors-pages
description: The pages section of visitors.php and the visitor_pages module: Google figures joined per page to visits, views, forms, orders and SEO score on pg_visitor_page_key()
module: visitor_pages
---

## What does the section show?
- `includes/visitors/pages.php`, `pg_visitors_section_pages()`, anchor `#pages`, heading "Pages and Google".
- One table, 25 rows: page (linked to the site address; a record by its title with its form's name under it, `visitor-record-rows.md`), impressions, clicks, click rate, average position, visits (as landing page), page views, forms, orders (only with `ECOMMERCE`), SEO score in its band colour (`pg_seo_score_color()`), linked to `edit_page.php?id=…`, the screen with the page's SEO panel; a record's row shows the record's own score, linked to Edit Submitted Form (`seo-record-screens.md`).
- Sort switch above the table: clicks (only when linked), visits or SEO score (`pg_visitor_pages_sort()` takes any other column as visits), as links carrying `pages_sort` with the period (`pg_visitor_period_query()`), anchor `#pages`. A row without the figure sorts last.
- Rows one side alone knows stay in: a Google-only address shows 0 visits, a page Google never showed shows dashes in the Google columns (not 0).

## Where does the join live?
- `includes/fn/visitor_pages.php` (loaded by its callers, not by `functions.php`; it loads `search_console.php` and `seo.php`): `pg_visitor_page_key()`, `pg_visitor_pages_join()` (pure), `pg_visitor_pages_sort()`, `pg_visitor_pages_window()`, `pg_visitor_pages($from, $to, $google)`. Callers: the section and `GET /reports/pages` (`api/api-visitor-reports.md`). The section keeps only the drawing and its sort switch.

## How is a page matched?
- `pg_visitor_page_key($address, $home_names)`: path without scheme, host, query, fragment, slashes at either end or `.html`, `rawurldecode()`d and `mb_strtolower()`ed; an empty path, `index.php`, `example.com` and every `page_home = 'yes'` name are `''` (the home page); an empty stored name is `PG_VISITOR_PAGE_KEY_NONE` and has no row (`visit-without-page.md`).
- A Google address goes through `pg_visitor_pages_google_path()` first: `pg_gsc_page_label()` against the site address of the address's own scheme, so a domain property's http and https rows of the site's host are one page; another host keeps its host.
- Landing names, content rollup `page_name` (pretty paths included) and page records go through the same function. Two Google addresses of one key (with and without the slash) add up; the position is weighted by impressions.

## Which window?
- Linked with figures: the Google window (the period's length ending on `pg_gsc_latest_day()` when that is earlier, starting no earlier than `pg_gsc_oldest_day()`; `pg_visitor_pages_window_of()` is the pure part), and the visits and views read for the same days, so clicks and visits are comparable. The note under the table names the dates.
- Not linked, or no Google figures yet: the overview period, the Google columns left out, a note with a link to `search_console.php`.
- Linked, but the period ends before `pg_gsc_oldest_day()`: window `google => false`; drawn as not linked, note "Google has no figures for …", no setup link (#16807).

## Where do the figures come from?
- Google: `pg_gsc_top('page', …, 1000)`. Visits, forms, orders: `pg_visitor_breakdown('landing_page_name', …, 1000)`. Page views: `visitor_content_hourly` summed by `page_name` (read per name and item, so a record address finds its record); a product or form row counts on the page name it recorded.
- Scores: `page` rows whose name is a key (keys with a slash are not page names), plus the home pages; `pg_seo_row_scored()` decides whether a score is shown.

## How is it tested?
- `tests/visitors_pages_test.php`: the key on Google addresses, pretty paths, the root and its aliases, encoded Turkish letters; the join with rows one side knows; the sort; escaping and dropped columns.
