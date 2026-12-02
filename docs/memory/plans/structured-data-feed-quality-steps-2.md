---
name: structured-data-feed-quality-steps-2
description: Steps RF1 to RF3, IM1 and TP1 of the plan structured-data-feed-quality: the feed channel, feed pictures, full text, the share picture's size, the built-in templates' record types and sample photos
---

## RF1: what does a feed's channel gain?
- `atom:link rel="self"` with the feed's own address, `lastBuildDate` (the newest item's date), in every `?rss=true` answer (`get_page.php`).
- `Last-Modified` and `ETag` from the items written; a reader that sends them back gets 304. Never for a signed-in request.
- Form feeds (`pg_sw_form_feed_parts()` and the classic list feed share the helper): `dc:creator` per item, the name the record's JSON-LD author gives (`pg_submitted_form_author_name()`); the site as author writes none. A teaser item writes none.
- A record page's feed: title, link and description of its list page (`pg_record_list_page()`), and the record page's `<link rel="alternate">` names that list page's feed. No list page: as today. `?rss=true` on the record page keeps answering.
- Tests: `tests/form_feed_items_test.php`; memory `designer/catalog-rss-structured-data.md`.

## RF2: which pictures does a feed carry?
- Form feeds: every file field with the media role, in field order. The first stays the `<enclosure>`; each picture is also a `<media:content>` (`xmlns:media`) with `url`, `type`, `medium`, and `width` and `height` when the file row has them. Only uploads `pg_file_open_to_everyone()` opens; a typed address as `pg_sw_feed_url_enclosure_xml()` rules. A teaser carries none.
- The record's JSON-LD `image` (LD2) and `og:image` order read the same list: one pure function.
- Catalog feeds: `g:additional_image_link` for the gallery pictures, ten at most (`_pg_build_product_rss_item()` and the legacy item).
- The designer and the classic form settings let more than one file field take the media role if they refuse it today.

## RF3: full text?
- Poll 18 said yes (`workflow/decisions-made-schema-61.md`): `form_fields.rss_field` gains `content` through a migration step of the open version that leaves the stored roles as they are; the field with that role is written as `content:encoded` (`xmlns:content`), its HTML cleaned as the page prints it, addresses made absolute. No role: the feed is as today. A teaser carries none.

## IM1: which address does a share picture go out at?
- `og:image`, the Twitter card and JSON-LD `image`: a site file whose stored width is above 1,440 px is named at its 1,440 px copy (`?w=1440`, `platform/image-derivatives.md`), with that copy's width and height; any other picture at its own address as today.
- Why: a running site has no upload cap and a new one caps at 2,560 px; chat apps drop a share picture of several megabytes.
- Feeds keep the original: an enclosure's `length` is the file's size.
- One function in `includes/fn/seo.php` after `pg_og_image_from_file_row()`; test `tests/seo_share_image_access_test.php`'s neighbour.

## TP1: what do the built-in templates set?
- Every form whose records are not articles (rooms, fleet, projects, events, units) presets `'schema_type' => 'ItemPage'`; journal, blog and news forms keep theirs. New installs only.
- Sample photo addresses end in `.jpg` (the photo service accepts it): sample records then carry a picture in `og:image`, JSON-LD and the feeds. Check every reader of the sample address first (`grep -rn picsum pinegrap/includes`).
- One mechanical PR over `includes/design_templates/`; a template installed on a sandbox, one record page and one feed read.
