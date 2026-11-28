---
name: settings-team-tidy
description: Plan: Site Settings › Team and working hours (Workspace) as folded rows, the member table as list rows with a member's drawer, steps ST1 to ST4
priority: 6
---

## What is asked?
- Owner (2026-11-21): every old settings screen made modern. This pane is four open cards; the scan left "the member table overflows a phone, label weights" (`settings-scan-findings.md`). Drawn: `ui/settings-last-panes-drawing.md`, boards A and D.

## What is there today? (`includes/settings/workspace_team.php`, 198 lines, read 2026-11-28)
- `pgset-ws-departments`: a row a department with Edit (`ws_settings_department_drawer()`), "New department".
- `pgset-ws-people`: a table with a field in every cell (Team member, Job title, Hours a day, Working days, Not in the team), rows from `ws_settings_people_rows_html()` in `includes/workspace/team_settings.php`, names `ws_people[<id>][title|day_hours|workdays|excluded]`.
- `pgset-ws-defaults` ("Defaults"): Hours in a working day, Working days, "A task with no estimate counts as (hours)".
- `pgset-ws-calendar`: the days off and the calendar addresses, their drawers and named buttons, drawn when `ws_workdays_ready()`.
- Saved by `workspace_team.save.php` (121 lines).

## What must it never do?
- Change a field's or a button's name, id or value, a drawer's id, the save or what it writes; one Save a pane; card ids, anchors, search words stay (`workspace/workspace-settings-row-names.md`).
- Change who is in the team: every administrator, designer and manager unless taken out, a basic user by the Workspace right.
- Put `required` on a drawer field (`ui/settings-drawer-card-form.md`).

## Which rows, and what does each say closed?
- Departments: "5 departments · 1 in the archive"; "No department yet".
- Team members: "14 in the team", then "2 taken out of it" when any is.
- Working week (today's "Defaults"; the old name stays a search word): "8 hours a day · Monday to Friday".
- Working calendar: "11 days off this year · 1 calendar address read"; "No day off entered". No row while `ws_workdays_ready()` is false.

## How is Team members drawn open? (board D)
- List rows: the avatar, the name, one line (the job title or "No job title"; the hours and days when they differ from the working week, else "the company's working week"), the pill "Not in the team" on one taken out, "Edit" (a pencil button at 390 px).
- "Edit" opens the member's drawer `pgset-ws-person-<id>`: Job title, Hours a day, Working days, the switch "Not in the team"; the fields carry `form=` and are saved by the pane's Save; "Done" closes it.
- Five rows, then "Show all N" in the drawer `pgset-ws-people-all`, where a row's Edit opens the member's drawer over it (`ui/settings-assistants-long-lists.md`). Today's help sentence stays under the list.

## How are the other rows drawn open?
- Departments: today's rows as list rows, "New department" quiet with a plus.
- Working week: the three fields in one column, the days as today's day buttons, the link to the Working calendar row.
- Working calendar: "Days off" and "Calendar addresses" as groups of list rows, five then "Show all N"; "Add a holiday" and "Add a calendar address" quiet with a plus. Labels in the one label weight.

## Which steps? (one at a time; tests red first)
- ST1 (M) The fold: rows, lines and pills as pure functions in `includes/workspace/team_fold.php` with its test.
- ST2 (M) after ST1: Team members as list rows, the member's drawer, the row's line as a pure function, the cut and "Show all N".
- ST3 (M) after ST2: Departments, Working week and Working calendar opened; the scan's Team line deleted.
- ST4 (S) after ST3: close-out. `ui/settings-team.md`, the survey's lines corrected, this file deleted.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-last-panes-drawing.md, docs/memory/ui/settings-drawer-card-form.md
