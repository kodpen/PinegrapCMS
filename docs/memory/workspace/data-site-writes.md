---
name: data-site-writes
description: data_rows.php's write side (DT8): add, update, delete from a site page; columns written, fixed values, checks, limits, row scope, the spent token, events off
module: data_site
---

## What does each write take and give?
- `pg_data_rows_write()` in `includes/fn/data_site.php`, reached from `pg_data_rows_answer()` after the token and `pg_data_site_may()` for the action. Counted on the `write` limit by address (20 in 600 s, `pg_data_rows_kind()`).
- `add` `{cells, captcha?}` -> 201 `{ok, id, revision}`; `update` `{id, revision, cells}` -> `{ok, id, revision}`; `delete` `{id, revision?}` -> `{ok, id}`, the row in the bin (`ws_wtable_row_bin_put()`, `created_by` kept).
- Refusals beside DT7's: 404 `not_found` (no row, a row of another table, or one outside the scope: answered alike), 409 `changed_meanwhile` with the row's `revision`, 409 `limit`, 422 `captcha`, 422 `invalid` with `column`.

## Which columns are written?
- `pg_data_rows_write_columns()`: the rules' `write` ids the table still has, of a kind in `pg_data_site_open_kinds(true)`, and not in `fixed`. A cell of any other column, the table's or not, is refused naming it (`pg_data_rows_cells_given()`).
- `fixed` is set by the server on an add only (`pg_data_rows_fixed_cells()`): a constant; `now` today's date, with `H:i` on a date column that keeps a time; `elapsed` the seconds since the token was issued.
- Every value then passes the store's own cell, key, link and person checks and its 5,000 rows (`ws_wtable_row_create_cells_check()`, `ws_wtable_row_update_cells_check()`), then the rules' `checks` (`pg_data_rows_checks_refusal()`: min/max on numbers and money, max_length in characters, pattern as UTF-8, one_of compared as text).

## Which limits hold for an add?
- `pg_data_rows_limits_refusal()`: the rules' `rows` (never above 5,000); for a signed-in member `rows_per_member` and `adds_per_day` (rows created in the last 24 h, those in the bin too, so deleting frees no add). 0 or missing is no limit. A visitor not signed in has `created_by` 0 and is limited by address and the table.
- `captcha` on: the active provider checks the token sent as `captcha`; without one, the built-in question answers `captcha.key` and `captcha.answer` (`pg_form_captcha_check()`). Staff are not asked; fails closed. Asked on add only.

## How is an elapsed token taken once?
- An add that sets `elapsed` spends its token: `waf_rate_record('data_token:' . token, 'dts', 86400)` must answer 1 (`pg_data_rows_token_spend()`), spent last so a refused value keeps it. A token issued before the UTC day in progress is refused with `token` (`pg_data_rows_elapsed_fits()`), so it lives in one bucket; `dts` is in `waf_rate_long_scopes()`, kept 24 h.

## Who reaches which row?
- `pg_data_site_row_scope()` then `pg_data_rows_row_reached()`: a member at level 2 only rows whose `created_by` is theirs; named people every row of the table. An update needs the row's revision; a delete checks one when given.

## What does a site write start?
- Only the events the rules' `events` open, all off at first: `ws_wtable_row_events_on()` gates `flows` (a flow's row box) and `webhooks` (`ws_wtable_row_announce()`, its new `$events`), and `notifications` (the channel card, `ws_wtable_card_touch()`, and the tags' agent line, `ws_wtable_row_ask_tags()`). A team write passes null: all on, as before.

## Which Workspace functions does it write through?
- The checks and writes past their team access test (`workspace/workflow-table-row-stores.md`), under the table's key lock. The author is `array('id' => member or 0, 'member' => false)`: never a team member's rights.

## Where is it tested?
- `tests/data_rows_write_test.php`: closed columns refused, fixed values, checks, limits, the day bucket, the scope, refusals, events, the split checks still refusing a non-member. DT9's screen check added, changed and removed a row on a sandbox (`data-site-script.md`).

Related: docs/memory/workspace/data-site-rows.md, docs/memory/workspace/data-site-access.md, docs/memory/plans/data-on-site-endpoint.md
