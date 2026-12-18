---
name: note-document-head
description: A note's head is the document head (#12312): My Notes' card head, a channel note's Edit window and Write a note window; what each holds, Undo and Redo off the rows, Close asking
---

## Which note windows draw the document head?
- My Notes' note card (`drawHead()` in `startNotes()`, `assets/js/workspace.js`), a channel note's Edit window (`edit()`, `assets/js/workspace_channel_notes.js`) and the channel's Write a note window (`write()`, same file) build `pgDocHead.build()` (rule `ui/document-head.md`, code `ui/document-head-part.md`). Since #12312.
- `ws_screen_assets()` prints `pg_doc_head_includes()` before `workspace.min.js` on every Workspace screen but a record's (its drawer loads on demand and shows no channel note). Without `window.pgDocHead`, Edit opens the note on the notes screen.

## What does My Notes' head hold?
- Back (`notes_back`, hidden from 1024 px where the list stands beside it), the amber `bi-journal-text` tile, the name (the title, "Untitled note" when empty), the meta "Last changed by <name> · <time>", the state ("Saving…", "Saved · 2 min ago", "Unsaved changes", "Could not save" with the server's reason; none on a read-only note).
- The name is renamed in place by who may edit: it sets the title on the sheet and saves as typing there would; typing the title renames the head. The head's field stops at the title's 200 characters (`nameMax`, #14386). The large title field stays (`workspace-note-page.md`).
- Undo and Redo (who may edit) follow the writing box's history (`rich.watch()`); they left the row of tools.
- Faces (owner, then shares; `noteHeadFaces()`), Share (owner, once saved: its menu of today), "⋯" from `noteMenu()` through `PGWsNotePage.headMenu()`: Copy the link, Export as Markdown, Print and Delete (Leave for a shared note) take the head's places by `key`; Versions with its count; Pin, Lock, groups, Meeting transfer and Make a channel are the own rows. "Open the note" (`key: 'self'`) is left out. A new note not saved yet has no Share and no ⋯.
- Pin, Lock and Unlock draw the head again, so ⋯ says what the next press does; a lock reads the open note again (`refresh()`), a note locked behind a closed lock stays open with Unlock and no shares (#14386).
- The head is 46 px there (`.ws-nb-page > .ws-nb-doc-head > .pg-doc-head`), so its line meets the list card's head.

## What does a channel note's Edit window hold?
- A dialog with no foot (`headWindow()`): tile, name (renamed in place, the same as the Title field), state, Undo and Redo, "Save" (dim until a change), Close. Save keeps the window open; the state says "Saved", no toast. Write a note takes the same head: `write-note-window.md`.
- Close, Escape or a press outside ask while unsaved (`cn_close_unsaved`, "Discard the changes") through the Workspace's confirm dialog (`kit.ask()`), from the dialog's `hide` event.
- A stale save still shows "Load their version" / "Keep mine" in the body; loading refills the box and clears the state.
- Tests: `tests/workspace_note_head_test.php`.
