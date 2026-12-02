---
name: catalog-rss-structured-data
description: RSS feeds and JSON-LD for system widget pages: _pg_ bridge functions, integration points in get_page.php/get_page_content.php, channel/entity/review rules, full text.
---

## Why do bridge functions exist?
- Legacy RSS/JSON-LD is gated by `page.page_type`; system widget pages have `page_type='standard'` and never entered it. Bridges live in `functions.php` with the `_pg_` prefix.

## Which functions exist?
- `_pg_find_system_widget_on_page($page_id, $regionType)`: finds the widget on a page (`ORDER BY id ASC`; must be deterministic).
- `_pg_catalog_group_subtree_ids($root_ids)`: subtree expansion (shared).
- `_pg_catalog_group_paths($root_id)`: `gid => "A > B > C"` (for `g:product_type`).
- `_pg_catalog_product_group_paths($root_id)`: `pid => path` (deepest/most specific path wins).
- `_pg_build_product_rss_item($product, $url, $extra)`: one `<item>`; `$extra`: `sale_price_cents`, `product_type`.
- `_pg_build_catalog_listing_rss_parts()` / `_pg_build_catalog_item_rss_parts()`: channel parts.
- `_pg_build_product_jsonld()` / `_pg_build_catalog_listing_jsonld()`: Product / ItemList JSON-LD; what a product page writes (gallery, category, priceValidUntil, breadcrumb): [[product-page-jsonld]].
- What a list page's ItemList names (the products or records its widget shows): [[list-page-itemlist-jsonld]].

## Where is it integrated?
- `get_page.php`: the `elseif` chain in the `rss=true` branch.
- `get_page_content.php`: the `$rss_feeds` array + the `</head>` JSON-LD splice.

## What rules apply?
- Channel `title`/`link`/`description` reflect the ACTIVE group, not the host page. Priority: group `title` → `short_description` → `name` → page.
- The RSS `<link>` href in `<head>` must carry the drill segment (`/a/Office_Supplies?rss=true`).
- Descriptions are stored entity-encoded in the DB: `html_entity_decode()` THEN `h()`, else `y&amp;uuml;ksek` appears.
- Legacy's fabricated `review`/`aggregateRating` JSON-LD block was deliberately NOT ported (no fake ratings). Real ratings: `_pg_build_product_jsonld()` adds `aggregateRating` only where the page's comments widget shows the product's starred reviews ([[comments-widget-product-page]]).
- The `STRUTURED_DATA` constant is misspelled (no C); it is consistent across the codebase, do not "fix" it.

## What does every feed's channel carry?
- Under the Structured data switch (`pg_feed_structured_data_on()`), every `?rss=true` answer of `get_page.php` writes `atom:link rel="self"` (the channel link plus `rss=true`, `pg_feed_self_url()`) and `lastBuildDate` (the newest item `pubDate` not after now, `pg_feed_newest_date()`; none without dated items). Namespaces: `pg_feed_namespaces_xml()`. A translated feed's self link is rewritten like its `<link>` (`pg_tr_rss_localize()`).
- A signed-out GET answered 200 gets `ETag` (md5 of the bytes) and `Last-Modified` (the build date); a matching `If-None-Match`, else `If-Modified-Since`, gets 304 (`pg_feed_conditional_answer()`, just before `echo`). Never for a signed-in request: a viewer filter may show only them records.
- Form feeds (designed and classic list) write `dc:creator` per item: the BlogPosting author (`pg_feed_item_author()` → `pg_submitted_form_author_name()`); none when the form names the site, none for a teaser.
- A record page's feed (`form_item_view`) takes title, link and description of its list page (`pg_sw_form_feed_list_channel()` → `pg_record_list_page()`); its items, guids and self link stay its own, and its `<link rel="alternate">` names the list page's feed. No list page: as before. Added by PR #12839 (RF1 of plan structured-data-feed-quality).

## What does a page with several lists announce?
- A feed per list: [[page-list-feeds]].

## Which pictures does a feed carry?
- Every media field of a form record (enclosure plus Media RSS) and a product's gallery (`g:additional_image_link`): [[feed-pictures]].

## Does a feed item carry the record's full text?
- By the RSS role "Content" (`rss_field = 'content'`): `<content:encoded>`, [[feed-full-text]] (PR #12931).
