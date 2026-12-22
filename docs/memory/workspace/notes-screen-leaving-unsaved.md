---
name: notes-screen-leaving-unsaved
description: My Notes keeps the open note while its save fails (savedToLeave() before another note, New note, My highlights, Import); deleting another note keeps its save (#13140)
---

## What happens when another note is picked while the save fails?
- The open note stays, with its words, its state ("Unsaved changes" / "Could not save") and, on a conflict, its "Keep mine" / "Load theirs" box; the toast says why. Nothing else opens until the note is saved.
- `savedToLeave()` in `startNotes()` (`assets/js/workspace.js`) runs `save()` and answers false while `dirty` is still set on an editable note. `save()` itself still resolves on a failure (its own catch sets `dirty` back and shows the error).

## Which actions wait on it?
- `openNote()` (a row, a tab, a shared group's first note; unless `fresh`, which a reload after a conflict or a delete uses), New note (`startNew()`), My highlights, Import in the bar's ⋯, and the lock button of a closed locked folder.
- `openNote()` answers a promise of whether the note opened (false: not saved, or refused).
- Share, To channel, attaching files and Claude's lines still save first and go on: they keep the note open.

## And deleting another note?
- `removeNote()` stops the pending save timer only when the deleted note is the open one; deleting another note from its row's ⋯ leaves the open note's save to run.

## And leaving the page?
- What was typed in the last second is sent as the page goes (`sendBeacon`). After a save that failed (`unreached`) the browser asks first.

## Why?
- Typed words were lost: `save()` resolved on a failure, so the caller opened the next note and the first one showed its old text again (issue #13140, hunt #13138); fixed by #13154.

## Where is it tested?
- `tests/workspace_note_list_test.php` (`test_workspace_note_list_screen_keeps_words_link_focus`) checks the calls in `startNotes()`.

Related: docs/memory/workspace/note-document-head.md, docs/memory/workspace/notes-screen-opening.md
