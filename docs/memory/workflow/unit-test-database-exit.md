---
name: unit-test-database-exit
description: A unit test that reaches db() ends the whole tools/test.php run, which is then red and names the test; throw with pg_error_throws(true) or keep queries out
---

## What happens when a unit test reaches the database?
- The db() family (`pg_db_run()`) finds no connection and calls `output_error()`, which prints its HTML page and calls `exit()`: the run stops inside that test and leaves out every later one. `tools/test.php` then prints "STOPPED: the run ended in <file> <test>" and exits 1 (a shutdown function; any `exit()` in product code is caught the same way).
- Symptom until 2026-12-21: no summary and exit code 0, so CI was green. `tests/workspace_ai_step_size_test.php` reached a query through a tool newly offered in `ws_ai_tools()`, and 15 failing tests landed on `development` behind that green within a day.

## How does a test call code that may reach it?
- Turn on `pg_error_throws(true)` for the call and restore the old value in `finally`: `output_error()` then throws a `RuntimeException` ("No database connection.") that the test asserts, or that the runner counts as an ERROR. `catalog_group_writer_test_query()` in `tests/catalog_group_writer_test.php` does this.
- Better, keep the tested part free of queries: hand it its reads as callables and collect its statements with a runner callable, as `pg_catalog_group_create_input()` and `pg_catalog_group_write()` take them (`commerce/catalog-group-writer.md`).
