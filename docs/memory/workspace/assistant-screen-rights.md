---
name: assistant-screen-rights
description: Whose rights decide the panel screens an assistant's talk links and find_screen offer, and the shape the user row must come in; everybody was offered an administrator's (#17616)
module: agent_guide_panel, panel_screens
---

## Whose rights are used?
- The asker's own, never the application owner's. `ws_talk_screens_of()` (`includes/workspace/assistant_talk_screens.php`) reads the account by id with `pg_agent_guide_panel_account()`, so the panel screens are the ones the same person's Ctrl+K list offers. A disabled account is offered none.

## In which shape must the row come?
- `pg_agent_guide_panel_user()` takes a raw `SELECT * FROM user` row (`user_id`, `user_role`, `user_manage_*`) and gives `validate_user()`'s shape: the yes/no and the integer rights as booleans. `pg_panel_search_viewer_gates()` reads only that shape: a stored `'no'` is a non-empty string and would pass its loose comparison.
- Never `pg_load_user_row()`'s row: it renames the columns (`id`, `role`, `manage_*`) and has no create pages or visitors right.

## What does a missing role give?
- Nothing. `pg_agent_guide_panel_user()` answers null for a row with no id or no role (`user.user_role` may be NULL), and `pg_panel_search_viewer_gates()` closes every gate for a user with no role. Cast to a number, a missing role is 0, the administrator's.

## What was wrong? (#17616)
- The talk gave `pg_load_user_row()`'s row to `pg_agent_guide_panel_user()`: no `user_role`, so a Manager or a basic user of the Workspace was offered links to screens that answer Access denied. The PHP log said `Undefined array key "user_id"` and `"user_role"`. The screens checked their own rights, so names and links showed, never records.

## Tests?
- `tests/assistant_screen_links_test.php` with `tests/helpers/assistant_screens_run.php`: each role and each single right against the signed-in person's list; `tests/agent_guide_panel_test.php`: a missing role.

Related: assistant-screen-links.md, api/agent-guide-panel.md, core/load-user-row-rights.md
