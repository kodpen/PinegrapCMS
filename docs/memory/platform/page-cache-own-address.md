---
name: page-cache-own-address
description: Page cache, one copy per page: /About, /ABOUT and /about/ open the page but only its own address (stored name spelling) stores the copy; item pages keep one per item
module: page_cache
---

## Which address keeps a page's copy?
- Owner (2026-12-19): case variants of a page's address and a part after it that the page ignores keep opening (200, no redirect, no 404), and the file cache keeps one copy, under the page's own address. Reason: old links with another spelling must keep working, and the cache must not fill with copies of the same page.
- The own address is `pg_page_cache_page_address()`: the base (`LANGUAGE_PATH`, else `PATH`), the page name as stored (`page_stored_name` in `get_page.php`, the row the case-blind collation matched), then the rest of the address only when the page's item lookup used it. Query and language prefix stay as before.

## What happens to /About, /ABOUT, /about/?
- `pg_page_cache_store_page()` asks `pg_page_cache_store_check()` with `own_address`: a request whose address is not the own address answers `variant` and stores nothing. The page is drawn and sent as today, with the same headers, and the router misses for that spelling every time.
- Not stored under the own key either: a page drawn for `/About` may print the asked address (a send_to, a language link), which must not reach `/about`'s visitors.
- `/about/x` with an unread segment already answers 404 (`designer/unread-segment-404.md`), so it was never stored. In practice the variants that answer 200 are the case variants and the trailing slash (`/about/`).

## Which pages keep one copy per item?
- Those whose item lookup reads the segment: the answer `pg_sw_unread_segment_missing()` gives in `get_page_content()` (a widget called `pg_sw_segment_read(true)`, or a classic `catalog` / `catalog detail` page). No second rule: the same check that decides the 404.
- A record's page is kept at its canonical address alone, `?r=` included (`page-cache-record-address.md`).
- The page name still takes its stored spelling (`/Products/red-shirt` is a variant of `/products/red-shirt`); the item part is kept as asked.
- A classic form list address with pretty URLs (`PRETTY_URL_PATH`) draws its item view page, so it passes no stored name and keeps its address as asked. The home page (`/`, `/index.php`) too.

## Why not fold the key in the router?
- The router answers before any lookup and cannot know the stored spelling or whether a page reads its segment. PHP case folding does not match the collation (İ becomes i plus a combining dot), and folding `/EN/about` onto `/en/about` would turn a 404 into a cached 200.

Tests: `tests/page_cache_address_test.php`. Seen on a sandbox: `/Home-Product`, `/HOME-PRODUCT`, `/home-product/`, `/home-product` left one file; three products on a catalog detail page left three.
