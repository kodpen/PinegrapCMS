---
name: unit-test-filter-speed
description: php tools/test.php <filter> answers in one to six seconds since #20391: it loads files up to the last match and lists the functions only at a match; why the files before a match are still loaded
---

## What does a filtered run load?
- The test files in name order up to the last one the filter matches, by its name or by a test function's name read from its text (`pg_test_file_is_wanted()`). Nothing matching: no test file is loaded.
- Before #20391 it loaded all of them and ran `array_diff()` over the whole function list after each: about 40 s for any filter, 36 of them in the comparison.

## Why are the files before a match still loaded?
- 1,459 of 6,657 test files fail when loaded alone (measured 2026-12-25): they use a constant (`DATE_FORMAT`, `OUTPUT_PATH`, a gate such as `PG_API_ENTRY`), the stand-in class `db`, a helper or a product module an earlier file brought in. Loading only the matches would turn them red under their own filter.
- A file's tests run before the next file is loaded, so leaving out what comes after the last match changes no result. A filtered run gives the output it gave before.

## How does the runner know a file's new functions?
- `get_defined_functions()['user']` is in the order of declaration and only grows, so the new ones are its end (`pg_test_functions_after()`). A list in another order stops the run instead of leaving tests out; `tests/test_runner_filter_test.php` checks it on each PHP version CI runs.
- That call copies the whole list, so it is made only at a file that matches.

Related: docs/memory/workflow/unit-test-runner.md, docs/memory/workflow/unit-test-module-constants.md
