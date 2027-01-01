---
name: test-sqlite-connection
description: How a test opens an SQLite database with functions of its own (IF, CONCAT, UNIX_TIMESTAMP) so that it runs on every PHP version: tests/helpers/sqlite.php; why a local run hid the fault
---

## How does a test get an SQLite database?
- `pg_test_sqlite(array('GREATEST' => 'max'))` of `tests/helpers/sqlite.php`: in memory, throwing on a failed query. One more function, or one with a set number of arguments: `pg_test_sqlite_function($pdo, 'IF', $does, 3)`.
- In a test file: `require_once(__DIR__ . '/helpers/sqlite.php');`. In a script for `pg_test_php_run()`: `require $pg_dir . '/../tests/helpers/sqlite.php';`.
- Five helpers written with the old method before stand in `deprecated_calls_sqlite_standing()`: that list only shrinks; whoever changes one of them moves it to `sqlite.php` and takes its line out.
- Older tests that choose the class and the method themselves (`class_exists('Pdo\\Sqlite')`, `createFunction`) are right and stay.

## Why not `$pdo->sqliteCreateFunction()`?
- PHP 8.5 deprecates it for `Pdo\Sqlite::createFunction()`, a class PHP has from 8.4. CI runs 8.6: called in a test the notice is an error, in a script of `pg_test_php_run()` it stands before the JSON and the result is lost; a script whose error output nobody reads passes. PHP 8.3 says nothing, so the suite passed before the push and CI was red (7 of 15 red test runs in December 2026).
- `tools/deprecated_calls.php` refuses it now before the push, in a string of code too. A call within 12 lines under its new name (an `if` on the class) is let through.

## How does a stand-in roll back a transaction?
- By the statement itself, in a `try`: `$pdo->exec('ROLLBACK')`. `$pdo->inTransaction()` answers false on PHP 7.1 for a transaction begun with `exec('BEGIN')`, so a stand-in that asks it first rolls nothing back there, and passes on 8.6 (#24360's test, red only in the train's PHP 7.1 job).

## What can the text not show?
- `null` as an array offset (8.5), an unknown zone name: `US/Alaska` is missing where the time zone database has no legacy links, which is right in a test that passes such a list in.

Related: docs/memory/workflow/unit-test-runner.md, docs/memory/core/deprecated-resource-free-calls.md
