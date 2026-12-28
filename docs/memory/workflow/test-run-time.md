---
name: test-run-time
description: Why the full run of tools/test.php got slow, how the runner keeps it short (--parts, an opcache folder of the run), which test needs its process without it, how a new test stays cheap
---

## Why did the full run grow from 6 to 30 minutes in December 2026?
- The tests that start a PHP process of their own: `tests/helpers/*_run.php` went from 4 (18 December) to 185 (26th) and 295 (28th). Each such process compiled the whole product again (532 files, about 0.4 s of its 0.44 s).
- One test that split a whole file into tokens once for every function in it (`test_bs6_site_called_functions_are_listed()`, 95 to 150 s; about 5 s with one pass a file, #23037).

## How does the runner keep it short?
- The processes tests start share compiled files: `tools/test.php` makes a folder for the run and points `PHP_INI_SCAN_DIR` at an `opcache.ini` in it (`file_cache_only`), so a process that loads `functions.php` takes about 0.06 s. A file that changes is compiled again. The runner itself runs without opcache.
- `php tools/test.php --parts` shares the test files out between processes side by side, one a processor and at most four (`--parts=<n>` for another number); the push checks and both CI jobs run it. Fifty files in a row go to one process, then fifty to the next, the same way every time. Each loads every file, since later ones use what earlier ones bring in.
- The run is red when a test fails, a process ends early or with another exit code, or a file ran in none or two of them (`pg_test_parts_total()`). Each process has its own temporary folder, because some tests clear or count files by name there.
- Without `--parts` everything runs in one process, as before.

## Which test needs its process without that cache?
- One that measures memory in the process: the cache changes what loading a file takes. Start it with `-d opcache.enable_cli=0` (`export_hold_test.php`, `backup_restore_test.php`, `tools/load_peaks.php`).
- One about the opcode cache in memory: `-d opcache.file_cache_only=0` (`download_assistant_signature_test.php`).
- A test that rewrites a PHP file with an old time (`touch()`) and runs it again would get the old code: write under a new name.

## How does a new test stay cheap?
- Look at the "Slowest:" list a full run prints at the end. It is information only: no test passes or fails by the clock.
- A test that reads the whole product: `strpos()` or `preg_match()` on the text first, `token_get_all()` only on the files that hold the word; one pass a file, never one a name.
- Ask one process several things and return them as JSON, rather than start one a case.

Related: docs/memory/workflow/unit-test-runner.md, docs/memory/workflow/unit-test-filter-speed.md
