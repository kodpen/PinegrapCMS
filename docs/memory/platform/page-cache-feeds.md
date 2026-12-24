---
name: page-cache-feeds
description: Page cache and RSS feeds (?rss=true): which feed the file cache keeps, for how long, what is never kept, how a kept feed answers 304
module: page_cache, widgets
---

## Is a feed built again for every reader?
- Without the page cache, yes: the 304 of `pg_feed_conditional_answer()` is decided on the finished bytes.

Related: docs/memory/platform/page-cache-gate.md, docs/memory/platform/page-file-cache.md, docs/memory/designer/feed-conditional-answer.md
