---
name: legacy-to-designer-run-loading
description: Each step of the move to the Page Design Studio loads the converter file it calls; the regions step stopped on a fatal before it did (problem report, PR #17231)
module: legacy_to_designer_run
---

## Which files does a step load itself?
- `includes/designer_region_import.php` (`pg_common_region_component()`, `pg_designer_region_component()`, `pg_page_region_blocks()`) and `includes/designer_collab.php` are under no `includes/fn/` module: `functions.php` never loads them. Every step function of `includes/fn/legacy_to_designer_run.php` that calls one loads it with `require_once` at its start.
- `regions`: `pg_ltd_run_regions()`. `design`, `set_pages`: collab. `page_regions`, `frame`, `page_parts`, `types`: both. `types` also loads `includes/fn/layout_convert.php`.
- A new step or a new converter call loads its file in the same function; never rely on an earlier step of the same request.

## What did the missing load do?
- Before PR #17231 the `regions` case called `pg_common_region_component()` with nothing loading the file. A request (a screen's short request or a General job tick) that started at `regions` of a style whose code places a common region ended on "Call to undefined function pg_common_region_component()".
- The cursor counted the start: after `PG_LTD_STEP_TRIES` (3) starts the style was skipped with a failed line and the run went on (`legacy-to-designer-run.md`). So those styles kept their common regions as they were, and each tick logged one more fatal.

## Test?
- `test_ltdr_regions_step_loads_its_converter` in `tests/legacy_to_designer_run_test.php` runs `pg_ltd_run_regions()` in a fresh PHP that loaded only `functions.php` and the run's file, and checks the converter is there afterwards.

Related: docs/memory/designer/legacy-to-designer-run.md, docs/memory/platform/problem-report-first-reading.md
