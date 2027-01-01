---
name: workspace-note-changed-meanwhile
description: The API's 409 changed_meanwhile for a Workspace note: the words that say what to do next, the field it names, a forward into a note (PR #24284)
---

## What does the API say when the note was changed meanwhile?
- 409 `changed_meanwhile` from `ws_api_note_changed_meanwhile()`, one place: who changed it, then "Read the note again and send your change with its new revision." (field `revision` or `base`).
- A forward into a note sends no revision: field `note_id`, "Send the request again." A save landing between its check and its write answered 422 before PR #24284.
- Why: the answer said only who changed the note, and an application sent the same change again.

Related: docs/memory/workspace/workspace-notes-revision.md, docs/memory/workspace/workspace-note-changed-by-app.md
