---
name: search-boxes-merge-proposal
description: Proposal of the search boxes census (2026-12-22): one window for the panel's and the Workspace's Ctrl+K, one server list of record kinds, what stays apart, sizes, what needs the owner's word
module: panel_screens
---

## What is proposed, in short?
- One search window drawn by one script, and one server list of record kinds. The two actions, `backend_search` and `ws_palette`, stay: each keeps its own access rules and its other readers (`search-boxes-merge-census.md`).

## What is shared, whose way wins, and how big is it?
1. **The match (small).** `ws_ref_search()` asks its text columns through `pg_list_search_where()`, the panel's way: it already folds I/ı in every panel list. Both find a contact by the full name (the panel: `command-palette-full-name.md`). This is the fix of #17646 and needs no merge.
2. **The fold (small).** `ws_fold()` calls `pg_list_search_fold()`, the same rule written twice; `lower()` in `workspace_palette.js` becomes `pgFoldTR()`. The marks then need a fold that keeps the length: `pgFoldTR()` drops U+0307.
3. **The window (one step).** The dialog, field, list, keys, marks, group headings and states of `workspace_palette.js` become one panel script that takes its source, its filters and what a choice does. The Workspace's way wins: a listbox with arrows, a kind named in words, marked words. From the panel come the waiting sign and the failure's words (`pgPanelSearchFailText()`). The Workspace moves onto it first and changes nothing a person sees but the waiting sign.
4. **The panel on that window (one step; two if the toolbar frame needs its own).** `#SearchBox` and its part of `backend.src.js` go. Kept: chips as the first group, Load More, the settings chip that opens after the window closed, the toolbar's `target=_parent`.
5. **Record kinds (several).** `ws_record_kinds()` (`refs.php`) grows into the one list: columns, address, the panel's own kinds; `search.php` and `ws_ref_search()` read it; `TYPE_META` goes and the server sends the address. The strict scope of the panel wins in a search. A tag already written keeps resolving as today (`ws_refs_resolve()`). One step for each few kinds; the ten shared ones first.
- Order: 1, 2, 3, 4, then 5. Each step is of use if the next is never made.

## What stays apart, and why?
- Messages, decisions, tasks, notes, people, commands and "Only in #channel": they need a member and often an open channel.
- The panel's score and pages against the Workspace's groups of eight: a score across messages and records has no common measure. "Show all" for a group can come later.
- "Form": a form page and a submission are two records; the one list names them apart.
- The external API's answer (`ws_api_search_hit_schema()`) does not change.

## What needs the owner's word?
- The panel's box looks and works as the Workspace's: kinds as headings, the first line active and Enter opening it (today Enter does nothing).
- Grouped by kind, or best match first as today. Suggested: chips, then the best matches as one list with the kind's name on each row; headings only once a kind is picked.
- What stands before typing: the last search with its results (#8996), or the last five searches. Suggested: the last search kept, the five under an emptied field.
- Whether the Workspace's box also finds screens and settings, and the panel's box the Workspace's things for a member. Suggested: the first yes, as the last group; the second only on a picked kind, since every letter would read the messages too.
- Then on a Workspace screen, whether the top bar's field opens the Workspace's box; today it opens the panel's.
- A manager no longer finds an administrator's account in the Workspace's search.

## What was not checked?
- No sandbox was opened and no speed measured. Everything is read in the code; the sizes are guesses.

Related: docs/memory/ui/search-boxes-merge-census.md, docs/memory/ui/command-palette-ranking.md, docs/memory/workspace/workspace-text-fold.md
