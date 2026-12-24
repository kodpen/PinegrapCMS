---
name: short-link-once-timed-hunt
description: Bug hunt of one-time and timed short links (2026-12-17): a file kept a week by caches past the link's close, a prefetch spending a one-time link, bots counted as visits; what read clean
module: short_link_redirects
---

## Which area was hunted?
- `router_short_link_gate()` in `router.php`, `pg_short_link_gone()`, `short_link_gone.php`, the counting of `use_count` / `last_used_at` / `used_at`, `pg_short_link_state()`, the pattern path `pg_short_link_not_found()`, the Site API short-link routes' `mode`, `duration`, `renew`, `expires_at`, `used_at`.

## What did it fix?
- A public file shown at a one-time or timed link's address (answer "Show the destination") was sent by `get_file.php` with `Cache-Control: public` for a week, replacing the gate's `no-store`: a CDN or the browser kept answering the address after the link was used or expired. The gate now defines `PG_SHORT_LINK_CLOSES`; `get_file.php` then sends `private, no-store`, also on the object-storage 302.
- A browser fetching a one-time link ahead of a click (`Sec-Purpose: prefetch`, `Purpose: prefetch`, `X-Moz: prefetch`, `X-Purpose: preview`) spent it, since its user agent reads human. Such a request now gets 503 with `Retry-After: 0` and spends nothing; a browser drops a non-2xx prefetch and the click asks again.
- Since #19846 the visit is counted and the link spent only once the destination lets the visitor in (`short-link-closed-destination.md`).
- A timed link's and a pattern's visit count rose for crawlers, link previews, HEAD and prefetches. Only a person's GET is counted now, as a one-time link always was.
- `pg_short_link_closes()` and `pg_short_link_visit_kind()` (`includes/fn/short_link_redirects.php`). Tests: `tests/short_link_once_timed_test.php`.

## What read clean?
- Two requests at once on a one-time link: one conditional `UPDATE … AND used_at = 0`, the loser is sent to the gone page.
- Expiry: Unix stamps everywhere; the router, `pg_short_link_state()` and the pattern query all close at `expires_at <= now`.
- The 302 to `short_link_gone.php` carries `no-store`; `?r=` is never echoed, only `used` picks the text.
- A page destination is never stored in the page cache under a short address (`router_page_cache_store_here()` is not called for it); at a closing link's address no shared cache keeps it either (`pg_page_cache_personal('short_link')`, #19846).
- A closing link with 301 answers 302 (`pg_short_link_status()`); a URL destination too.
- A used one-time link reads `used`, an expired one `expired`, on the screens and in the API (`pg_short_link_state()`).
- API: a one-time link takes no name and cannot be given one later, so it can never become a `*` pattern; `renew` only on a timed link.

## What was left open?
- A mail security scanner that opens links with a browser's user agent still spends a one-time link; telling it from a person needs a confirm step, a product decision.

Related: docs/memory/platform/short-link-redirects.md, docs/memory/platform/short-link-gone-destination.md
