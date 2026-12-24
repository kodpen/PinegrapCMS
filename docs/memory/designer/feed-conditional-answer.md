---
name: feed-conditional-answer
description: A ?rss=true answer's ETag, Last-Modified and 304: only a matching If-None-Match (compressed tag too) answers 304, never If-Modified-Since alone, never for a signed-in reader
module: widgets
---

## Which validators does a feed send?
- A signed-out GET or HEAD answered 200, under the Structured data switch: `ETag` (md5 of the bytes after the language pass) and `Last-Modified` (the newest item date, as `lastBuildDate`), with `Cache-Control: private, no-cache`. `pg_feed_conditional_answer()`, just before `echo` in `get_page.php`.
- Never for a signed-in request: a viewer filter may show only them records.

## When is the answer 304?
- Only when `If-None-Match` names the tag (weak or not, in a list, or `*`): `pg_feed_not_modified()`.
- A server that compresses the answer adds its coding to the tag it sends (Apache mod_deflate `"…-gzip"`, mod_brotli `"…-br"`) and the reader sends that back: it matches as the bare tag. Before bug hunt #13091 such a reader never got 304.
- `If-Modified-Since` alone never answers 304 (bug hunt #13091): the newest item date does not move when an item is edited or removed or a record is published under an older date, so a reader sending only the date kept the old feed.

## Does a 304 build the feed?
- With the page cache off, yes: the tag is made from the finished bytes. With it on, a public feed is read from its kept copy, tag and 304 included (`platform/page-cache-feeds.md`).

## Where are the tests?
- `tests/form_feed_items_test.php` (`test_feed_not_modified*`). Added by RF1 of plan structured-data-feed-quality (PR #12839).

Related: docs/memory/designer/catalog-rss-structured-data.md
