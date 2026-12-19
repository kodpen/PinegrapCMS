---
name: rss-feeds-hunt
description: Bug hunt of the site's RSS feeds (2026-12-19): a catalog list feed with the shop off, a product page feed link escaped twice; what read clean, what was left
module: widgets
---

## What was the area?
- The `?rss=true` answer of `get_page.php` (classic form list, catalog and order form pages; designed form lists, record pages, catalog lists and product pages; `?list=<widget id>`), the catalog feed builders in `includes/fn/widgets_catalog.php`, the feed helpers in `includes/fn/widgets.php` and `pg_tr_rss_localize()`.
- Earlier hunts of the same code: `platform/structured-data-feeds-hunt.md` (#15044), `ui/site-calendar-view-hunt.md` (calendar feed).

## What was fixed? ("[iş] Bug hunt — site RSS feeds")
- A designed page's catalog list draws nothing while E-commerce is off (Site Settings > Features), but the page still announced its feed and `?rss=true` or `?list=<id>&rss=true` listed every product with its price. A catalog list now has no feed with the shop off: `pg_sw_list_feed_candidates()` skips it (`pg_sw_feature_off()`), `get_page.php` skips its branch and `get_page_content.php` announces none. A product widget beside it still feeds its product.
- A product page's feed (`catalog_item_view`) wrote the address segment escaped for XML into its link, and the item builder escaped it again: asked under an address with "&" the item's link and guid read `&amp;amp;`. Both catalog feeds now build their link with `_pg_catalog_feed_page_link()`, the segment percent-encoded like the page name.
- Seen on a sandbox (MariaDB, starter install, a designed catalog list page and product page): before, shop off gave 200 with 27 products and an alternate link, and `/product/a%26b?rss=true` an item link `a&amp;amp;b`; after, 404 with no link, and `a%26b`. Both answers parse with `simplexml_load_string()`.
- Tests: `tests/rss_feeds_hunt_test.php`; `tests/list_feeds_test.php` passes the shop switch to the candidates.

## What was read and found clean?
- Access: every branch answers only for a public page; a members-only or viewer-filtered form widget has no feed (`pg_sw_form_widget_public()`); the teaser rule drops description, media, author and full text in both form feeds; `?list=` takes only a plain number naming a list of the page (`pg_sw_list_feed_pick()`); disabled products and groups stay out; an archived or binned feed page answers 410.
- XML: a form item with `&nbsp;`, `<b>`, `]]>`, control bytes and quotes in title, link, category, author, enclosure and full text parses with `simplexml_load_string()` after `pg_feed_xml_clean()`.
- Dates: `date('r')` in the site's zone, `lastBuildDate` in GMT; 304 only by If-None-Match; a signed-in reader gets no validators.
- Language: `pg_tr_rss_localize()` rewrites `<link>`, the self link and permalink guids only, never an enclosure or a not-permalink guid.
- WAF: feed readers are known agents; a feed cannot be excluded by its query (`waf.php`). The page cache never stores a feed (`rendered_html_page` false).

## What was left?
- A catalog list's items carry the full description and price even when its product detail page is in a members-only folder: no teaser rule exists for products (product choice).
- A form list's feed lists the newest 50 complete records whatever the list's own order, limit and offset (product choice).
- A product page feed asked under another spelling of the address (`/product/Chair`, `/product/chair`) names its item by that address, so the guid follows the address asked for.

Related: docs/memory/designer/catalog-rss-structured-data.md, docs/memory/designer/page-list-feeds.md, docs/memory/platform/structured-data-feeds-hunt.md, docs/memory/workflow/bug-hunt.md
