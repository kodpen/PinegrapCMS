---
name: not-found-redirects-hunt
description: Bug hunt of the 404 log and redirect patterns (2026-12-11, #15088): the API target of a link whose page was deleted fixed, the slash-variant gap sent to the architect (#15094), what read clean
---

## What was fixed?
- `GET /short-links` and `/short-links/{id}`: a page, product group or product link whose page was deleted had `target` = the site's home page (the empty page name joined to the base), though the router answers its address 404. Now `target` is null, as for a deleted file (`api_short_link_target()`, `pg_short_link_destination_gone()`; `tests/api_short_link_target_test.php`).

## What was left open?
- #15094 (architect): `/blog/post/` under a live page `blog` is never logged (`reshaped` + `live_page` in `pg_not_found_log_decide()`), though `/blog/post` answers 404 too; WordPress permalinks end in `/`. Telling it from the slash variant of a live item needs a decision.
- The dashboard's 404 card shows no state for a row a binned short link holds (no Redirect either); the language-directory row is empty by its test, so it was taken as meant.

## What read clean (sandbox and code)?
- Recording: visitors, HEAD, the stored form (`/Old%20Page`, `//a/b`, `zzz/`), Turkish letters; not recorded: POST, prefetch, an unverified Googlebot, curl, the software directory. The row is written at shutdown, after the answer went out.
- Router lookups: as it came, stored form, case, `//`, trailing `/`, query string kept on a 301; a `*` pattern only at 404; a binned link and a gone link answer 404; a gone pattern stops the pattern pass.
- 404 log screen at 1440 and 390 px, light and dark: every state (short link, wildcard, gone link, gone pattern, binned, none), search (Turkish I/ı, a pasted full address, spaces read as `_`), Create redirect fills name and 301 and lands back on the filtered log; no PHP notice, no console error, no page scroll.
- Loop checks on every writer (classic screens, File Manager, API, CSV import, platform import, page rename, bin restore, Workspace upkeep, meeting link); `to_self`, `to_loop`, `to_host` with language prefixes, `www.`, query, fragment.
- Not read: the API end to end (no key on the sandbox); the unit test covers the target.
