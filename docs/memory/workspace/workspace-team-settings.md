---
name: workspace-team-settings
description: Departments and Team members in Site Settings (Team and working hours) and on Workspace Settings: shared checks and writes, field names, old anchors, Who is in the team
---

## What moved, and what stays on the old screen?
- PR #8721 (SW2a): the Departments card (`pgset-ws-departments`, each department in a drawer) and the Team members card (`pgset-ws-people`) are in Team and working hours. `pg_settings_legacy_anchors()` maps `ws-departments`, `ws-people`, `ws-defaults` to the new cards.
- "Who is in the team" was an info card on the old screen; its text is the Team members card's footnote, and the choice is the switch "Not in the team" in a member's drawer.
- The Working calendar followed (SW2b): [[workspace-holiday-settings]]. With it the category's card linking the old screen (`pgset-ws-team-screen`) went: nothing of the team part is left to link.

## How are the team members drawn?
- One list row each (`ws_settings_person_row_html()`): the avatar, the name, the line `ws_team_fold_person_line()` gives ("Designer · the company's working week", or the hours and days when either differs from the working week; "No job title" without one), the grey pill "Not in the team" on one taken out, and Edit (only the pencil under 576 px).
- Edit opens the member's drawer `pgset-ws-person-<id>` (`ws_settings_person_drawer()`): Job title, Hours a day, Working days, the switch "Not in the team"; every field carries `form=` and keeps its name `ws_people[<id>][x]`; the pane's Save writes them, "Done" closes it. A refused hours box opens that drawer again (`pg_settings_drawer_refused()`).
- A drawer the viewer cannot change says why: under its title "This person's role is above yours, so their fields can only be read here." for a higher role; under the switch "Nobody takes themselves out of the team." in one's own (#12442: the fields were disabled with no word, and looked editable).
- Five rows stand in the pane (`ws_team_fold_people_cut()`), then "Show all N" opens `pgset-ws-people-all`, where a row's Edit opens the member's drawer over it. Before #12350 the pane held a table with a field in every cell, laid out as blocks under 576 px.

## Where are the checks and writes?
- `includes/workspace/team_settings.php` (PR #8721): `ws_settings_candidates()`, `ws_settings_people_check()` (pure: rank rule, hours, nobody takes themselves out, default stored as 0) and `ws_settings_people_write()`, `ws_settings_department_check()` / `_save()` / `_archive()`, and the markup `ws_settings_department_fields()` and `ws_settings_person_drawer()`, which take a callback naming each field.
- The Site Settings category calls them (`ws_dept[id][x]`, `ws_people[id][x]`, the pane's save); the old screen's forms are gone (PR #8931).
- A department's row counts its people with `ws_team_fold_department_people()` ("1 person", "3 people"). Its drawer's Colour field carries `style="--bs-control-min-height: 36px"` and the members table `mt-0`: the panel sets `--bs-btn-input-*-min-height` to 0, so the field drew 10px wide, and a panel rule gives `.table` a 3rem top margin (#12442).
- A department's save replaces only the rows of people in the team (`ws_settings_department_replaced_where()`): somebody taken out of the team keeps their departments for their return. Its row counts and names only the people in the team (`ws_settings_department_in_team()`), as its drawer ticks them. Before PR #14296 every save deleted the others' rows and the row counted them.
- Own department after a move: `department-split-hunt.md`.
- A disabled account (`core/user-disabled.md`) is not in the team (`ws_team_condition()`) nor in Team members (`ws_settings_candidates_condition()`), PR #14296.
- The category's save (`workspace_team.save.php`) checks team rows, the pressed department and the defaults before it writes anything; a refusal is marked on its field. An archive refused after the writes is a warning.

Tests: `tests/settings_workspace_team_test.php`, `tests/workspace_settings_input_test.php`, `tests/workspace_team_people_test.php`.
