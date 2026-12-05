---
name: bug-hunt-areas-notes-screen
description: The bug hunt in the My Notes screen as redrawn by NR1 to NR3 (2026-12-04, #13138): two folder faults fixed, three workspace.js faults opened as issues and fixed by #13154, what read clean
---

## Which area was it?
- My Notes as redrawn by the plan notes-screen-redraw (#12253, #12280, #12295): `assets/js/workspace_note_list.js`, `assets/js/workspace_note_groups.js`, `includes/workspace/notes.php`, `includes/workspace/screen.php`. `workspace.js` and `backend.src.css` were held by #13125 and only read.
- The hunt after `bug-hunt-areas-my-notes.md`, which had fixed the folders during a search; the notes lock was left out (`bug-hunt-areas-notes-lock.md`).

## What was fixed?
- A folder shows its pinned notes first, but Move up, Move down and a drop before or after a row counted the place in `group_sort` order, where a pinned note can stand lower: Move down could leave a note where it was, and a note dropped under a pinned one went last. `positionBy()` and `stepNote()` now take the place as the folder shows it (`placeShown()`).
- The My notes count left out a shared note kept in one of the person's folders, which Shared with me leaves out too: it is now the loose notes plus each folder's notes as drawn.
- Tested in Node by `tests/workspace_note_groups_js_test.php`.

## Which issues were opened?
- All three fixed together by #13154 (`workspace/notes-screen-leaving-unsaved.md`, `workspace/notes-screen-opening.md`, `workspace/notes-list-focus-kept.md`).
- #13140: opening another note while the save fails drops what was typed (`save()` resolves on a failure); deleting another note stops the open note's pending save.
- #13141: `?note=` of a deleted note leaves the note card empty, with no fall back to `openFirst()`.
- #13142: the list's 30-second reload (and each save) takes the keyboard focus off a row to the page's start.

## What was read and found clean?
- On a sandbox at 1440 and 390 px, light and dark, 250 notes in two folders: the first note's card, the opening on the pinned first note, the phone opening on the list and a `?note=` opening the note with Back, a long title (cut on one line in the row and the head), a search with no match said in the list card, the Turkish texts of the list card (no key missing).
- `workspace_note_list.js`: `firstOpen()`, `nextOpen()`, the order and the folded sections, as `bug-hunt-areas-my-notes.md` found them.
- Shared-with-me rows are not draggable by design (`workspace-note-groups-screen.md`): Move to group places them.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-my-notes.md, docs/memory/workspace/workspace-note-groups-screen.md
