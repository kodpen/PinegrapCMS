---
name: data-site-writes
description: data_rows.php's write side (DT8): add, update, delete from a site page; columns written, fixed values, checks, limits, row scope, the spent token, events off
module: data_site
---

## What does each write take and give?
- `pg_data_rows_write()` in `includes/fn/data_site.php`, reached from `pg_data_rows_answer()` after the token and `pg_data_site_may()` for the action. Counted on the `write` limit by address (20 in 600 s, `pg_data_rows_kind()`).
- `add` `{cells, captcha?}` -> 201 `{ok, id, revision}`; `update` `{id, revision, cells}` -> `{ok, id, revision}`; `delete` `{id, revision?}` -> `{ok, id}`, the row in the bin (`ws_wtable_row_bin_put()`, `created_by` kept).
- Refusals beside DT7's: 404 `not_found` (no row, another table's, one outside the scope: alike), 409 `changed_meanwhile` with `revision`, 409 `limit`, 422 `captcha`, 422 `invalid` with `column`.

## Which columns are written?
- `pg_data_rows_write_columns()`: the rules' `write` ids the table still has, of a kind in `pg_data_site_open_kinds(true)`, and not in `fixed`. A cell of any other column, the table's or not, is refused naming it (`pg_data_rows_cells_given()`).
- `fixed` is set by the server on an add only (`pg_data_rows_fixed_cells()`): a constant; `now` today's date (`H:i` on a column with a time); `elapsed` the seconds since the token was issued.
- Every value then passes the store's own cell, key, link and person checks and its 5,000 rows (`ws_wtable_row_create_cells_check()`, `ws_wtable_row_update_cells_check()`), then the rules' `checks` (`pg_data_rows_checks_refusal()`: min/max on numbers and money, max_length in characters, pattern as UTF-8, one_of compared as text, a list cell item by item: `pg_data_rows_one_of()`).

## Which limits hold for an add?
- `pg_data_rows_limits_refusal()`: the rules' `rows` (never above 5,000); for a signed-in member `rows_per_member` and `adds_per_day` (rows made in the last 24 h, the bin's too: deleting frees no add). 0 or missing is no limit. A visitor not signed in has `created_by` 0 and is limited by address and the table.
- `captcha` on: the active provider checks the token sent as `captcha`; without one, `captcha.key` and `captcha.answer` answer the built-in question (`pg_form_captcha_check()`). Not staff; fails closed; add only.

## How is an elapsed token taken once?
- An add that sets `elapsed` spends its token: `waf_rate_record('data_token:' . token, 'dts', 86400)` must answer 1 (`pg_data_rows_token_spend()`), spent last so a refused value keeps it; the 201 then carries `spent: true`. A token issued before the UTC day in progress is refused with `token` (`pg_data_rows_elapsed_fits()`), so it lives in one bucket; `dts` is in `waf_rate_long_scopes()`, kept 24 h.

## Who reaches which row?
- `pg_data_site_row_scope()` then `pg_data_rows_row_reached()`: a member at level 2 only rows whose `created_by` is theirs; named people every row of the table. An update needs the row's revision; a delete checks one when given.

## What does a site write start?
- Only the events the rules' `events` open, all off at first: `ws_wtable_row_events_on()` gates `flows` (a flow's row box), `webhooks` (`ws_wtable_row_announce()`) and `notifications` (`ws_wtable_card_touch()`, the tags' agent line `ws_wtable_row_ask_tags()`). A team write passes null: all on.

## Which Workspace functions does it write through?
- The checks and writes past their team access test (`workspace/workflow-table-row-stores.md`), under the table's lock for a key or an add's limit (`pg_data_rows_write_locked()`). The author is `array('id' => member or 0, 'member' => false)`: never a team member's rights.

## Where is it tested?
- `tests/data_rows_write_test.php`: closed columns, fixed values, checks, limits and their lock, the day bucket, the scope, refusals, events, the split checks refuse a non-member. DT9's screen check tried it on a sandbox (`data-site-script.md`).

Related: docs/memory/workspace/data-site-writes-hunt.md, docs/memory/workspace/data-site-rows.md, docs/memory/workspace/data-site-access.md, docs/memory/plans/data-on-site-endpoint.md
