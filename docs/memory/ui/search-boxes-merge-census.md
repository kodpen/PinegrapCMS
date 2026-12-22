---
name: search-boxes-merge-census
description: Census (2026-12-22) of the two Ctrl+K searches, the panel's and the Workspace's: doors, finds, parts, access, what is built twice, what differs for a reason or none
module: panel_screens
---

## Which files build each?
- Panel: `pg_panel_backend_search()` (`includes/panel/search.php`, action `backend_search`), chips in `includes/fn/panel_screens.php`, markup `#SearchBox` in `includes/fn/output.php`, script in `backend.src.js`.
- Workspace: `ws_palette_search()` (`includes/workspace/palette.php`, action `ws_palette`), records from `ws_ref_search()` (`refs.php`), window `workspace_palette.js`, look `.ws-palette-*` in `backend.src.css`.
- Other readers: dashboard "+ Pin" and "Only for" (`pg_dash_cards_personal.js`) ask `backend_search`; `ws_api_search()` (`api_day.php`) asks `ws_palette_search()`.

## Where does a person enter?
- Panel: Ctrl+K, the top bar's field, the magnifier (`#EnableSearch`), the site toolbar.
- Workspace: Ctrl+K on its screens (`start()` in `workspace.js` takes the key first), the channel header, `/search`, the main menu's Workspace list. There the top bar's field still opens the panel's box, its key hidden (`panel-shell-foot.md`).

## What does each find?
- Both: page, file, form, product, product group, offer, order, contact, user, booking. "Form" is a form page in the panel, a submission in the Workspace.
- Panel only: menus, calendars, campaigns, styles, regions, short links; chips for screens, settings and tools.
- Workspace only: channels, messages, decisions, tasks, notes, people, commands; ERP records, cart quotes, calendar events; "Create" lines (`ws_palette_creates()`).

## Which parts has each?
| Part | Panel | Workspace |
|---|---|---|
| Starts at | 1 letter, 280 ms | 2 letters, 300 ms |
| Order | score, `pg_panel_search_compare()` | by group, mostly newest first |
| More | 20 a page, Load More | 8 a group; mixed records 2 a kind; no more |
| Filter | none | kinds, "Only in #channel", `#` `@` `/` |
| A row's kind | icon only | group heading, count |
| Words marked | no | `marked()` |
| Keys | Tab; Enter does nothing | arrows, Enter; listbox |
| Before typing | last query and results | last 5 searches |
| Waiting | spinner | old lines stay, no sign |
| Failed | server's words; Load More again | server's words |
- Neither has a period, sort, export or row actions.

## Who may use it, and see what?
- Panel: every panel user; `pg_panel_search_scope_sql()` in each query, chips by `pg_panel_search_viewer_gates()`.
- Workspace: a member while the module is on (`ws_enabled()`, `screen.php`); each group asks its own screen's rule (`ws_can_read_channel()`, `ws_can_see_task()`), records `ws_ref_types()` and `ws_refs_resolve()`.

## What is the same and built twice?
- The window, delay, dropping of late answers, empty and failed states, row (picture, title, detail): `backend.src.js`, `workspace_palette.js`.
- The queries of the ten shared kinds: `search.php`, `ws_ref_search()`.
- The I/ı fold: `pg_list_search_fold()` and `ws_fold()`, `pgFoldTR()` and `lower()`.
- A record's address: `TYPE_META` in the browser, `ws_refs_resolve()` on the server.

## What differs for a reason?
- The Workspace takes Ctrl+K on its screens: it searches channels and records (comment in `screen.php`). No decision for two boxes was found.
- No key named on the top bar there: that key opens the other box (`panel-shell-foot.md`).
- "Only in #channel" and `/` need an open channel.
- Enter is stopped in the panel because it reloaded the screen (`command-palette-chips.md`); why it opens nothing was not found.

## What differs with no reason found?
- All of the table; the fields searched (a user's number, a product group's description only in the Workspace).
- A manager finds an administrator's account in the Workspace (a row with no link), not in the panel.
- Faults opened: #17645 (full name, fixed: `command-palette-full-name.md`), #17646 (I/ı in records), #17647 ("Only for").

Related: docs/memory/ui/search-boxes-merge-proposal.md, docs/memory/ui/command-palette.md, docs/memory/workspace/workspace-search-hunt.md
