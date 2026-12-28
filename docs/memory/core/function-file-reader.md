---
name: function-file-reader
description: How the test reads that a function's file is loaded on every path that calls it: one strict pass over the product, what it follows, what gets a require_once instead, its cost
---

## What does it read?
- `test_every_file_is_loaded_by_what_names_it` (`tests/functions_manifest_load_test.php`): every PHP file of the product (libraries that load themselves aside), every function, constant and class it names, strictly. A new gap names the caller, the file and what it lacks.
- One pass (`file_loads_all_missing()`, `tests/helpers/file_loads_all.php`): which files are there for certain at each function is worked out once, from all its callers together, as a set with a bit for each file. All that call it share the answer.
- 4,030 files take 28 s alone (17 the reading of the files, 11 the pass) and 2 GB; other tests of the same run share the files read. Nothing is kept on disk.

## What does it take as loaded?
- A `require_once` above the line in its own block, or in a branch whose every condition is asked again; both branches of an `if` / `else` that load it.
- What must be true at the line: after `if (!one()) { return; }`, in an `else`, after `!one() ||`, in a `foreach ($rows …)`, and through a variable set once (`$on = one();`).
- A question that loads before it says yes (`local_sale_erp_on()`, `pg_dashboard_workspace_rights()`), an answer kept in a static, `function_exists('x')`, `defined('X')`.
- A driver loaded by name has what its loader has; `pg_api_panel_require('scopes')`, `ws_part('job')` and `pg_widget_load('menu')` load what the word says. `ws_part()` counts as the module: `tests/workspace_parts_test.php` reads its doors.
- A guard for a module `functions.php` loads itself (`function_exists('lang')` in `waf.php`): the line also runs before the general load. Every other guard for a module of `includes/fn/` counts as a gap, code outside a function like any other.
- The names of a route or panel table run from `api_run()` and `pg_panel_dispatch()` with that table's file loaded.
- `function &name()` by its own name on every PHP version: from 8.1 the `&` is a token of its own.

## What does it not follow?
- An answer in an array (`$ready['ok']`), a second variable, what a function fills by reference, a load inside a closure that another function runs. Put the `require_once` at the call: a second one costs nothing.
- The 64 places read and right (`functions_manifest_load_test_known()`) only become fewer: a line that is loaded now fails too.
- A name built without a shared beginning, a name in the database, code in `data/`.

## Where does a load go?
- Of the ERP `includes/erp/bootstrap.php` first: a file of the ERP ends the request without its gate. The same holds for `includes/api/` (`auth.php`, `db.php`, `response.php`): use the loader there is (`ws_report_ai_api_load()`, `pg_assistant_permission_load()`), never the file alone.
- Of the Workspace's API files `includes/workspace/api.php`, of the translations `pg_tr_load()`: one file of a family alone leaves the next function without its own.
- Of a module that may be off, or on a visitor's page, under the condition the call asks (`if ($receipts) { require_once …; }`).
- Never in a page type's layout template (`includes/templates/custom_form.php`): Generate Layout and the classic layout converter read its text, and take the line for the site's own code. `render_layout()` loads for them.
- A loader that may say no loads first when its answer is an array (`pg_passkey_ready()`, `ws_record_site_reader()`).

## A test's own process stands in for the module and now stops with "Cannot redeclare"?
The call loads the real file beside the stand-ins. `pg_test_stand_in_files()` (`tests/helpers/stand_in_files.php`) loads the named file once as empty before them; a test that evaluates the source takes its `require_once` lines out.

Related: docs/memory/core/function-file-every-path.md, docs/memory/core/functions-manifest-load.md
