---
name: limited-role-panel-hunt
description: Bug hunt of the panel as people of limited role meet it (content, orders, contacts, calendars, forms, designer, manager), 2026-12-22: what was fixed, what read clean, what was left
---

## What was the area?
- Seven sandbox accounts, each walked in a browser through its own day: dashboard, main menu, search, bell, the lists it may open, a record from list to saved, Workspace, own account.

## What was fixed (PR #17926)?
- Dashboard: My goals and Work line stood on the dashboard of a contacts, calendars or forms person with nothing they may count. Both cards now have their own gate in `pg_dashboard_v2_gate()` (`goals`, `pipeline`): out when no metric, or no step of any line, is open to the person. Test: `tests/dashboard_v2_limited_role_cards_test.php`.
- Campaigns list: "SMS is not set up" sent a role 3 person to Settings, which opens to a manager and above; it now ends in "A manager can fix this." for them.
- Import Submitted Forms and Add programme: a person with the forms right and no form folder met a select with nothing in it. `pg_form_picker_empty_reason()` (`includes/fn/submitted_form_import.php`) gives the reason under the select.

## Which rule follows for a new card, warning or select?
- A card made of parts with gates of their own needs a gate that is open when one part is.
- A text naming a Settings screen says who opens it when a role 3 person reads it: `lang('A manager can fix this.')`.
- A select filled by folder rights says why it is empty.

## What read clean?
- Main menu, Ctrl+K, bell, File Manager menus, empty tables, the edit screens saved unchanged for every account, the greeting's contact count (own groups only), the dashboard's card gallery, the Workspace as a role 3 member (Today, a public channel, tasks, board, calendars, notes, flows, tables, decisions).

## What was not walked?
- Calls, mail and the assistants of the Workspace (not set up on the sandbox), and the marketplace and ERP screens.

Related: docs/memory/ui/main-menu-entry-gates.md, docs/memory/core/permission-columns.md
