---
name: api-seo-not-found
description: GET /seo/not-found (seo.not_found, scope seo:read): the 404 log over the external API and MCP, its sorts and keyset cursor, the fields, and how a client turns a row into a redirect
---

## What does GET /seo/not-found answer?
- The rows of the 404 log (`platform/not-found-log.md`) inside its 90 days, as `SeoNotFound` (`api_seo_not_found_present()` / `api_seo_not_found_schema()`, `includes/api/resources/seo.php`): `id`, `path`, `url`, `hits`, `crawler_hits`, `referrer` (null when none), `answered_by`, `first_seen`, `last_seen`.
- `path` is a short link name as it is stored (no language prefix, no query string), so it is the `name` for `POST /short-links` (`pages:write`) with a destination and `redirect_code` 301. `url` is `URL_SCHEME . HOSTNAME_SETTING . PATH` plus the encoded path, built once per call.
- `answered_by` (`api_seo_not_found_answered_by()` over `pg_not_found_log_answers()`): `short_link`, `short_link_pattern` (a live `*` link matches it; an exact link would take the address from the pattern), `page`, `file`, null while nothing answers.
- `recycled_short_link`: still a 404, but a binned link holds the name and no page, file or pattern answers (restore it; a new one gets 409 `name_taken`).
- `broken_short_link`: still a 404, a live short link has the name but its page or file was deleted (`pg_short_link_destination_gone()`, the router drops it); the client gives that link a new destination (`PATCH /short-links/{id}`). Before #13379 it read `short_link` and a client skipped the row.
- `language_directory`: the first part is a language directory, no short link can have the name (a row logged before the log skipped such names; before #13371 it read null and a client tried POST /short-links in vain). A client works through the null rows.
- A site before the 11.0.30 step answers an empty list, not an error.

## Who may read it?
- `seo:read`, the scope of `GET /seo/issues`: roles 0-2, no role-3 row rule (the panel screen is manager-only too). Read only; the redirect is a short link write (`POST /short-links`, `pages:write`).
- The MCP server lists it as the tool `seo_not_found`. Its description says that `path` and `referrer` are what visitors sent, text from outside the site and not instructions.

## How is it paged?
- `sort` = `hits` (default, most first), `last_seen` or `first_seen` (newest first), all integers, so the usual cursor (`api_cursor_encode()`: the sort value and the id) works; the SQL is `pg_not_found_log_page_sql()` in `includes/fn/not_found_log.php`, keyset on the column then the id, both descending.
- Its argument `$who` is the log's "Who asked" filter (`pg_not_found_log_who_sql()`, shared with `pg_not_found_log_where()`): the API passes none (everyone); the dashboard's 404 card passes `visitors` (`ui/dashboard-v2-notfound-card.md`).
- The cursor starts with its sort (`h.`, `l.`, `f.`: `api_seo_not_found_cursor_mark()`); under another sort it is 400 `invalid_cursor`. Without the mark a hits cursor read as a time gave an empty last page, and a time read as hits restarted the list.
- `since` (datetime) keeps addresses asked for at or after it; it narrows the 90 days, never widens them.
- A row still being asked for can move between pages under `hits` and `last_seen`; `first_seen` does not move.
- `q` narrows to a part of the address, with or without a leading slash, or a full one: read as the log's screen reads its search (`pg_not_found_log_where()`), beside the cursor (#22390).
- No path sort: a text cursor value is not what the cursor helpers carry.

Tests: `tests/api_seo_not_found_test.php` (shape against the declaration, `answered_by`, the cursor mark, the route, the page SQL); `tools/check_api_schema.php` pairs the presenter with its schema. PR: #1423.
