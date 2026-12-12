---
name: not-found-log-slash-variants
description: 404 log and a trailing or doubled slash: slash variants of live addresses stay out; an old address under a live page is recorded when no item has its name (#15094)
module: not_found_log
---

## Which slash variants stay out of the 404 log?
- The slash variant of a live address (`/blog/post/` while `/blog/post` answers; `/cart/`; `/handbook.pdf/` of a file): the stored form drops the `/`, and a short link under it would take the live address over or could not be saved.
- When the name differs from the address as asked: a page or file that has the name skips it (`pg_not_found_log_asks_named()` says when `pg_not_found_log_page_named()` runs).

## When is an address with a slash under a live page recorded?
- Under a live page (`/blog/post/`, a WordPress permalink) it is recorded only when the page's item lookup finds no item of that name (`pg_not_found_log_item_named()`, asked by `pg_not_found_log_asks_item()` and only once the decision without it would record). Architect (2026-12-12): no second rule, the lookup that decides whether `/blog/post` answers. Symptom before (#15094): no old WordPress address under a page `blog` reached the log.

## Which page types have an item lookup?
- Lookup per page type (`pg_not_found_log_item_lookup()`): a classic form list view only (its form's record by address name or an earlier name, or with pretty URLs off a page of the full name). Pages built in the visual editor (widgets read the segment while drawn) and catalog pages have none: their slash variants stay out.

Tests: `tests/not_found_log_test.php`. The rest of the log: `not-found-log.md`.
