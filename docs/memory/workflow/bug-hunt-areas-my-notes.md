---
name: bug-hunt-areas-my-notes
description: The bug hunt in My Notes after its redraw (NR1 to NR3, night of 2026-11-29): the two folder faults fixed during a search, what was read clean
---

## Which area was it?
- My Notes after its redraw (NR1 to NR3, landed 2026-11-28): `includes/workspace/notes.php`, `assets/js/workspace_note_list.js`, `assets/js/workspace_note_groups.js`. `workspace.js` and `screen.php` were held by an open PR and only read.

## What was fixed?
- A search whose every match sits in a note group drew the folders with the notes and "No note matches." under them. `mine()` in `workspace_note_groups.js` now says so only when the search found nothing in My notes, in a folder or out of one.
- During a search a folder lists only the notes found, but a drop inside it and Move up / Move down sent the place counted among those few, and the server counts it among all the group's notes: D dropped before C in a folder A, B, C, D (search showing C, D) landed above A. During a search `positionBy()` now sends no place (a drop in the same folder does nothing; into another folder the note goes last) and the note's menu offers Move to group only.
- Tested in Node by `tests/workspace_note_groups_js_test.php` (a small stand-in for the page).

## Were any issues opened?
- None.

## What was read and found clean?
- `workspace_note_list.js`: the order picked in ⋯ (pinned first, the higher id on a tie), `firstOpen()` and `nextOpen()` against `notes-screen-opening.md`, the folded sections and the browser keys (per person for the note last open).
- `workspace_note_groups.js`: the closed folders, the shared and locked group questions before a move, the group order, New group in the list card's head.
- `notes.php`: access (`ws_note_access_of()`, a channel's note by its channel only), the list and the API page with its cursor, save with the stale check and pin, delete and its deletion rows, share and unshare (a group's share row refused), move to a channel and Copy to my notes, the text keys the two scripts read.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-note-groups-screen.md, docs/memory/workspace/notes-screen-opening.md
