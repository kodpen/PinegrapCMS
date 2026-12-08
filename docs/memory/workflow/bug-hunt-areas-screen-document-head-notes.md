---
name: bug-hunt-areas-screen-document-head-notes
description: Second hunt of screen-document-head-notes (bug-hunt-areas-11, 2026-12-08, #14386): My Notes' head, a channel note's Edit window, a Data table's head; what it fixed, what read clean
---

## What was the area?
- `screen-document-head-notes` of `bug-hunt-areas-11.md` (DH2, DH3): My Notes' card head (`drawHead()` in `workspace.js`), a channel note's Edit window (`edit()` in `workspace_channel_notes.js`), a Data table's head (`pg_wtable_head.js`), all on `pg_doc_head.js`. The first hunt: `bug-hunt-document-head-notes.md` (#12404).
- Opened on a sandbox at 1,440, 1,024, 800 and 390 px, light and dark: My Notes empty, a new note, a 100- and a 200-character title, the head's ⋯ on a phone, Pin, Lock; a note shared in a channel and its Edit window (typed, a failed save, Escape while unsaved, rename, the phone's ⋯); a Data table new, with two columns, two rows (one long), renamed in the head, its ⋯.

## What did it fix? (PR #14386)
- My Notes' head renamed a note past the title's 200 characters: head and sheet showed the whole name, the server kept 200 and the rest was gone on the next visit. The head's field takes the title's limit (`nameMax`).
- On a phone, a channel note's Edit opened with nothing to undo: ⋯ held only Undo and Redo, both off, so the focus stayed on ⋯, and Escape went past the open menu and asked to discard the note. The head hears the menu's keys on ⋯ too.
- Pin in My Notes' head pinned the note, but ⋯ still said "Pin" and, pressed again, unpinned it. The head is drawn again once the pin changed.
- Lock in My Notes' head locked the note and ended its shares, but ⋯ still said "Lock" and the shares line still named the channel. A lock reads the open note again; locked behind a closed lock, the note stays open with Unlock and no shares.

## What read clean?
- No PHP warning in the HTML and no console error on any screen or state.
- The Edit window's dim Save, "Unsaved changes", "Could not save" with the reason, the confirm on Escape and on Close; rename and Escape in the name field.
- A Data table's rename (form post, "Saved" after the page came back, the 120-character limit), its ⋯ rows, the phone's Filter line.
- My Notes' Back only under 1,024 px, the phone shape, the meta and state.

## What was left?
- My Notes' ⋯ repeats Share's three rows (share with a colleague, share in a channel, make a channel) beside the Share button; `note-document-head.md` names only "Make a channel" among its own rows. Left as it stands: which rows ⋯ keeps is the head's rule, not a fault.
- A Data table's page on a phone keeps the shell's back arrow on a line of its own above the head: decided (`ui/document-head-back.md`).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/workspace/note-document-head.md
