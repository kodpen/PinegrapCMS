---
name: load-by-entry-point
description: Plan (architect, 2026-12-25): what only the general job, the Site API, the panel or one module needs leaves the load of the others; steps LE1-LE7, the widget files LW1-LW4
priority: 7
---

## What is it for?
- Without OPcache every file a request includes stays in its memory: `functions.php` about 73 MB, the Workspace's `bootstrap.php` 52, the Site API's files 20 (`platform/request-memory-limit.md`). `tests/request_memory_limit_test.php` holds four loads to a ceiling each.
- 2026-12-25: the general job's bare load stood at its ceiling of 142 MB. A train adding a few hundred lines read 144, red on PHP 7.1: the test reads `memory_get_peak_usage(true)`, which counts in steps of 2 MB.
- Architect (2026-12-25): a ceiling is never raised for new code. The loads are cut by entry point, the largest first. No behaviour or screen changes.

## What is the rule for every PR, plan or not?
- A new file that one screen, one driver, one job or one module needs is loaded where it is needed: a `require_once` at its callers, or a part of `ws_parts()`. Never by a new line in `functions.php` or the Workspace's `bootstrap.php`: a line there is for what nearly every request calls.
- A caller never asks `function_exists()` to learn whether a file is loaded: it requires the file (`platform/sms-campaigns-module-load.md`).
- A cut's proof is the figure of `php tools/measure_load.php` before and after, written in the PR, and the test's ceiling lowered to the new figure plus 2.

## What was measured? (2026-12-25)
- The Workspace, 51.7 MB: `ai.php` with its 82 files 9.2, `changes.php` with 23 files 2.4. `job.php` requires the whole `bootstrap.php` in each guarded part.
- The general job's passes reach nearly every file of the module: the scheduled run 351, the others about 345; without the assistant's files the scheduled run still needs 219, since `ws_change_types()` and the token reader name the assistant's kinds.
- `functions.php`, modules a visitor's page may not need: `image_editor.php` 2.06 (8 files), `design_themes.php` 1.06, `update.php` 0.78, `parasut.php` 0.69, `file_picker_search.php` 0.67, `office_edit.php` 0.62, `system_status.php` 0.54.

## Which steps?

- LE1 (M) `free` The general job gets a part `job` in `ws_parts()` whose doors are the looks ("is anything due?"), one a pass. A look and its pass take their condition from one function. The first pass of a tick that has work loads the whole module; a tick with nothing due takes about 89 MB instead of 135. The test's line becomes "the general job, nothing due". Tried on a sandbox for each kind of work.

- LE2 (S) after LE1: the test judges by `memory_get_peak_usage(false)`, printed beside the stepped figure; the ceilings are measured anew on PHP 7.1 and the newest PHP, the figure plus 2.

- LE3 (M) after LE2: the module's calls into the assistant are cut. First the list of them in the PR; then `changes.php`, the token reader and the scheduled run name the assistant's kinds from a small list file, and `ai.php` is loaded by what runs the assistant. The Site API's ceiling goes down.

- LE4 (M) after LE2: a Site API call loads the files of the resource it names. First the list of the files a call of one resource never reaches; then the largest groups move to their routes.

- LE5 (S) after LE2: a test in the manner of `tests/workspace_parts_test.php` for `functions.php`: it fails a module taken out of the manifest that a file left in it calls without a `require_once`.

- LE6 (M) after LE5: the modules only panel screens, the update or one job call leave the manifest, two or three a PR, the largest first; each proved by LE5's test. The visitor's and the panel's ceilings go down.

- LW1-LW4 after LE6: the widget files leave the general load (owner 2026-12-26), `plans/load-by-entry-point-widgets.md`.

- LE7 (S) close-out, the architect: the figures into `platform/request-memory-limit.md`, the rule into `core/functions-php-split-rules.md`, both files deleted.

## What order?
- LE1, then LE2. LE3 to LE6 and LW change one test file: one at a time lands.
