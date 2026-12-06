---
name: bug-hunt-areas-structured-data-feed-quality
description: Bug hunt of the ?rss=true feeds after plan structured-data-feed-quality (2026-12-03): three faults fixed, what read clean, what is left
module: widgets
---

## What was the area?
- The feeds as RF1–RF4 and IM1 left them: the channel's self link, build date, validators and 304 (`pg_feed_*` in `includes/fn/widgets.php`), authors, Media RSS and full text of form feeds, the product gallery in catalog feeds (`includes/fn/widgets_catalog.php`), a page's several list feeds (`pg_sw_page_list_feeds()`, `?list=` in `get_page.php`, the `<link rel="alternate">` lines of `get_page_content.php`), the share picture's 1,440 px copy.
- The JSON-LD had its own hunt: `bug-hunt-areas-structured-data.md`.

## What did it fix? ("[iş] Bug hunt — structured-data-feed-quality", #13091)
- A feed reader behind Apache's compression never got 304: mod_deflate sends the tag as `"…-gzip"` and the reader sends that back. `pg_feed_not_modified()` matches it as the bare tag (`-gzip`, `-br`, `-deflate`).
- A reader sending only `If-Modified-Since` got 304 after a record was edited, removed or published under an older date (the newest item date had not moved). The date alone no longer answers 304; the ETag decides.
- A record page announced its list page's `?rss=true` even when that page's first feed is another list (a home page listing news first: the events record page announced the news). It now names `?list=<widget id>&rss=true`, or its own feed when that list is not fed (`pg_sw_record_list_feed_query()`).

## What was read clean?
- The channel extras and namespaces, `lastBuildDate` skipping future dates, the self link of a record page's and a `?list=` feed, the ETag taken after the language pass.
- Media RSS: field order, only uploads every visitor opens, typed addresses by extension, teasers without media, author or full text.
- Full text: CDATA split, `{path}` and relative addresses made absolute, one Content role per form.
- `g:additional_image_link`: ten at most, never the main picture, public files only, in both catalog feeds.
- Several lists: the first entry matches what `?rss=true` answers, page order, drill segment, filter query, names; an unknown `?list=` answers as before.
- The share copy: only measured raster site files wider than 1,440 px, not attachments, 1,440 is a derivative width.

## What is left as it is?
- `list` is not a reserved address parameter: a list URL filter named `list` would also be read as `?list=` by a feed address. Rare; reserving it changes running sites' filters.
- A product without its own or its group's picture writes `g:additional_image_link` but no `g:image_link`.
- A page whose first `form_list_view` widget's form has no RSS field skips to the next widget type, not the next widget: such a page may announce no feed while `?list=` answers (as before RF4).

Tests: `tests/form_feed_items_test.php`, `tests/list_feeds_test.php`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/feed-conditional-answer.md, docs/memory/designer/page-list-feeds.md
