---
name: functions-manifest-load
description: What functions.php must load and what a caller loads itself: the test that names a use of a module outside the manifest without a load before it, how a module is taken out, which modules are worth it
---

## How is a module taken out of functions.php?
- Remove its line in `functions.php` and add its name to `functions_manifest_load_test_out()` in `tests/functions_manifest_load_test.php`, the one place that names them.
- Run `php tools/test.php functions_manifest_load`: it lists every function that names the module without having it. Each gets `require_once(PG_FUNCTIONS_DIR . '/includes/fn/<module>.php');` before that line, in the line's branch or above it; a screen loads it at its top.
- In a function many requests run, only where it is needed: `pg_order_list_status_html()` loads `parasut.php` for an order with a Paraşüt invoice.
- Then measure (`platform/request-memory-limit.md`); the ceilings: `platform/request-memory-ceilings.md`.
- Taken out so far: `parasut.php` (0.7 MB in every load), the 15 office files (2.7 to 3 MB, `office-files-load.md`), the 14 picture files (2.8 to 3.1 MB, `picture-files-load.md`), thirty-two widget families (7.7 MB on 7.1, `widget-files-load.md`).
- And one by one: the change of a subscription's goods (`subscription_change.php`, `subscription_change_account.php`: 0.16 MB); pick and pack (`pick_waves.php` loads `pick_pack.php`) and a record's fields in place (`record_edit.php`), 1.0 MB on 7.1; a variant set made whole (`variant_set_whole.php`, with the attribute writers it loads: 0.45 MB).
- What the menu asks a module on every screen moves out of it first: `pg_pick_waves_ready()` is in `shop_switch.php`.
- A family that calls itself gets one loader function in a small module that stays in the list (`pg_office_load()`, `pg_picture_load()`; `pg_widget_load('<family>')` takes the family's name); the test follows it.

## What does the test say?
- Every file outside the general load, taken out or never in it: a call, constant, class or a callback's name in a string with no load before it on some path (`function-file-reader.md`).
- Of a file of `includes/fn/`, `includes/explorer/`, `includes/settings/` and `includes/translate/` a `function_exists()` too: a guard that finds nothing leaves its check out without an error. Take the guard out and load the file. Of the ERP, the Workspace or the API it asks whether the module is there, and may stand (`load-by-entry-point-hunt.md`: what such guards hid).
- `functions_manifest_load_test_known()` holds the places read and found right, with the reason. It takes no new line, and a line there that is loaded now fails too. A module taken out has none.

## What does it not see?
- A name put together at run time from parts without a shared beginning, a name kept in the database, and code in `data/`, `vendor/` or a site's own files.
- Files of `includes/workspace/` a part loads by name: `tests/workspace_parts_test.php` reads those.
- `$GLOBALS` or a setting a module fills when it is loaded; a module taken out must only declare.

## Which modules are worth taking out next?
Measured 2026-12-26 on PHP 8.6 at CI's path, a row's lines removed from `functions.php`; "places" are the functions the test then names.

| Module | MB on a visitor's page | Places | Files |
|---|---|---|---|
| `update.php` | 0.8 | 97 | 77 |
| `file_picker_search.php` and what it loads (10) | 0.7 | 61 | 49 |
| `system_status.php` | 0.6 | 55 | 41 |
| `design_themes.php` | 0.5 | 62 | 26 |

- The widget files that stay, with what each would free: `widget-families-left.md`.
- `update.php` is left until 2026.11.0 is cut (`platform/request-memory-ceilings.md`); with `pg_curl_run()`, `pg_curl_tls_hint()` and `pg_ca_bundle_effective()` in a file of their own 25 places are left.
- A module's own line in `measure_load.php` can mislead: `order_list.php` reads 2.7 MB there and saves 0.3, as a table of PHP grows while it loads. Remove the line and measure.

Related: docs/memory/core/functions-php-split-rules.md, docs/memory/platform/request-memory-limit.md
