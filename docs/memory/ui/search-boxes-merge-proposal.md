---
name: search-boxes-merge-proposal
description: Proposal of the search boxes census (2026-12-22): one window for the panel's and the Workspace's Ctrl+K, one server list of record kinds, what stays apart, what the owner decided
module: panel_screens
---

## What is proposed, in short?
- One search window drawn by one script, and one server list of record kinds. The two actions, `backend_search` and `ws_palette`, stay: each keeps its own access rules and its other readers (`search-boxes-merge-census.md`).

## What is shared, whose way wins, and how big is it?
1. **The match (small).** `ws_ref_search()` asks its text columns through `pg_list_search_where()`, the panel's way: it already folds I/ı in every panel list. Both find a contact by the full name (the panel: `command-palette-full-name.md`). This is the fix of #17646 and needs no merge.
2. **The fold (done).** `ws_fold()` calls `pg_list_search_fold()`. In the browser the marks fold through `pgFoldTR()` (`search-window.md`).
3. **The window (done).** One panel script, `pg_search_window.js` (`search-window.md`); the Workspace's box stands on it.
4. **The panel on that window (done).** `pg_panel_search.js` (`command-palette.md`).
5. **Record kinds (done).** `ws_record_kinds()` (`refs.php`) is the one list of columns and addresses of the ten shared kinds, with the panel's strict scope (`workspace/workspace-record-kind-search.md`); the panel's own kinds stand beside it in `ws_panel_record_kinds()` (`command-palette-own-kinds.md`).
6. **The panel's screens in the Workspace's box (done).** Its last group, `workspace/workspace-search-screens.md`.
- Order: 1, 2, 3, 4, 5, then 6. Each step is of use if the next is never made.

## What stays apart, and why?
- Messages, decisions, tasks, notes, people, commands and "Only in #channel": they need a member and often an open channel.
- The panel's score and pages against the Workspace's groups of eight: a score across messages and records has no common measure. A group reads on by itself ("Show more", `workspace/finding-old-things-hunt.md`).
- "Form": a form page and a submission are two records; the one list names them apart.
- The external API's answer (`ws_api_search_hit_schema()`) does not change.

## What did the owner decide?
- One window: the panel's box looks and works as the Workspace's, screens and settings first, the best matches as one list under them, the last search kept; the Workspace's window finds screens and settings as its last group (`workflow/decisions-made-product-279.md`).
- Not asked: whether the panel's box finds the Workspace's things for a member, and whether the top bar's field opens the Workspace's box on its screens; it opens the panel's.

## What was not checked?
- No sandbox was opened and no speed measured. Everything is read in the code; the sizes are guesses.

Related: docs/memory/ui/search-boxes-merge-census.md, docs/memory/ui/command-palette-ranking.md, docs/memory/workspace/workspace-text-fold.md
