---
name: test-run-time
description: Why the full run of tools/test.php got slow, how the runner keeps it short (--parts, an opcache folder of the run), which test needs its process without it, how a new test stays cheap
---

## Why did the full run grow from 6 to 30 minutes in December 2026?
- The tests that start a PHP process of their own: `tests/helpers/*_run.php` went from 4 (18 December) to 185 (26th) and 295 (28th). Each such process compiled the whole product again (532 files, about 0.4 s of its 0.44 s).
- One test that split a whole file into tokens once for every function in it (`test_bs6_site_called_functions_are_listed()`, 95 to 150 s; about 5 s with one pass a file, #23037).

## How does the runner keep it short?
- The processes tests start share compiled files: `tools/test.php` makes a folder for the run and points `PHP_INI_SCAN_DIR` at an `opcache.ini` in it (`file_cache_only`), so a process that loads `functions.php` takes about 0.06 s. A file that changes is compiled again. The runner itself runs without opcache.
- `php tools/test.php --parts` cuts the test files, in name order, into parts of 500 (`PG_TEST_PART_FILES`), each run by a process of its own, several side by side: one a processor and at most four (`--parts=<n>` for another number). The push checks and both CI jobs run it. A part loads the files before its own too, since later ones use what earlier ones bring in.
- Why not four large parts: a process keeps what its tests have read until it ends, and four of them held 11 GB halfway (one alone 4 GB).
- The run is red when a test fails, a part ends early or with another exit code, a file declares no test, or one ran in none or two of them (`pg_test_parts_total()`). Each part has its own temporary folder, because some tests clear or count files by name there, and it runs in a copy of the source (`test-parts-own-tree.md`).
- Without `--parts` everything runs in one process, as before.

## A test passes in one run and fails in another part or alone?
- It leans on what an earlier file left behind, and where the parts are cut moves with every new test file. The runner gives every file a `$_SESSION`; a test sets anything else it needs itself.
- To look for more: set `PG_TEST_PART_FILES` to 47 for one run (never committed).

## Which test needs its process without that cache?
- One that measures memory in the process: the cache changes what loading a file takes. Start it with `-d opcache.enable_cli=0` (`export_hold_test.php`, `tools/load_peaks.php`); `pg_test_php_run()` does it when the script holds `memory_get_`.
- One started with `disable_functions`: on PHP 7.1 a compiled file still calls the function the process has switched off (`ini_set_test.php`).
- One about the opcode cache in memory: `-d opcache.file_cache_only=0` (`download_assistant_signature_test.php`).
- A test that rewrites a PHP file with an old time (`touch()`) and runs it again would get the old code: write under a new name.

## How does a new test stay cheap?
- Look at the "Slowest:" list a full run prints at the end. It is information only: no test passes or fails by the clock.
- A test that reads the whole product: `strpos()` or `preg_match()` on the text first, `token_get_all()` only on the files that hold the word; one pass a file, never one a name.
- Ask one process several things and return them as JSON, rather than start one a case.

Related: docs/memory/workflow/test-parts-own-tree.md, docs/memory/workflow/unit-test-runner.md, docs/memory/workflow/unit-test-filter-speed.md
