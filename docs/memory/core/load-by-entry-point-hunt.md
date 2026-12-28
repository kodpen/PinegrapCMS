---
name: load-by-entry-point-hunt
description: Bug hunt of 2026-12-28, files that left the general load: the four paths that did less without a word, two that only looked so, what the load test reads since
---

## What did the hunt of the files loaded only where they are used find?
No call that ends in a fatal error: `tests/functions_manifest_load_test.php` already names those. Four paths found a file missing behind a `function_exists()` and left something out without a word (#22601):
- Saving or publishing a flow (`ws_step_assist_problem_list()`, `includes/workspace/flow_assist_box.php`): a ready instruction that works on a list's records, set to run as one job, was published. Only the box's panel loaded `flow_templates_assist.php`.
- A job that ended on a person's dismissal (`ws_assist_notes_ask()`, `assist_notes.php`): no rule was offered for the box's notes. `engine_ai.php` was there only in a request that had already asked a model.
- "Can't be deleted, it is used by" of a page style (`pg_style_holder_name()`, `includes/fn/style_usage.php`): a folder in the Recycle Bin read `pgbin_999_Summer`; it reads "Summer".
- The Maintenance scan's rows redrawn by Scan, Fix and Clean Up (`pg_maintenance_scan_may_open()`, `includes/fn/maintenance_scan_pane.php`): a manager outside the team was offered "Open the setting" of the Workspace, which then refused them. The screen itself had the registry loaded.

## Why did the load test not see them?
- It read a `function_exists()` guard only for `includes/fn/`. It reads one now for `includes/explorer/`, `includes/settings/` and `includes/translate/` too. Of the ERP, the Workspace and the API a guard may still ask whether the module is there, so the flow's fault is held by its own test only.
- `tests/silent_loads_test.php` runs each function in a process that has only its entry point's files.

## What looked like a fault and was not?
- The profit of an order whose marketplace line was cancelled (`includes/api/outbound/orders.php`): the function lacks `order_profit.php` when read alone, but putting the stock back announces it, which loads the ERP's API files first; the order is marked either way.
- The grey e-invoice badge of the order list: the real screen has its file.
- So a hit is tried through its real caller, the old code beside the new, before it is called a fault.

Related: docs/memory/core/functions-manifest-load.md, docs/memory/core/function-file-reader.md
