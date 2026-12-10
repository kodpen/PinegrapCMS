---
name: visit-without-page
description: A visit that showed no page (404, redirect, closed page) keeps an empty landing_page_name; not a home page entrance (#14789); the Visits tile says how many (#14805)
module: visitor_pages, visitor_figures
---

## What is a visit without a page?
- `get_page.php` calls `init_tracking()` before it resolves the address, so the visitors row opens with an empty `landing_page_name` and `page_views = 0`. The name and first view are written by `update_visitor_page_data()` only once a page is drawn.
- A request that ends first ("Page cannot be found.", a redirect, a page the visitor may not open) leaves the row with `''`. The site root records the home page's own name, never `''`.

## How is it counted now?
- Never as the home page. The home aliases are `/`, `index.php`, legacy `example.com/` and every `page_home = 'yes'` name; `''` is none of them.
- Content › Landing pages: `pg_visitors_content_fold_landing()` leaves a row with an empty name out.
- Pages and Google: `pg_visitor_page_key('')` is `PG_VISITOR_PAGE_KEY_NONE` (`'?'`, no address can give it) and `pg_visitor_pages_join()` skips that key. An address whose path is empty (a Google root URL) is still the root `''`.
- Landing page alerts: `pg_visitors_alerts_fold()` skips an empty value.
- `pg_home_page_group_expression()` groups `''` as NULL, apart from the home page.
- The content rollup backfill (`includes/fn/seo.php`) skips rows with an empty name.
- No "No page shown" row is drawn: the visits are left out of the lists, so a page can no longer have more visits than views.

## How does the Visits tile show them?
- The tile counts every visit (owner, `decisions-made-product-200.md`); a quiet line under the figure says "N of them saw no page" when N > 0 (PR #14805): the Visitors screen's Traffic tile and the dashboard's Visitor summaries card.
- `pg_visitor_no_page_visits($from, $to)` (`includes/fn/visitor_figures.php`) splits the window as `pg_visitor_totals()` does: summary days sum the `landing_page_name` dimension's `''` row (`is_rest = 0`), raw days count rows with `landing_page_name = ''`; a summary day without that dimension is read from the rows. Pure parts: `pg_visitor_no_page_sql()`, `pg_visitor_no_page_line()` (`tests/visitor_no_page_test.php`).
- The dashboard card counts from its first day up to now; its figure tile carries the line as `detail` (`pgDash.tiles()`).
- A summary day keeps the top 100 values: a day whose `''` fell outside them counts 0 such visits.

## Why?
- Symptom (issue #14755, fixed by PR #14789): on a live site the home page had 898 visits against 664 page views in 7 days; 459 visits had no landing page and 0 views, all folded into the home page.
