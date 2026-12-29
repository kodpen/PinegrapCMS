---
name: page-cache-feeds
description: Page cache and RSS feeds (?rss=true): a public feed is kept like a page and answers 200 and 304 without being built; which feed, for how long, what is never kept, why get_page.php reads it
module: page_cache, widgets
---

## Is a feed built again for every reader?
- With the page cache on (`PAGE_CACHE_TTL`), no: the finished feed is kept in the page cache's own folders, for its lifetime, under its generation number and until midnight at most. `ETag`, `Last-Modified` and 304 come from the kept bytes, so they are those of the built feed.
- With it off, yes, a 304 too, and nothing is written: the tag is made from the finished feed, and no single stamp says that a list is unchanged (a date in a filter, a price, a folder's access).
- Before #19996 every answer built the feed. Sandbox, queries and time of a 200 or a 304: podcast with 300 episodes 246 and 70 ms, now 25 and 12 ms; list of 5,000 records 164 and 26 ms, now 22 and 11 ms; classic catalog of 3,000 products 12,090 and 2.5 s, now 24 and 0.05 s.

## How old can a kept feed be?
- Never older than the lifetime, counted from the start of the request that built it: no stale copy is sent while another request builds, unlike a page.
- What a signed-in user, the API or the general job saves is in it at once, by the generation (`page-cache-invalidation.md`). A planned record's minute too (`record-live-time.md`). An event's end, a stock count: within the lifetime.

## Which address is kept?
- `?rss=true` alone, or `?list=<widget id>&rss=true` of a list the page carries, exactly so (`pg_page_cache_feed()`), at the page's name in its stored spelling. A part after the name only when it is a product group's address letter for letter: a designed catalog answers a made-up part with its whole feed.
- Not kept, built as before: another query (a list's own filter), a record's name before `?rss=true`, a product's own feed, an answer that is no 200, a feed without an item, one over 16 MB (a page: 2 MB).

## Which feed is never kept?
- The gate's reader rules hold (`page-cache-gate.md`): signed in, a personal session, `pg_nc`, maintenance, a page not public.
- A teaser feed (its detail page is not public) and one whose list compares with the viewer: their builders call `pg_page_cache_personal()`. A new feed builder that asks who reads must do the same.
- Another language is another address, so a copy of its own.

## Why does get_page.php read it and not the router?
- A page answered by the router is counted by its script; a feed has none. `pg_page_cache_feed_read()` therefore runs after the visit is counted and the access rules are asked; the router only names the key (`state` `miss`). Crawlers store too: no feed builder asks `IS_BOT`.
- `X-Pinegrap-Cache: hit` marks a kept feed; `Cache-Control` stays `private, no-cache`, so no CDN keeps one.

Tests: `tests/page_cache_feed_test.php`. Related: docs/memory/platform/page-file-cache.md, docs/memory/designer/feed-conditional-answer.md
