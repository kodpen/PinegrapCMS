---
name: workspace-parts
description: includes/workspace/parts.php: the parts of the Workspace module a screen outside it loads for one question (ws_part()), their doors, how a part is changed, the test that proves its file list
---

## What is a part?
- The Workspace's `bootstrap.php` is about 330 files, 41 MB without OPcache.
- The assistant's tools and kinds are not in it (`workspace-assistant-load.md`), nor 40 other files (`workspace-files-apart.md`).
- A screen outside the module that asks one thing calls `ws_part('<name>')`, which loads only the files of that part (`ws_parts()`): `member` (is the person in it), `library` (folder list), `dashboard` (greeting, figures, card gates), `assistant` (can Pinegrap AI or Claude work here), `connections`, `flows_card`, and `job` for the general job (`workspace-part-job.md`). 0.3 to 12 MB each (PR #20025).
- A part names its doors, the functions a caller may use. Both a part and the whole module can be loaded in one request, in either order.
- The panel's frame has its own file (`frame-file.md`); a screen that does Workspace work loads `bootstrap.php`.
- Left out of `bootstrap.php`: `notes_enex`, `notes_keep`, `notes_html`, `notes_notion`, `notes_onenote`. `workspace_notes_import.php` loads the five; `ws_screen_config()` the last two.

## How is a part changed?
- `tests/workspace_parts_test.php` follows every call, constant and callback name from the doors through the module and names the file a part lacks: add it to the part's `files`, in `bootstrap.php`'s order. It also fails a listed caller that uses a function that is no door.
- A new caller is added to the list in that test.

## What goes wrong?
- `function_exists('ws_x')` no longer says that the module is loaded, only that `ws_x()` is there. Code that needs the module requires `bootstrap.php` without asking (`pg_ai_boot()`, `pg_content_proposals_workspace()`, `pg_design_ai_workspace()`, the assistant permission files did ask).
- A screen that used the module only because another function had loaded it loads it itself (`connections.php`).

## What still loads the whole module?
- The dashboard's cards other than Flows (one request asks for all, and the assistant's card needs nearly every file), the "Workspace" button of a product, offer, group, contact or user (its drawer's settings), the settings search (it draws the Workspace's own panes), the editor.

Related: docs/memory/workspace/frame-file.md, docs/memory/platform/request-memory-limit.md
