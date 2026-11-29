---
name: panel-page-load
description: Plan (owner 2026-11-29: some panel pages load slowly): the panel's frame stops loading the whole Workspace module; steps PL1, PL2, PL2b, PL2c, PL3
priority: 6
---

## What is asked?
- Owner (2026-11-29, agent channel, through k1's request 3666): some panel pages already load slowly. Said when a fix would have loaded `seo.php` on every panel page (#12342).
- Which screens he means is not known: asked of him, with the Performance Log's slowest rows; a step is added when they are in.

## What was measured? (architect, 2026-11-29, cloud container, PHP 8.3)
- Every request loads `functions.php`: 407 files, 11,603 functions; 295 ms with no opcode cache, 40 to 55 ms with a warm one (the CLI's file cache; a web server's shared cache not measured).
- The whole Workspace module (`includes/workspace/bootstrap.php`): 250 files, 6,074 functions; 170 ms more with no opcode cache, 25 ms with a warm one, about 30 MB of memory.
- PL2 (#12412) took it out of `output_header()` and `output_menu()` (`includes/fn/output.php`): they load `includes/workspace/frame.php`, 0.6 ms. Whole pages did not get faster: three more places of the frame load the module on every panel page of every 2026.11.0 site, Workspace on or off (`panel-page-load-steps.md`).
- The menu's other modules cost about 1 ms each. Orders and Products keep their count a minute; Forms, the Workspace, ERP and booking services are counted on every page.

## What must it never do?
- Change what a person sees: a row, its count, the quick note, the list, a card, a settings pane, each gate.
- Leave a caller without its function: a screen that used a `ws_` function only because the frame had loaded the module loads the module itself (the fault of #12342, the other way round).
- Let a part vanish without an error: outside the module 133 `function_exists('ws_…')` guards stand in 61 files, and one whose function is gone answers no.
- Add a table, a column or a setting.

## Which steps? (tests red first; each waits for the one before it: the same files)
- PL1 (S) the Workspace's `information_schema` reads go through `pg_schema_has()`, a `$recheck` through `pg_schema_forget()`. A guard test fails on a direct read in `includes/workspace/`.
- PL2 (M) the header and the menu load one small file of the Workspace, `frame.php` (what they call, and what those call), not `bootstrap.php`, which loads the same file. Its test, in a process of its own: `tests/panel_frame_workspace_test.php`.
- PL2b (M) the Settings button's two gates and the Communication row's mail check load `frame.php`; what they call moves there, and the callers that got the module from them load it themselves. Words: `panel-page-load-steps.md`.
- PL2c (M) the Communication row's unread count loads `frame.php`. Words: `panel-page-load-steps-2.md`.
- PL3 (S) close-out: the rule (the panel's frame loads no whole module for a row or a count), how a function is moved into `frame.php` and how the load was measured, to `ui/main-menu-load.md`, named by `ui/main-menu-overview.md`; this file and its two steps files deleted.

## What is not covered?
- `functions.php` loading every module on every request: 16 MB of source, five times the 3 MB of the split (`core/functions-php-split-rules.md`). Loading by feature is a plan of its own, after the smoke.
- A count kept a minute for Forms, ERP and the Workspace: a count that lags is a change a person sees.
- Saying on System Status whether PHP runs an opcode cache: the owner's to ask for.

Related: docs/memory/plans/panel-page-load-steps.md, docs/memory/workflow/panel-smoke-check.md, docs/memory/ui/main-menu-overview.md, docs/memory/release/schema-probe-rules.md, docs/memory/core/functions-php-split-rules.md
