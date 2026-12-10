---
name: visit-without-page
description: A visit that showed no page (404, redirect, closed page) keeps an empty landing_page_name; it is no home page entrance and stays out of the landing page lists (#14789)
module: visitor_pages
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

## What is still open?
- Whether such visits count in the Visits tile at all is a product question for the owner, named in PR #14789; the tile still counts them.

## Why?
- Symptom (issue #14755, fixed by PR #14789): on a live site the home page had 898 visits against 664 page views in 7 days; 459 visits had no landing page and 0 views, all folded into the home page.
