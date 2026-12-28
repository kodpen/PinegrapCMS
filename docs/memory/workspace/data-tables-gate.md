---
name: data-tables-gate
description: The one gate of Data tables, pg_data_enabled(), and pg_data_user_may(): Data on at every site whose four ws_wtable tables are there, with the Workspace off too; who asks it
module: data_tables
---

## What is the gate?
- `pg_data_enabled()` in `includes/fn/data_tables.php`, loaded everywhere: true once `ws_wtables`, `ws_wtable_columns`, `ws_wtable_rows` and `ws_wtable_shares` are there (`pg_data_tables()`, `pg_data_tables_present()` pure), read from the schema cache. No switch of its own: Owner (2026-12-17) moved Data out of the Workspace as flows were (`workflow/decisions-made-workspace-76.md`).
- `ws_enabled()` stays the Workspace's gate for everything else. `ws_wtables_ready()` answers with `pg_data_enabled()`, so every place inside the module that asked it asks the gate.

## Who may reach Data?
- `pg_data_user_may($user)`: the gate holds and the person is a member of the team (`ws_ready()`, `ws_rights()['member']`, never the switch): roles 0-2 unless their profile leaves them out, a role-3 user with the Workspace right (`manage_workspace`). Unchanged from the Data screen's `ws_screen_gate()`. Which table they reach stays `ws_wtable_access()` (`workflow-tables.md`).

## Who asks it?
- `workspace_recurring_job.php`: `ws_wtable_bin_purge()` on `ws_enabled() || pg_data_enabled()`, so binned tables and rows are deleted for good with the Workspace off.
- `includes/api/modules.php`: the `data` module, the table routes alone with the Workspace off (`data-tables-api.md`).
- The Data screen, `workspace_wtables.php`, through `ws_screen_gate()`'s `$data` flag (`data-tables-screen.md`).
- The bell, `pg_notification_off_lines_on()` and `pg_notification_off_line()`: a table shared with one or handed over (`wtable_shared`, `wtable_taken`) shows with the Workspace off and wakes the person's devices, its banner opening Shared with me (#16047, `automation-flows-bell.md`).
- Main menu row 31, `pg_data_menu_row()` through `pg_data_user_may()` (`ui/main-menu-data-row.md`). The Data widget: `pg_data_view_table()`, `pg_data_view_html()`, its renderer, and its panel's tables through `pg_data_user_may()` (`data-view.md`). `data_rows.php`: `pg_data_rows_answer()`, `pg_data_rows_add_repeat()` (`data-site-rows.md`).

## Where is it tested?
- `tests/data_tables_gate_test.php`: the four tables, no tables no gate, no switch asked, loaded everywhere, the recurring job's purge.
