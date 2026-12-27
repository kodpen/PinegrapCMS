---
name: workspace-task-note-draft
description: The task drawer keeps a note or a description typed and not saved, per person and task in sessionStorage (workspace_task_drafts.js), and puts it back when the drawer opens that task again
---

## What becomes of a note typed in the task drawer and not sent?
- It is kept at every key and stands in the open note box when the drawer opens that task again, on a phone's sheet too; the focus stays where the drawer puts it. The text and its tags' names alone, no file.
- A note being changed comes back when its "Edit" is pressed again.
- A new writing box of the drawer uses `taskDraft()` of `workspace.js` (`kept`, `drop()`), and drops its text before the page is drawn again.

## And a description half written?
- The writing box opens again with the words (`takeUp()`, `workspace_task_read.js`). They count as changed, so "Cancel" gives them up and any row's save stores them, as for a box left open.
- `base` is the text they were written over. Files that joined the description meanwhile stay (`lateFiles`); any other change is said under the box: "The description was changed after you wrote this. Saving puts your words in its place."

## Where is it kept, and when does it go?
- `sessionStorage` key `pgws.draft.<person id>.<task id>`, parts `note`, `note-<note id>`, `description`. Nothing on the server.
- The newest 20 tasks (`LIMIT`), by a count that grows with every write; the oldest goes first. A full or refused store keeps nothing and says nothing.
- It goes when sent or saved, emptied, given up, with the tab, and when "Logout" of a panel screen is pressed (`backend.src.js`). A sign-out on the site's own pages leaves it to the tab: the Workspace drops another person's keys when it starts (`others()`).

## What still loses typed text there?
- The small one-line boxes of the page (a checklist item, a dependency's search, the time form). New task asks before it closes (`pgFormKeeper.guardWindow()`), the title is saved when it is left.

Tests: `tests/workspace_task_drafts_test.php`.

Related: docs/memory/workspace/workspace-task-page-under-chips.md, docs/memory/workspace/workspace-task-description-box-kept.md
