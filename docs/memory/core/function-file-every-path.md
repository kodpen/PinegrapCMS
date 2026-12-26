---
name: function-file-every-path
description: A function's file is loaded on every path that calls it: where the load stands, what a load in a branch does to the other branch, what the test accepts, and the places mended on 2026-12-26
---

## Where does the load of a function's file stand?
- `require_once` stands in the branch that calls, before the call, or above that branch. A load in another `if` or in a loop leaves the path beside it with an undefined function: an error page.
- A second `require_once` of the same file further down costs nothing. Add it rather than reason that the first branch ran.
- A list that may be empty, a total that may be 0 and a loop that may not run are the usual ways past a load.

## What does the test accept?
- `test_a_module_apart_is_loaded_by_what_names_it` (`tests/functions_manifest_load_test.php`) reads every caller of a module `functions.php` does not load. A load counts in the call's own branch, above it, under an `if` whose every part the call's own `if`s ask again, or where the call asks for a variable that only the loading branch fills (`$told = null; if ($x) { require_once …; $told = …; } if ($told !== null)`; `file_loads_covers()` in `tests/helpers/file_loads.php`).
- It cannot follow a second variable, or one a function fills by reference. The 23 such places read and right stand in `functions_manifest_load_test_known()`; a new one gets the `require_once` instead of a line there.
- Code outside a function is read less strictly: a load in any branch before the line counts. The 28 places of that kind were read on 2026-12-26 and were right.
- Files outside `includes/fn/` (ERP, API, Workspace, root files) are not read by it: they are loaded in groups the reading cannot follow.

## What was at fault (#21557)?
- Cart (express order) and order preview, classic look: an applied gift card with a total of 0 gave an error page (`credit_in_totals.php`).
- Classic search results with Advanced search and no catalogue search: 100 results or more gave an error page (`classic_catalog.php`).
- A flow's Try on an e-mail to a contact group (`email_campaign_send.php`), and a list of products typed in the Workspace with a price like `99 TL` (`product_builder.php`), stopped with an error.
- Connections, Google reviews: every try answered "The address cannot be checked here", as `pg_curl_run()` refuses `check_address` while `includes/api/outbound/http.php` is not loaded.

Related: docs/memory/core/functions-manifest-load.md
