---
name: older-version-hunt
description: Bug hunt of going back to an older version (2026-12-23, #18482): snapshots, page revisions, collection items, canvas pictures, notes, flows; what was fixed, what read clean, what was left
---

## What was the area?
- A person goes back to an older version of something they changed. Versions are kept for: a page (`page_revisions`, and local snapshots in the browser), a collection item (`record_revisions`), a picture or canvas (`file_versions`), a Workspace note (`ws_note_versions`), a file replaced in a message (`ws_file_edits`), a flow (`ws_flow_versions`).
- None are kept for a shared component, a region, a theme's CSS, a Data table row or a file replaced in the File Manager. An e-mail design is a page and has its revisions.

## What was fixed?
- A local snapshot loaded and published put an old shared component back on every page over a colleague's change, unsaid; one the browser had no room for was lost, unsaid (`designer/page-revisions-history-panel.md`).
- Loading a page revision did not say what stays and what was deleted since (same file).
- The newest picture version restored after a change outside the Artifact Canvas opened flat (`image-editor-versions-restore.md`).
- Collection items: rows added since were deleted by the restore's save, answers to removed fields were dropped, both unsaid; revisions past the newest 50 were out of reach (`designer/collection-history.md`, `designer/collection-rows-delete-history.md`).
- An item restored over the API did not reach the translated pages (`api/api-form-submission-revisions.md`).
- Notes (#18492): a put back lost the text of the last ten minutes and left the title (`workspace/note-version-put-back.md`).

## What read clean?
- Tried on a sandbox: a pick list and a radio button keep a removed choice of a loaded revision; Compare and History of an item at 1440 and 390 px; the way back after a page's Load (Ctrl+Z).
- Read in the code: the API's page restore records the stored layout first and keeps settings and times; a canvas part put back and an agent's edit undone add a version; retention keeps the base rows; a message's replaced file and who sees it after a redaction; resuming a flow checks the owner's rights anew.

## What was left?
- A flow version brought back into the draft (API and MCP only) replaces unpublished changes, which are kept nowhere; `draft_rev` and the dry run are the only guard.
- After Load and Ctrl+Z, the page's next publish is still labelled "Restored".

Related: docs/memory/designer/page-versions-hunt.md, docs/memory/designer/collection-revisions-hunt.md, docs/memory/workspace/workspace-file-edits-hunt.md
