---
name: main-menu-load
description: What the panel's header and main menu may load on every page (no whole module for a row or a count), moving a function into frame.php, how the load was measured
module: output, messages_area
---

## What is the rule?
- The panel's frame (`output_header()`, `output_menu()`, the header's Settings button) runs on every panel page. To draw a row, its count or a gate it loads only a small file holding what it calls, never a whole module (Workspace's `bootstrap.php` is about 250 files).
- A screen loads the whole module for its own content, after its gate says yes. A caller that used a module function only because the frame had loaded the module loads the module itself.
- Why: the owner said some panel pages load slowly (2026-11-29). The Workspace module cost 170 ms with no opcode cache, 25 ms with a warm one and about 30 MB, on every panel page of every 2026.11.0 site, Workspace on or off.

## Where does the Workspace part live?
- `includes/workspace/frame.php`: what it holds, who loads it, which callers load the module themselves: `workspace/frame-file.md`; the Communication row's unread count: `workspace/frame-file-unread-count.md`.
- Moved in #12412 (header, menu), #12433 (Settings button's gates, Communication's mail check), #12465 (Communication's unread count).

## How is a function moved into the frame file?
- Read its call closure from the code (calls, their calls, constants, names a `function_exists()` guard in the frame file asks) and move it word for word; each old home and the module's bootstrap require the frame file.
- Search `function_exists('<moved name>')` outside the module: a guard that stood for "the module is loaded" now answers yes too early, and one whose function is gone answers no without an error.
- The gate requires the frame file, not the module; each caller that got the module from the gate loads it after the gate says yes.
- Red first in `tests/panel_frame_workspace_test.php`, a process with `functions.php` and the frame file alone; what it checks: `workspace/frame-file.md`.
- Faults met: a constant left behind (`WS_NOTE_MAX`); `ws_viewer` taken for "the module is loaded".

## How was the load measured?
- Files: a shutdown probe (`auto_prepend_file` or the sandbox's untracked `data/config.php`) counting `get_included_files()` and those under `includes/workspace/`, per address, on one database served by `development` and by the branch.
- Time and memory: the CLI with no opcode cache and with a warm opcache file cache; a web server's shared cache not measured.
- Same output: the panel smoke (`workflow/panel-smoke-check.md`) with the Workspace off and on (`UPDATE config SET workspace_enabled = 1`), each answer compared with development's after dropping digits, tokens and nonces; then, with a mailbox, the Communication row's count, the dashboard's Incoming e-mail card, Site Settings › E-mail and Incoming e-mail.
- `tools/test.php` runs all tests in one process, which hides a missing require: only the separate-process test and the smoke show one.

## What did it save?
- `view_orders.php`: about 740 files, 248 of the Workspace, about 190 ms and 21 MB, before; about 490 files, 2 of the Workspace (`access.php`, `frame.php`), about 55 ms and 4 MB, after; Workspace on or off, with or without a mailbox.
- Of the menu's addresses, 4 still load the module with the Workspace off and 19 with it on, each for its own screen (the dashboard's Workspace cards, Incoming e-mail, the Workspace's screens).

## What is still open?
- `functions.php` loads every module on every request: 407 files, about 295 ms with no opcode cache, 40 to 55 ms warm. Loading by feature would be a plan of its own (`core/functions-php-split-rules.md`).
- Forms, ERP, booking services and the Workspace count on every page (Orders and Products keep theirs a minute): a count that lags is a change a person sees, so not done.
- Whether PHP runs an opcode cache is not shown on System Status: the owner's to ask for.

Related: docs/memory/workspace/frame-file.md, docs/memory/ui/main-menu-counts.md, docs/memory/workflow/panel-smoke-check.md
