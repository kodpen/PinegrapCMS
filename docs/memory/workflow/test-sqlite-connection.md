---
name: test-sqlite-connection
description: How a test opens an SQLite database with functions of its own so that it runs on every PHP version: tests/helpers/sqlite.php
---

## How does a test get an SQLite database?
- With `tests/helpers/sqlite.php`: PHP 8.5 deprecates `PDO::sqliteCreateFunction()`, which the test runner on CI turns into an error.

Related: docs/memory/workflow/unit-test-runner.md
