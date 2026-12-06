---
name: notes-list-focus-kept
description: My Notes' list keeps the keyboard focus over its redraw (each 30 s, a return to the tab, a save): focusSpot() / focusBack() in workspace_note_list.js, data-note-id on every row (#13142)
---

## When is the list drawn anew?
- `drawList()` in `startNotes()` (`assets/js/workspace.js`) empties the list card and draws every row again: on the reload every 30 s, on each return to the tab (`visibilitychange`), after each save of the open note, on opening a note.

## What happens to the keyboard focus?
- Before the list is emptied, `PGWsNoteList.focusSpot(list, document.activeElement)` tells where the focus stands; after the redraw, if the focus fell to `<body>`, `focusBack()` puts it on the same place with `preventScroll` (`keepListPlace()` keeps the scroll).
- The place: a fold button by what it folds (`aria-controls`: a section, an own folder, a shared folder); else the row (`data-note-id`) or folder (`data-group-id`) holding the focus, with the control's place among the row's or folder's focusable ones (the row's ⋯).
- A control gone after the redraw: the row or folder itself. The note gone: no focus moved. Focus outside the list (the writing box): untouched.
- Every row carries `data-note-id` (`drawItem()`), Shared with me included; `workspace_note_groups.js`'s rows set it too.

## Why?
- A keyboard or screen-reader user lost their place within 30 s: the focus went back to the page's start (issue #13142, found by the hunt #13138); fixed by #13154. `refocus()` in `workspace_note_groups.js` does the same after a move.

## Where is it tested?
- `tests/workspace_note_list_test.php` runs `focusSpot()` / `focusBack()` in Node against a stand-in DOM and checks the calls in `drawList()`.

Related: docs/memory/workspace/workspace-notes-list-layout.md, docs/memory/workspace/workspace-note-groups-screen.md
