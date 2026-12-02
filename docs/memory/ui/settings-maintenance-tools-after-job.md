---
name: settings-maintenance-tools-after-job
description: After a job the Tools row is read again (pgSettingsModal.refresh()) and shows fresh facts; not with an unsaved change; a Fix that worked answers in the dialog's notice
module: maintenance_tools
---

## What does the row show after a job?
- Its fresh facts: a button inside the dialog's pane makes `pg_health_job()` read the pane again through `pgSettingsModal.refresh()` (after the widget's redraw), kept at its scroll and open rows, then writes the answer into the fresh line. Since #12819's hunt; before, "Update" on the CA bundle answered "118 root certificates (before: …, 121)" beside a line still reading 121, and a done Fix stayed filled and pressable.
- `refresh()` reads nothing while the pane holds an unsaved change, a request is in flight or the dialog is closed: then only the answer opens, the facts stay old.
- A Fix that worked takes its line out (Web Server Rules, Write Permissions are drawn only while their Fix is offered): the answer goes to the dialog's notice at the top. Test: `tests/settings_maintenance_tools_refresh_test.php`.

## Why not patch the line in place?
- The job's own answer does not carry the line's facts, and whether a Fix is still offered is the list's decision (`pg_maintenance_tools_row_lines()`); reading the pane asks the same code that drew it. The widget is redrawn whole for the same reason.

Related: docs/memory/ui/settings-maintenance-tools.md
