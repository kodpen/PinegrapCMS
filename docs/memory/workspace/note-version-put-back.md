---
name: note-version-put-back
description: When a Workspace note's state is kept as a version, and what putting an older version back does: the replaced text kept, the title with it, the source version held at the limit of 30, Keep mine
---

## When is the state before a save kept?
- `ws_note_version_worth()` (`includes/workspace/notes.php`, pure): the note has no version yet; the last was kept 600 s ago (`WS_NOTE_VERSION_GAP`); another person, another application or another connection (`workspace-note-changed-by-app.md`) wrote what it holds; the new text is under 60 % of the old; or the save replaces the note as a whole.
- A whole replacement is: a version put back; "Keep mine" after a conflict (`keep_before`), on the notes screen and in the card's window; a change an assistant proposed (`ws_change_write_note()`); an assistant's answer under its line (`ws_note_claude_deliver()`).
- A state equal to the newest version is never kept twice; going to and fro between two versions adds no copies.

## How is a put back known?
- The two screens name the version in the save (`version`), as the writing box may spell its markup differently from the stored text.
- Any other save whose text equals a kept version's, byte for byte (`ws_note_version_holding()`, SHA1, since the collation takes "a" for "A"), is one too: an application, the API, a phone. A save of the title alone counts when title and text both match.
- So typing back to exactly a kept version's text also keeps the state before it: harmless.

## What about the limit?
- 30 versions (`WS_NOTE_VERSIONS_KEEP`). `ws_note_versions_over()` drops the oldest, but holds the one just put back; the next oldest goes instead.

## What do the screens do?
- Notes screen (`showVersions()` in `workspace.js`): what is typed is saved first, then title and text are written in and saved at once; the toast comes only after that save. A failed first save leaves the note as it is. The open note is compared by its id, as the poll replaces the object when somebody else changes the note. Ctrl+Z takes back the text only, not the title.
- The card's Versions drawer sends title and body with the card's revision.

## Why?
- Symptom (#18492): a put back within ten minutes of the last version was an ordinary save by the same person, so the replaced text was in no version; the title stayed, unsaid.

## What was left?
- The same person's or the same application's other saves within ten minutes keep nothing in between, on purpose: the notes screen saves every second.

Related: docs/memory/workspace/workspace-notes.md, docs/memory/workspace/channel-note-card.md, docs/memory/workspace/workspace-notes-revision.md
