---
name: not-found-log
description: The 404 log (2026.11.0, 11.0.30, not_found_log): which 404s are recorded and which not, bots and verified crawlers, the end-of-request write, row cap and 90 days, the screen and its Create redirect
---

## What is recorded?
- `includes/fn/not_found_log.php`: one row per address that answered 404 after the `*` patterns. `pg_not_found_log_mark()` follows `pg_short_link_not_found()` in `output_error()`, `error()` (404) and `pg_sw_item_missing()`, once per request.
- Only the router's hand-over to `get_page.php` counts (`PG_SHORT_LINK_PATH`): panel screens, `get_file.php`, feeds, the home branch and CLI renders never reach it.
- The key is a short link name's stored form (`pg_not_found_log_name()`): no language prefix, no query string, at most 191 characters, only what `pg_short_link_name_fault()` accepts, no `*`, nothing under the software directory or a language directory in any case (`pg_not_found_log_reserved()`: the router knows a prefix only in lower case, so `/EN/menu` answers 404, and the short link save refused the name as taken, #5793). Every row can become a short link; a scanner's `%`, `<`, quotes or long paths are not stored.
- Not recorded (`pg_not_found_log_decide()`): POST, the SEO pass, the indexer, e-mail renders, a prefetch, a request the firewall logged (`waf_last_rule()`).
- Not recorded either: a 404 at a live page whose name has no `/` or is that page's own name (a bad `?r=`/`?id=`; a form item view or calendar event view page may have a `/` in its name, `docs/form-view?r=bad`).
- Nor a slash variant of a live address (`/blog/post/` while `/blog/post` answers; `/cart/`; `/handbook.pdf/` of a file): the stored form drops the `/`, and a short link under it would take the live address over or could not be saved.
- So when the name differs from the address as asked, a page that took part of it, or a page or file that has the name, skips it (`pg_not_found_log_asks_named()` says when `pg_not_found_log_page_named()` runs).

## Who is counted?
- Bots are not (`pg_request_is_automated()`). Search engine crawlers the firewall verified (`waf_bot_verified()`) are: `hit_count` counts every recorded request, `crawler_hits` those from such crawlers; never on the user agent alone, and not AI fetchers acting for a person (ChatGPT-User, Claude-User: `pg_not_found_log_ai_fetcher()`).
- Staff count; it records with visitor tracking off: no IP, no cookie, only scheme, host and path of the first referrer.

## How is it written, and how big can it get?
- At the end of the request (`register_shutdown_function()`), only when `http_response_code()` is 404, with raw `@mysqli_query`: a `db()` helper ends in `output_error()`, whose exit would stop the other shutdown functions.
- UPDATE first, INSERT ... ON DUPLICATE KEY for a new address: a plain ODKU takes an auto-increment value on every repeat (InnoDB). Here ids count rows. A row past 90 days starts over in the UPDATE (counts, first_seen, referrer), as if swept.
- Row cap `PG_NOT_FOUND_LOG_MAX_ROWS` 10000, checked on 1 in 20 new addresses and by the daily sweep. It cuts by `last_seen` (rows not asked for the longest), not by `MAX(id)` as the firewall log does: the oldest rows here are the long-standing broken links. Retention 90 days on `last_seen`: the general job's daily sweep (`pg_not_found_log_sweep()`, state file `data/temp/not_found_log_sweep.json`), and every list reads `last_seen >= pg_not_found_log_since()`, so a site without cron shows the same. Constants, no config columns.
- Backups keep its rows (`data/backup-rowless-tables.md`).

The screen: `not-found-log-screen.md`.

Tests: `tests/not_found_log_test.php`, `tests/short_link_redirects_test.php` (`name_fault_codes`). PR: #1420; the API read: `api/api-seo-not-found.md`.
