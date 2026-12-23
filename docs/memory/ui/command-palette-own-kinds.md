---
name: command-palette-own-kinds
description: The record kinds only the panel's Ctrl+K box finds (menus, calendars, campaign profiles, styles, regions, short links): ws_panel_record_kinds(), who finds each, rows left out, how to add one
module: panel_screens
---

## Where is it said how they are searched?
- In `ws_panel_record_kinds()` (`includes/workspace/refs.php`), beside `ws_record_kinds()` and in its shape: `menu`, `calendar`, `email_campaign`, `style`, `common_region`, `design_region`, `login_region`, `short_link`.
- Per kind: `role` (the last role its screens open to), `module` (the feature switch), `address`, `search` (`from`, `id`, `title`, `names`, `exact`, `people`, `detail`: the column shown under the name).
- `ws_searched_record_kind($kind)` reads either list; `ws_record_address()`, `ws_record_module_on()`, `ws_record_search_where()` and `ws_record_search_scope()` go through it.
- `pg_panel_backend_search()` asks them all in one loop and names no table or address of theirs.
- A style's address depends on its type: `address` holds one per value of the column `address_by` (custom, system, else the Page Styles list).

## Why a list of their own?
- Every list of the Workspace (its search, the # list, the pickers of record columns, `GET /workspace/search`, the tags) is built from `ws_record_kinds()` or held to it by a test. A kind put there would be asked for a tag, a right, an API scope and a change.

## Who finds what?
- Administrators and designers: all eight. Managers: calendars, campaign profiles and short links. The User role: none, also with the right to calendars or campaigns.
- Calendars only while the Calendars feature is on.
- What is typed is matched as it stands: "#2024" is part of a name here, not the number 2024 as with the shared kinds.

## Which rows are left out?
- In `ws_record_search_scope()`: a short link without a name and one in the Recycle Bin. Its screen refuses it ("This short link is in the recycle bin…"), and the box offered it until PR #18215.
- A campaign profile that became a flow, for an account taken out of the Workspace's team: its address leads to the flow, which answered "Access denied" (PR #18215). Everyone else still finds it and comes to the flow.
- A style in the Recycle Bin has no row in `style`, so nothing is needed for it.

## How is a kind added?
- An entry in `ws_panel_record_kinds()`, its case in `ws_record_search_scope()` (without one nothing is found), its place in `pg_panel_search_types()`, its name in `pg_panel_search_kind_names()`, its icon in `RESULT_ICONS` (`pg_panel_search.js`).
- Pinned by `tests/panel_own_record_kinds_test.php`, which runs `pg_panel_backend_search()` itself with a stand-in for the database.

Related: docs/memory/ui/command-palette-records.md, docs/memory/ui/command-palette-ranking.md, docs/memory/workspace/workspace-record-kind-search.md
