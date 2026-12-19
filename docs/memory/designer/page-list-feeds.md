---
name: page-list-feeds
description: A designed page with several public lists announces one feed per list; the first at ?rss=true, the others at ?list=<widget id>&rss=true, answered by get_page.php
---

## Which lists get a feed?
- One per public list (poll 19, `workflow/decisions-made-product-138.md`): `pg_sw_page_list_feeds()` takes every form list (`pg_sw_form_widget_public()`, a form with an RSS field) and catalog list, in page order; a catalog list only while E-commerce is on (it draws nothing otherwise, `pg_sw_feature_off()`; bug hunt in `rss-feeds-hunt.md`); `pg_sw_list_feed_links()` writes the `<link rel="alternate">` lines.
- The list `?rss=true` answers from (a form list before a catalog list, of form lists the first by type) comes first and keeps that address; each other list follows in page order at the page's address with `list=<widget id>&rss=true` (a catalog list keeps its drill segment, a form list the URL filter query).

## How is each feed named and answered?
- With several, each line is titled "<host> - <list name>": the form's `form_name` (else its page title or name), or the active group's feed title (`_pg_catalog_group_channel()`); a further form list's channel takes that name too.
- `get_page.php` answers `?list=` before the form feed: `pg_sw_list_feed_pick()`, then `pg_sw_form_feed_parts()` or `_pg_build_catalog_listing_rss_parts()`; its self link carries `list=`. No `list`, or an id the page does not carry: the answer as before.
- A page with one list, a record page and a product page announce what they did.
- A page whose `?rss=true` answers none of its lists (its first form list is not public, no catalog list) announces each public list at `?list=<widget id>&rss=true`; its `?rss=true` is unchanged. Bug hunt #15044.
- Each address is announced once, before the head's first `</head>` (`pg_feed_alternate_links_html()`).

## Which feed does a record page announce?
- Its list page's feed of its own records (`pg_sw_record_list_feed_query()`): `?rss=true` when that page's first feed is the list linking to the record page, else `?list=<widget id>&rss=true`. A list page whose lists linking here are all unfed (not public, no RSS field) counts as no list page: the record page announces its own feed. A classic list page: `?rss=true`.
- Why: before bug hunt #13091 the events record page of a home page listing news first announced the home feed, the news. Added by RF4 of plan structured-data-feed-quality.

Related: docs/memory/designer/catalog-rss-structured-data.md, docs/memory/workflow/decisions-made-product-138.md
