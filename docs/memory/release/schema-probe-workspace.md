---
name: schema-probe-workspace
description: The Workspace's readiness checks ask pg_schema_has() and pg_schema_column_type() (cached ENUM/type answer); a test keeps information_schema and SHOW COLUMNS out of includes/workspace/
---

## How does the Workspace ask whether its schema is there?
- Every `ws_*_ready()` in `includes/workspace/` asks `pg_schema_has()` (`release/schema-probe-rules.md`), one call per table or column; it never reads `information_schema` or runs `SHOW COLUMNS/TABLES` itself (PL1 of the panel page load plan).
- Why: `ws_ready()` and `ws_notes_ready()` run on every panel page of a person who may use the Workspace; 37 direct reads in 21 files each cost a query a request, never from the cache file.
- `tests/workspace_schema_probe_test.php` fails on a direct read in any file of the module.

## How is a widened ENUM or a changed type asked?
- `pg_schema_column_type($table, $column)` (`fn/core.php`): the column's `COLUMN_TYPE` in lower case (`enum('team','guest')`, `varchar(32)`), '' when the column is not there. Code tests it with `strpos()`.
- Kept in the same cache file as `pg_schema_has()`, under `types` (table → column → type); the type is read once, only for a column `pg_schema_has()` says exists.
- Storing a table again (`pg_schema_cache_store()`) or `pg_schema_forget()` drops its types; a merge keeps a stored type only for a table not forgotten whose columns still list the column.
- Pure parts: `pg_schema_cache_type_lookup()` (string, false for no table/column, null when not read), `pg_schema_cache_type_store()`.
- Users: `ws_channels.kind` for guests (`'guest'`), discussions (`'thread'`), mailbox rooms (`'mailbox'`); `ws_refs.source_type` a VARCHAR (`ws_ref_sources_ready()`); `recycle_bin.item_type` knows `product_group` (`changes.php`).

## What does ws_ready($recheck) do?
- With `$recheck` it calls `pg_schema_forget()` for each of its five tables before asking, as `pg_schema_has()` keeps a "no" for the request too.
