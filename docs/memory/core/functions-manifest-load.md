---
name: functions-manifest-load
description: What functions.php must load and what a caller loads itself: the test that names a use of a module outside the manifest without a load before it, how a module is taken out, which modules are worth it
---

## How is a module taken out of functions.php?
- Remove its line in `functions.php` and add its name to `functions_manifest_load_test_out()` in `tests/functions_manifest_load_test.php`, the one place that names them.
- Run `php tools/test.php functions_manifest_load`: it lists every function that names the module without having it. Each gets `require_once(PG_FUNCTIONS_DIR . '/includes/fn/<module>.php');` before that line, outside a branch the line does not stand in; a screen loads it once at its top.
- In a function many requests run, load it only where it is needed: `pg_order_list_status_html()` loads `parasut.php` only for an order that has a Paraşüt invoice.
- Then measure (`platform/request-memory-limit.md`) and set a ceiling in `tools/load_peaks.php` lower where its rule gives less; none goes up.
- Taken out so far: `parasut.php` (0.7 MB in every load), the 15 office files (2.7 to 3 MB, `office-files-load.md`), the 14 picture files (2.8 to 3.1 MB, `picture-files-load.md`), eleven widget families (0.7 MB, `widget-files-load.md`).
- A family that calls itself gets one loader function in a small module that stays in the list (`pg_office_load()`, `pg_picture_load()`; `pg_widget_load('<family>')` takes the family's name); the test follows it.

## What does the test say?
- A module never in the list or taken out: a call, constant, class, a callback's name in a string or a `function_exists()` that has no load before it. A guard that finds nothing leaves its check out without an error, so it counts as a use. Take the guard out and load the file.
- For a module taken out, a called function that may return before its load leaves nothing loaded (`file_loads_strict()`); for the others it still counts as loading.
- For a module taken out the load has to stand on the same way; for the others too, or under an `if` the call asks again (`function-file-every-path.md`).
- `functions_manifest_load_test_known()` holds the places read and found right, with the reason. A line there that is loaded now fails too: take it off.
- A driver loaded by a name put together (`includes/erp/edoc/parasut.php`) counts as having nothing but its own loads.

## What does it not see?
- A name put together at run time from parts without a shared beginning, a name kept in the database, and code in `data/`, `vendor/` or a site's own files.
- Files of `includes/workspace/` a part loads by name: `tests/workspace_parts_test.php` reads those.
- `$GLOBALS` or a setting a module fills when it is loaded; a module taken out must only declare.

## Which modules are worth taking out next?
Measured 2026-12-26 on PHP 8.6 at CI's path: the lines of a row removed from `functions.php`, each load's peak read with `tools/load_peaks.php`; "places" are the functions the test then names.

| Module | MB on a visitor's page | Places | Files |
|---|---|---|---|
| `update.php` | 0.8 | 97 | 77 |
| `file_picker_search.php` and what it loads (10) | 0.7 | 61 | 49 |
| `system_status.php` | 0.6 | 55 | 41 |
| `design_themes.php` | 0.5 | 62 | 26 |
| `record_edit.php` | 0.5 | 14 | 7 |
| `pick_waves.php` | 0.4 | 8 | 6 |
| `variant_set_whole.php` | 0.4 | 17 | 7 |

- The widgets (48 files) leave family by family (`widget-files-load.md`, `widget-families-left.md`); the 37 left are 10.6 MB of a visitor's page on PHP 7.1, 12.2 on 8.6. 136 of its places are design template files, one load where templates are read; a page that draws a widget loads its files back.
- `update.php`: with `pg_curl_run()`, `pg_curl_tls_hint()` and `pg_ca_bundle_effective()` in a file of their own 25 places are left.
- A module's own line in `measure_load.php` can mislead: `order_list.php` reads 2.7 MB there and saves 0.3, as a table of PHP grows while it loads. Remove the line and measure.

Related: docs/memory/core/functions-php-split-rules.md, docs/memory/platform/request-memory-limit.md
