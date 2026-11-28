---
name: panel-page-load
description: Plan (owner 2026-11-29: some panel pages load slowly): the Workspace's schema probes use the cached probe, the panel's header and main menu stop loading the whole Workspace module; steps PL1 to PL3
priority: 6
---

## What is asked?
- Owner (2026-11-29, agent channel, through k1's request 3666): some panel pages already load slowly. Said when a fix would have loaded `seo.php` on every panel page (#12342).
- Which screens he means is not known: asked of him, with the Performance Log's slowest rows; a step is added when they are in.

## What was measured? (architect, 2026-11-29, cloud container, PHP 8.3, no database)
- Every request loads `functions.php`: 407 files, 11,603 functions; 295 ms with no opcode cache, 40 to 55 ms with a warm one (the CLI's file cache; a web server's shared cache not measured).
- Every panel page of a person who may use the Workspace, while it is on, loads the whole module on top (`includes/workspace/bootstrap.php`): 250 files, 6,074 functions; 170 ms more with no opcode cache, 25 ms with a warm one, about 30 MB of memory.
- Two places load it, both in `includes/fn/output.php`: `output_header()` (the rights, for the quick note and the calendar link) and `output_menu()` (the row, its count, the list's shell, the pinned My Notes row). The list's data is asked for only when the panel opens.
- They call `ws_ready()`, `ws_rights()` (`access.php`), `ws_inbox_unread_count()` (`notify.php`), `ws_side_screen()`, `ws_side_markup()` (`nav.php`), `ws_notes_ready()`, `ws_notes_menu_pinned()`, `ws_notes_quick_markup()` (`notes.php`); on a Workspace screen also `ws_viewer()`, `ws_side_payload()`, `ws_side_inline()`.
- The Workspace reads `information_schema` itself, once a request each: 37 reads in 21 files, `ws_ready()` and `ws_notes_ready()` on every panel page, and none through the cache file of `pg_schema_has()` (`release/schema-probe-rules.md`).
- The menu's other modules cost about 1 ms each. Orders and Products keep their count a minute; Forms, the Workspace, ERP and booking services are counted on every page.

## What must it never do?
- Change what a person sees: the row, its count, the quick note, the list, the pinned row, each gate.
- Leave a caller without its function: a screen that used a `ws_` function only because the frame had loaded the module loads the module itself (the fault of #12342, the other way round).
- Add a table, a column or a setting.

## Which steps? (tests red first; each waits for the one before it: the same files)
- PL1 (S) the Workspace's `information_schema` reads go through `pg_schema_has()`, a `$recheck` through `pg_schema_forget()`. A guard test fails on a direct read in `includes/workspace/`.
- PL2 (M) after `panel-smoke-check.md` SM1 has landed, so the smoke opens every screen: the header and the menu load one small file of the Workspace (what they call above, and what those call), not `bootstrap.php`, which loads the same file; a Workspace screen has loaded the module itself. Every caller of a `ws_` function outside the module is read for its own `require_once`.
- PL2's test, in a process of its own: the frame of a page that is not the Workspace's includes no other file of `includes/workspace/`. The PR gives the load time before and after.
- PL3 (S) close-out: the rule (the panel's frame loads no whole module for a row or a count) and how it was measured to `ui/main-menu-load.md`, named by `ui/main-menu-overview.md`; this file deleted.

## What is not covered?
- `functions.php` loading every module on every request: 16 MB of source, five times the 3 MB of the split (`core/functions-php-split-rules.md`). Loading by feature is a plan of its own, after the smoke.
- A count kept a minute for Forms, ERP and the Workspace: a count that lags is a change a person sees.
- Saying on System Status whether PHP runs an opcode cache: the owner's to ask for.

Related: docs/memory/plans/panel-smoke-check.md, docs/memory/ui/main-menu-overview.md, docs/memory/release/schema-probe-rules.md, docs/memory/core/functions-php-split-rules.md
