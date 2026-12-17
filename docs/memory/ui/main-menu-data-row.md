---
name: main-menu-data-row
description: Main menu row 31, Data tables (#15978): its place under Automation flows, its gate pg_data_user_may() with the Workspace on or off, the screen it lights, its icon
module: data_tables
---

## Where does the row sit?
- Slot 31, the next free one (29 Pick waves and 30 Chat taken), in the untitled block of `pg_menu_categories()`: Dashboard 0, Automation flows 26, Data tables 31, Workspace 23, the rest. Named "Data tables" (Turkish "Veri tabloları").
- Owner (2026-12-17, `workflow/decisions-made-workspace-76.md`): Data tables leave the Workspace as automation flows did, so the row follows row 26's pattern (`main-menu-automation-flows-row.md`).
- One screen, `workspace_wtables.php`: no panel, no count.

## Who gets it?
- `pg_data_menu_row($user)` (`includes/fn/data_tables.php`) returns the row's fields only where `pg_data_user_may($user)` holds: Data's tables are there (`pg_data_enabled()`) and the person is a member of the team (`ws_rights()`: roles 0-2 unless their profile leaves them out, role 3 with the Workspace right). Not the Workspace switch: the row shows with it off.
- `output_menu()` asks it once, beside `pg_flows_menu_row()`, before the Workspace row; the gate loads only `includes/workspace/access.php`, as the flows row's does.

## Which screen does it light?
- `workspace_wtables.php` marks row 31, or 23 where the row is not built.
- With the Workspace on, the Workspace list keeps its own "Data" entry (`ws_nav_groups()`, `includes/workspace/nav.php`), but on the Data screen the list no longer opens by itself while row 31 is drawn (`$ws_side_screen` cleared), as on the Flows screen.

## What is its icon?
- `pg_menu_icon('data')`: a table of three by three cells; on hover the last cell pops in filled (`data-m="pop"`, a move the stylesheet already had). Blue tile of the untitled block.

## How is it checked?
- `tests/data_tables_menu_test.php`: the place, the gate, the fields, the screen lit, the list's entry kept.

Related: docs/memory/ui/main-menu-categories.md, docs/memory/ui/main-menu-automation-flows-row.md, docs/memory/workspace/data-site-overview.md
