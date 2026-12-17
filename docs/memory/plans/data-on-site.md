---
name: data-on-site
description: Plan (owner 2026-12-17): a Data table shown on a site page by a system widget, written from a site page under four site permissions, and Data moved out of the Workspace; steps DT1-DT14
priority: 5
---

## What is it for?
- Owner (2026-12-17, agent channel messages 3095 to 3118): `workflow/decisions-made-product-246.md` (shown and written on the site), `workflow/decisions-made-workspace-76.md` (out of the Workspace).
- The schema, as the owner allowed it: `workflow/decisions-made-schema-75.md`.
- Parts: `plans/data-on-site-access.md` (DT1-DT3), `plans/data-on-site-widget.md` (DT4-DT6), `plans/data-on-site-endpoint.md` (DT7-DT9), `plans/data-on-site-move.md` (DT10-DT13).

## What holds for every step?
- A table is closed to the site until whoever manages it opens it. Nothing reads or writes a table for a site visitor but through `pg_data_site_may()` and the columns its rules open.
- No use lowers the safe level: what one tool or game wishes is met inside these rules or not at all.
- Rows keep their store (`cells`, 5,000 a table, `workspace/workflow-tables.md`): no MySQL JSON function, no new index, no renamed `ws_` table, function, route or tool.
- A row written from the site starts no flow, sends no webhook and notifies nobody unless the table's rules say so; they start off.
- New files are of the Pinegrap Artifacts family (`core/artifacts-family-licence.md`). Functions in `includes/fn/data_site.php`, `data_view.php` and `data_tables.php`, each named in its topic file's `module:`.
- Texts through `lang()` and `_sdT()`, Turkish by `tools/tr_add.php`.

## The steps (claim as `[plan:data-on-site] DT1 — …`)
The plan's holder marks lines `free`; a line without the word waits. A `free` line that says "after" is given out once the steps it names have landed.

- DT1 (S) `free` the migration step and the baseline, `pg_data_site_may()`, the row scope, the rules' check, a removed user. Tests red first; the step rerun twice.

- DT2 (M) `free` after DT1 and DT11 (the same screen): the Share window's "Site access" tab and its save. Screen check.

- DT3 (S) `free` after DT2: site access in the API and MCP.

- DT4 (M) `free` after DT1: `data_view.php`: the description's check, the site reader, the SVG chart and the HTML table. Tests red first.

- DT5 (M) `free` after DT4: the widget's kind, renderer, ghost and preview. Screen check: a page signed out and in.

- DT6 (M) `free` after DT5, the same script: the widget's panel. Screen check.

- DT7 (M) `free` after DT1: `data_rows.php`, the token, `start`, `list`, `mine`, the limits. Tests red first.

- DT8 (M) `free` after DT7: `add`, `update`, `delete` under the rules. Tests red first.

- DT9 (S) `free` after DT8: the page's script `pg_data.js`. Screen check: a page that adds, changes and removes its own row.

- DT10 (S) `free` the gate `pg_data_enabled()` and who asks it. Tests.

- DT11 (M) `free` after DT10: the screen and its actions with the Workspace off. Screen check.

- DT12 (S) `free` after DT11: the main menu row, slot 31.

- DT13 (S) `free` after DT10: the API module alone.

- DT14 (S) after all: close-out, by the architect: topic files in `workspace/`, `designer/`, `ui/` and `waf/`, a `data-on-site-overview.md`, the plan's five files deleted.

Related: docs/memory/plans/data-on-site-access.md, docs/memory/plans/data-on-site-widget.md, docs/memory/plans/data-on-site-endpoint.md, docs/memory/plans/data-on-site-move.md
