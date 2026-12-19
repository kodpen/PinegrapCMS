---
name: page-cache-hunt
description: Bug hunt of the anonymous page cache (2026-12-19, #16675): the writers that left stored pages old, the disk floor, what read clean and what was left open
module: page_cache
---

## What did the hunt fix?
- A page saved outside a signed-in panel request stayed old in the file cache for up to twice the lifetime: a release bundle the general job published at its time, and a page change an assistant proposed, applied or taken back from a Workspace answer (`ws_ai_design_apply`, `ws_ai_design_revert`: api.php, file `workspace.php`, matches no dirty rule). `pg_designer_save_page()` now marks the cache after its dry-run return.
- The same Workspace path writing a shared component (`pg_design_ai_write_component()`) marks it too.
- `pg_page_bundle_job_run()` marks it for every due bundle it tries (drafts moved live, replaced pages to the Recycle Bin are no designer saves) and when it finishes a dead publish.
- The daily `unpublish_events()` of `job.php` marks it when it takes an old event off.
- Disk: every address that draws a page 200 is a copy of its own (`/About` beside `/about` by the case-blind collation; any segment after a designed page's name, `/about/x`), so copies grew with the addresses asked until the sweep removed them by age. `pg_page_cache_store_check()` now answers `disk` when the copy would leave less than `PG_PAGE_CACHE_MIN_FREE_BYTES` (256 MB) free on the disk of `data/`; unknown free space stores as before.

## What read clean?
- The gate's order and reasons, the session allow-list, the marker cookie, Set-Cookie stripping, the token strip; personal renderers (checkout, wishlist, data view, audience, language redirect, PHP regions, member prices) call `pg_page_cache_personal()`.
- Router serving: host, Authorization, cookies, maintenance end time, language switch; security headers are sent by the router before a hit (`waf_send_security_headers()`), CSP and HSTS are kept with the copy; no CSP nonce exists to be replayed.
- Key (scheme, proxy https, host, path, version), atomic temp+rename writes, the stale lock, HEAD without a body, `s-maxage` of the remaining life, experiment and audience copies.
- Writers: experiments (`experiments_sheet.php`), page schedule, imports, translations, bulk moves, supplier feeds, Workspace undo (goes through `ws_change_write()`), the settings save bumping on a TTL change and the sweep emptying everything while off.

## What was left open?
- The addresses themselves: a case variant or an unknown segment after a designed page answers 200 instead of a redirect or 404 (`get_page.php`, `router.php`, the latter held by #16665 then). The disk floor bounds the harm, not the copy count.
- Time-driven changes wait for the lifetime, as `page-cache-invalidation.md` says: an offer's start or end, a record's publish date, stock.
