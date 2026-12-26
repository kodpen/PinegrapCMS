---
name: llms-pages-kept
description: The page list of llms.txt kept an hour in data/cache/llms-pages.txt: what makes it again, who makes it, what the others get meanwhile, what is never kept, figures
module: ai_crawlers
---

## What is kept, and for how long?
- The pages llms.txt lists, ranked by the views of 30 days: `pg_llms_txt_pages_kept()`, in `data/cache/llms-pages.txt`, one JSON object. An hour (`PG_LLMS_TXT_KEPT_TTL`), under the rules of `sitemap.xml` (`pg_sitemap_cache_state()`): a write that raises `config.page_cache_generation` makes it old, another software version makes it no copy.
- Not kept: the site's name, the summary, the operator's text and the "Pages" heading. They are read on every request, so a change shows at once and the reader's language never enters the copy.

## Who makes it again?
- The request that takes `llms-pages.txt.lock` (`pg_page_cache_lock()`). The others get the old list. With no copy they get the pages ranked by change alone, without the views, and nobody waits.
- `X-Pinegrap-Cache`: `hit`, `stale`, `miss` (made now), `unranked`.
- The sum groups by `page_id + 0`: with the bare column both servers walked the index of the pages and took minutes on a large site.

## How long does it take?
- 50,000 pages, 6.5 M hourly rows, MariaDB / MySQL: made 0.8 / 1.3 s with `idx_date_content`, 3.1 / 2.0 s without it; kept 0.01 / 0.02 s.

Tests: `tests/llms_pages_kept_test.php`.

Related: docs/memory/visitors/sitemap-cache.md, docs/memory/visitors/ai-crawlers-llms-txt.md
