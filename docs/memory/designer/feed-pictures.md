---
name: feed-pictures
description: Feed pictures (2026.11.0): every media field of a record as enclosure plus Media RSS, the product gallery as g:additional_image_link, one media field list
module: widgets
---

## Which pictures does a form feed item carry?
- Every field with the media role (`rss_field = 'media'`), in field order (`sort_order`, then id): `pg_sw_feed_media_field_ids()` → `pg_record_media_field_ids()` (pure, `includes/fn/seo.php`).
- `pg_sw_feed_record_pictures()` reads them: an upload only when `pg_file_open_to_everyone()` opens it, with its size, type and, when the file row has both, `image_width`/`image_height` (`SELECT *`); a typed address by `pg_sw_feed_url_picture()` (length 0, type from the extension, else none).
- `pg_sw_feed_pictures_xml()` (pure): the first sound or video is the `<enclosure>`, else the first file (RSS allows one, [[feed-sound-before-picture]]); under the Structured data switch each picture is also a `<media:content url type medium [width height]>`, medium from the type (`pg_feed_media_medium()`: image, video, audio, else document). `pg_feed_namespaces_xml()` then declares `xmlns:media`.
- Switch off: the enclosure alone, as before. A teaser carries none (`form-feed-detail-access.md`).
- Both form feeds (designed `pg_sw_form_feed_parts()`, classic list in `get_page.php`) call the same three helpers; the old-MySQL classic builder writes no media, as before.

## What reads the same list?
- `pg_record_share_image_sources()`: the chosen share image field, then every media field in field order; a media field chosen as share image field comes first, read once by the media rule. og:image and the record's JSON-LD `image` are the first picture it resolves.

## Which pictures does a catalog feed item carry?
- `g:image_link` as before, then under the switch `g:additional_image_link` for the gallery, ten at most, never the picture itself, each address once (`_pg_product_rss_additional_images_xml()`, pure).
- The gallery: `_pg_product_rss_galleries()`, `products_images_xref` through `pg_product_more_images()` in the shop's order (as the product page, its JSON-LD and `includes/fn/product_feeds.php` give it), then only the files every visitor opens, no placeholder tile (`pg_product_pictures_given()`), one read per feed. Read by the list and item widget feeds and the classic catalog feed.

## Can several fields hold the media role?
- Yes. Title, description and category stay one per form (a later field's role is cleared on save, the designer moves it with a toast); media may sit on every picture field: `pg_cf_rss_role_single()` in `_pg_cf_controls()`, its twin `_cfRoleSingle()` in the designer, whose Fields summary lists every media field. The classic field screen never refused it.

## Where are the tests?
- `tests/form_feed_items_test.php`, `tests/catalog_feed_images_test.php`, `tests/record_share_image_field_test.php`, `tests/custom_form_role_test.php`, `tests/seo_share_image_access_test.php`.
- Added by RF2 of plan structured-data-feed-quality.
