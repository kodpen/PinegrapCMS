---
name: data-site-rows
description: data_rows.php's read side (DT7): the endpoint's order of checks, the table token and its binding, start, list and mine, which columns a site page reads, the limits by address
---

## What is the endpoint?
- Root `data_rows.php`: POST only (405), `pg_request_cross_site()` refused (403 `request`) before the body is read, body at most `PG_DATA_ROWS_BODY_MAX` (64 KB, 413 `too_large`), JSON with `do`, then the limit, then `pg_data_rows_answer()` in `includes/fn/data_site.php`. Headers `Cache-Control: private, no-store`, `X-Robots-Tag: noindex`.
- `do`: `start`, `list`, `mine`; `add`, `update`, `delete` in `workspace/data-site-writes.md`.
- Refusals `{ok: false, error, message, column?}`: 403 `closed` (Data off, the step not run, no such table, one in the bin, or the visitor may not), 401 `sign_in` (signed out and a level for members or named people would let them; a write's message asks to sign in to add or change rows, `pg_data_rows_sign_in_message()`), 403 `token`, 422 `invalid` with `column`, 429 `rate` with `Retry-After`, 500 `failed`.

## What is the token?
- `table.user.issued.signature`, signature `hash_hmac('sha256', 'data:' . payload . ':' . binding, ENCRYPTION_KEY)`, checked with `hash_equals()` by `pg_data_rows_token_issued()`, good for `PG_DATA_ROWS_TOKEN_TTL` (7200 s); a time in the future is refused. Pure: `pg_data_rows_token_make()`.
- The binding (`pg_data_rows_binding_for()`): `member:` + `session_id()` for a signed-in member; `visitor:` + the `pg_data` cookie (`PG_DATA_ROWS_COOKIE`, 64 hex, browser session, HttpOnly, Lax) that `start` sets for a visitor not signed in. Nothing of it is read from the body: a token of another table, account, session, browser or site does not fit. Signing in or out changes the account, so the page calls `start` again.
- `list` and `mine` need a token too; a refused one answers `token` and the page's script calls `start` again.

## What does each operation give?
- `start`: `token`, `expires_at`, `may` (view, add, update, delete for this visitor) and `columns` (id, name, type of the open ones). Refused unless one of the four actions is allowed.
- `list`: needs `view`. Rows of the open columns only, as objects by column id, no row id; `where` (at most 10 conditions, `ws_wtable_where_list()` shape), `join`, `sort`, `dir`, `from` (offset); 100 a page (`PG_DATA_ROWS_PAGE`), `next` the next offset or null.
- `mine`: signed in (else 401) and any of the four actions; the rows whose `created_by` is the member, each `{id, revision, cells}`, the same query and paging.

## Which columns does a site page read?
- `pg_data_rows_open_columns()`: the ids in the rules' `columns` that the table still has and whose kind is in `pg_data_site_open_kinds()` (a formula is read; a person or a link never). A condition or a sort on any other column is refused naming it (`pg_data_rows_query()`), whether the table has it or not: filtering by a closed column would tell its values.
- Formulas are worked out over all cells (`ws_wtable_rows()`), then only open cells are sent.

## Which limits guard it?
- By address, `pg_data_rows_limits()`: `start` 30 in 300 s, read (list, mine) 120 in 300 s, write 20 in 600 s (add, update, delete). `waf_rate_exceeded(waf_ip_subject(…), 'data_rows_<kind>', …)` gated on `waf_ip_is_counted()`, logged as `rate-data-rows-<kind>` (`waf_log_event()`, `data/firewall.log`), one burst offence a minute (`waf_register_offence(…, true)`). No address is stored.

## Where is it tested?
- `tests/data_rows_test.php`: the token (its signature, another table, account, session, browser or site, a changed part, two hours), the binding, `sign_in` against `closed`, the open columns, a closed column in a condition or a sort, paging, mine's own rows, the limits, the cross-site check before the body, the cookie in the notice. Tried in a browser: `data-site-script.md`.

Related: docs/memory/workspace/data-site-writes.md, docs/memory/workspace/data-site-access.md, docs/memory/plans/data-on-site-endpoint.md, docs/memory/platform/cookie-consent-catalogue.md
