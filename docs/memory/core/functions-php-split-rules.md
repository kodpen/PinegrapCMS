---
name: functions-php-split-rules
description: Why functions.php became a manifest over includes/fn/ modules (2026-09-12), what it loads, and the rules for adding a function or a module, paths, PHPMailer use and old line references.
---

## What is functions.php now?
- It had reached 3 MB / 63,000 lines / 782 functions: not openable in an FTP editor, unreadable diffs, a half-finished upload took the site down. Split on 2026-09-12 (plan `docs/_plan_functions_bolme.md`, Step 2a, eager manifest; the plan is not in the repository).
- The split was MECHANICAL: a tokenizer cut every top-level function (with its preceding comment) verbatim into a module, order kept, no body changed.
- `functions.php` is now a manifest: the `PG_FUNCTIONS_DIR` constant, four files shared with other entry points (`includes/authentication.php`, `includes/server_config.php`, `includes/image_engine.php`, `includes/http_range.php`; `get-file-shared-code.md`) and one `require_once` per module. No classes, no namespaces, no lazy loading.
- A module may instead be loaded by the few places that need it: `includes/fn/search_console.php` (its screen, its job, widget 31, `welcome.php`). `tests/functions_manifest_load_test.php` names a place that does not; how a module is taken out: `docs/memory/core/functions-manifest-load.md`.
- Module list: `docs/memory/core/fn-module-map.md`.

## How is code written in a module?
- A new function goes into the module matching its topic, NOT into `functions.php` (code added there works but regrows the file).
- A new module is loaded where it is needed, by a `require_once` at its callers; a line in the manifest is only for what nearly every request calls (architect, 2026-12-25, `platform/request-memory-ceilings.md`). It has the gate `if (!defined('PG_FUNCTIONS_DIR')) { exit; }` before anything it declares or defines; `tests/fn_module_gate_test.php` fails a module without it (`shipment_lookup.php` had none until the 2026-11-05 hunt).
- `dirname(__FILE__)` / `__DIR__` in a module is NOT the software directory; moved code says `PG_FUNCTIONS_DIR` wherever it said either. For a path in a new module function use `PG_FUNCTIONS_DIR . '/data/temp/...'`. Root files and `init.php` keep `dirname(__FILE__)`.
- Never include a software file by a bare name under `includes/` (`include_once('liveform.class.php')`): it is looked up in the working folder, which is the site root, not the software folder, when `router.php` serves the request. `tests/bare_name_include_test.php` fails one.
- `validate_user()` did it on its no-user branch until 2026-12-21, reached through `router.php` from `get_page.php` (a session with `sessionusername` and no `sessionuserid`) and `agent_guide.php` (`/<software>/llms.txt`): warning "Failed to open stream". It and `includes/settings/screen.php` now load from `PG_FUNCTIONS_DIR`.
- `use PHPMailer\...` is valid only in `mail.php`. It used to be file-scoped, so every unqualified `Exception` after line 49,558 resolved to `PHPMailer\PHPMailer\Exception`; in any other module an unqualified `Exception` is the global `\Exception` (after the split `pg_purge_caches()`'s `catch (Exception)` caught it for the first time).
- Module order matters only for non-function statements (`core.php` the `array_key_last()` polyfill, `mail.php` the PHPMailer `require` + `use`, `tour.php` its version constant, `content.php` the image-id global); functions are hoisted at compile time and call each other in any order.
- `functions.php:NNNNN` line references in older notes predate the split; search by function name.

## How was the split verified?
- Three gates of the plan's section 5 passed: function inventory (801 user functions, signature-exact), `php -l` (25 files), byte count. The fourth gate (smoke test of the 313 entry points) was left to the dev site.
