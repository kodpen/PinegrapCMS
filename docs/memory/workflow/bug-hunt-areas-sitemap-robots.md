---
name: bug-hunt-areas-sitemap-robots
description: Bug hunt of sitemap.xml, robots.txt and the sitemap builder (2026-12-06, #13907): three sitemap faults fixed, what read clean
---

## Which files did the hunt read?
- `get_sitemap.xml.php`, `get_robots.txt.php`, `get_sitemap_info.php`; in `includes/fn/seo.php` the sitemap cache, `update_sitemap_and_ping()` and the `pg_sitemap_*` helpers; `pg_robots_txt_content()` and the robots readers in `includes/fn/ai_crawlers.php`; `pg_tr_sitemap_render()`, `pg_tr_indexable()` and `pg_tr_alternate_url()`; their tests.

## What did it fix?
- A page whose own canonical address names another address was listed at its own address, so the search engines got two answers for it (`visitors/sitemap-listed-pages.md`).
- A Catalog widget on the home page listed nothing: its products were missing from the sitemap of a shop whose catalog sat only there.
- No cap on the addresses: past 50,000 a search engine refuses the whole file; the comment said the pages came first for that limit, but no code held it.

## What read clean?
- Noindex, private, archived, Drafts and Recycle Bin folders: every bare page, detail page and record goes through the public folder list and the noindex column; binned folders resolve private.
- The cache: generation read before drawing, page schedule moves bump it, a cut file is a miss.
- Escaping: page names through `encode_url_path()` and `h()`, record names are ASCII slugs, the language pass decodes and escapes again.
- Sub-folder sites: `PATH` in every address, the language prefix after `PATH`, the Sitemap line in robots.txt.
- robots.txt: no noindex line (`decisions-made-product-167.md`), the Sitemap line always there, catch-all lines merged into the operator's group.

## What was left?
- Legacy branches dedupe with `in_array()` on a growing array: slow on very large catalogs, a performance clean-up, not a fault.
- A Content-Signal group opened before an operator text holding only a bare `Disallow: /` (no User-agent line): that line binds to nothing either way, so nothing changed for crawlers.
