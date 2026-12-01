---
name: settings-maintenance-tools
description: The maintenance tools as one list read by the old System Status widget and Site Settings' Tools row; who may press what, the row's lines, its closed line, its own ids
module: maintenance_tools
---

## Where is the list?
- `includes/fn/maintenance_tools.php`: `pg_maintenance_tools_facts()` reads, `pg_maintenance_tools_list($facts, $role)` builds the lines in the widget's order (failed check, warnings, tools, healthy checks, Storage, Notifications on this device). Test: `tests/maintenance_tools_test.php`.
- The widget (`includes/dashboard/widgets/widget_2.php`) draws it with `pg_maintenance_tools_widget_html()`, unchanged to the eye. A tool added to the list shows in both places.

## What does the Tools row hold?
- After Storage in the pane and the registry (`pgset-tools`, with search words). Lines (`pg_maintenance_tools_row_lines()`): Database table scan, Server caches, CA certificate bundle, Clean Up, Storage, Notifications on this device, and Web Server Rules / Write Permissions only while their Fix is offered to this person.
- Closed line (`pg_maintenance_fold_tools()`): the names of lines in warn or fail (a Fix offered, a missing CA bundle), asking for attention; else "Nothing to do".

## Who may press what?
- As the endpoints ask: table scan, cache clear and Clean Up a manager; Fix of the rules file and of write permissions, and the CA bundle's Update, an administrator. The button is left out for anyone else; the line stays.

## Why are the row's ids different?
- The Site Settings dialog opens over the old dashboard. The widget keeps `purge_cache`, `database_deep_check_state`, `push_widget_row` and the rest; the row's are `pgset_tool_<action>`, `_state`, `_result`, `_message`.
- One delegated handler in `backend.src.js` runs any `[data-pg-tool]` button; `pg_health_job()` finds the parts from the pressed button's id, then redraws the widget if it is on the page. The notification line is painted by class (`.pg-push-row`, `.pg-push-note`).
- The row's buttons are `type="button"` with `no-submit`: nothing posts with the pane's Save.

Related: docs/memory/ui/settings-maintenance.md, docs/memory/plans/maintenance-tools-home.md
