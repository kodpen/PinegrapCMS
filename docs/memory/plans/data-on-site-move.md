---
name: data-on-site-move
description: Plan data-on-site, steps DT10 to DT13 in detail: Data tables out of the Workspace as automation flows were: the gate, the screen and its actions, main menu slot 31, the API module alone
---

## What is copied from automation flows?
- `workspace/automation-flows-decisions.md` and the files it names: on at every site behind the right only, no switch of its own, one gate, the `ws_` names kept, no schema.

## What is the gate? (DT10)
- `pg_data_enabled()` in `includes/fn/data_tables.php`: the tables are there. The Data screens, their actions, the API routes, the widget and `data_rows.php` ask it; `ws_enabled()` stays the gate of everything else.
- `pg_data_user_may()`: who reaches Data tables today, unchanged.
- Tests as `tests/automation_flows_gate_test.php`.

## How do the screen and its actions open with the Workspace off? (DT11)
- `workspace_wtables.php` opens through `ws_screen_gate($user, true)`, outside the Workspace shell as the Flows screen does (`workspace/automation-flows-screen.md`). Its panel actions pass `ws_action_switch_allows()` by a list `ws_wtable_actions_without_workspace()`.
- What lives in a channel is offered only while the Workspace is on: sharing with a channel, a channel's table and its card, a row added from a message. A table that holds such a tie shows it as a problem line, as a flow's box does (`workspace/automation-flows-workspace-boxes.md`).
- Screen check: the list and an opened table with the Workspace on and off, a phone's width.

## Which main menu row does it get? (DT12)
- Slot 31, "Data tables", in the Workspace row's category, under `pg_data_user_may()`; drawn by `pg_data_menu_row()`, its icon in `pg_menu_icon()` (`ui/main-menu-overview.md`, "A new row").
- `ui/main-menu-categories.md` is corrected in the same PR: it lacks slots 29 and 30.
- The Workspace's own Data entry stays where the Workspace is on.

## How does the API stay on? (DT13)
- `api_modules()` gets a `data` module when the Workspace is off and `pg_data_enabled()` holds, built as `includes/workspace/api_flows_alone.php` (`workspace/automation-flows-api.md`): the routes whose ids start `workspace.tables.`, `workspace.table_columns.`, `workspace.table_rows.`, `workspace.table_shares.`, their objects and events, under today's scopes.
- No route, object, event or tool is renamed.

Related: docs/memory/plans/data-on-site.md
