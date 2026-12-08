---
name: bug-hunt-areas-page-cache
description: The bug hunt of the built-in page cache (2026-12-08): the gate, invalidation, background writers, router serving, purge and sweep; four faults fixed, what was read clean
module: page_cache
---

## Which area was hunted?
- The anonymous page cache of 2026.11.0: `includes/fn/page_cache.php` (gate, headers, marker, file cache, lookup, store, beacon, dirty rules, purge, sweep), its callers in `router.php`, `get_page.php`, `init.php`, `includes/panel/actions.php`, `includes/workspace/changes.php`, `job.php`, the Features save and `pg_purge_caches()`; `tests/page_cache_test.php`, `tests/page_cache_background_writers_test.php`.
- The cookie consent and maintenance hunts had read the consent bypass and the maintenance reason; not read again.

## What did the hunt fix?
- A public `api.php` row (`eo_tax_totals`, asked on every address change of the express order) raised the generation for any visitor and emptied the whole cache. `pg_page_cache_panel_dirties()` skips every `public` row.
- A crawler's draw of a page under a running experiment went out `public, s-maxage`: a CDN kept the live page for everyone and the variants stopped. `pg_page_cache_shared_private()`; `get_page.php` passes `page_id`.
- The assistants' Workspace writers outside `changes.php` (comment publish, hide, reply; a form page taken back) were in no list, so stored pages kept the old state up to twice the TTL. The test reads every `ws_change_write_*` in `includes/workspace/`.
- `job.php` published scheduled comments without marking the cache.

## Which issues did it open?
- None.

## What was read clean?
- Gate order and reasons, the anonymous session list, token strip, Set-Cookie names, marker set and clear at header time, the header callback list, dropping a session this request started.
- Router: serve check (host, cookies, auth, mobile, maintenance end), key (scheme, proxy word, host, path with language prefix, version), stale lock and takeover, audience stub and variant follow, store only on the two page paths.
- Store: bot and automated refused, size bounds, kept headers, temp file and rename; generation bump only below 400; purge sets the folder aside; sweep keeps the current generation's young copies.
- Request rule: signed-in or API-client writes, the excluded scripts, `/batch`; MCP 2xx non-dry-run; announce prefixes; panel sub-action lists.
- Renderers that read cookies (`pg_kb_vote`, `pg_ret`, remember me, colour scheme) are script-driven, behind the token or handled by the audience rule.

## What was met and left?
- A bypass answer relies on PHP's `nocache` session limiter for `no-store`; a host that sets `session.cache_limiter` otherwise sends none. Not changed.

Related: docs/memory/platform/page-cache-gate.md, docs/memory/platform/page-cache-invalidation.md, docs/memory/workflow/bug-hunt.md
