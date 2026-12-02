---
name: settings-maintenance-tools
description: The maintenance tools as one list read by the old System Status widget, Site Settings' Tools row and the new dashboard card's Fix and Tools link; who may press what, the ids
module: maintenance_tools
---

## Why do the tools live in Site Settings?
- Owner (2026-11-30): the old System Status widget's "Maintenance and tools" column had no place on the new dashboard, so people on it could not use them. Built in #12604 (list and row) and #12637 (card).
- Architect (2026-11-30): not on the card, whose face shows only failed checks (`workflow/decisions-made-product-41.md`); a tool living only on a dashboard is lost with the next one, while Site Settings is searched and opens over every screen.

## Where is the list?
- `includes/fn/maintenance_tools.php`: `pg_maintenance_tools_facts()` reads, `pg_maintenance_tools_list($facts, $role)` builds the lines in the widget's order (failed check, warnings, tools, healthy checks, Storage, Notifications on this device). Test: `tests/maintenance_tools_test.php`.
- The widget (`includes/dashboard/widgets/widget_2.php`) draws it with `pg_maintenance_tools_widget_html()`, unchanged to the eye. A tool added to the list shows in both places.

## What does the Tools row hold?
- After Storage in the pane and the registry (`pgset-tools`, with search words). Lines (`pg_maintenance_tools_row_lines()`): Database table scan, Server caches, CA certificate bundle, Clean Up, Storage, Notifications on this device, and Web Server Rules / Write Permissions only while their Fix is offered to this person.
- Closed line (`pg_maintenance_fold_tools()`): the names of lines in warn or fail (a Fix offered, a missing CA bundle), asking for attention; else "Nothing to do".

## How does the new dashboard reach them?
- The System Status card's head (`includes/dashboard/v2/page_status.php`) reads "Tools" beside "Changes": a link to `settings_maintenance.php#pgset-tools`, which the Site Settings dialog takes over. Left out when the row has no line for the person.
- Until #12637 a local `var moved` in `fromUrl()` (`backend.src.js`) shadowed the moved map, so a `settings_<pane>.php` link opened the page, not the dialog; `tests/settings_email_tabs_test.php` pins it.
- A check whose way out is a tool (Web Server Rules, Write Permissions) carries its Fix at the foot of its chip's panel, from `pg_maintenance_tools_fixes()`; a chip with a Fix opens a panel even without detail rows. Widget 2 passes no fixes, so its chips are unchanged.
- The Fix ids start with `pg_dash_tool_`; the answer opens under the button, the card is not redrawn (`pgHealthReload()` redraws widget 2 only).
- The greeting's deep database check line (`pg_dashboard_brief_deep_check()` in `includes/dashboard/brief.php`): on the new dashboard it names Tools in Updates and maintenance and offers the link; on the old one it still names the widget, with no link.

## Who may press what?
- As the endpoints ask: table scan, cache clear and Clean Up a manager; Fix of the rules file and of write permissions, and the CA bundle's Update, an administrator. The button is left out for anyone else; the line stays.
- Write Permissions offers Fix only while red or amber (folders or files refuse); grey (a scan cut short, nothing refusing) offers none.

## Why are the row's ids different?
- The Site Settings dialog opens over the old dashboard. The widget keeps `purge_cache`, `database_deep_check_state`, `push_widget_row` and the rest; the row's are `pgset_tool_<action>`, `_state`, `_result`, `_message`.
- One delegated handler in `backend.src.js` runs any `[data-pg-tool]` button; `pg_health_job()` finds the parts from the pressed button's id, then redraws the widget if it is on the page. The notification line is painted by class (`.pg-push-row`, `.pg-push-note`); the dialog calls `pg_push_refresh()` when a pane carrying it arrives (the page-load paint ran before it).
- The row's buttons are `type="button"` with `no-submit`: nothing posts with the pane's Save.

Related: docs/memory/ui/settings-maintenance.md, docs/memory/ui/dashboard-old-new-parts.md
