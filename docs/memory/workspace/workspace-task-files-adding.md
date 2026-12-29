---
name: workspace-task-files-adding
description: How a sent file joins a Workspace task and leaves it (#17579): ws_task_save add_files and files_out, the full description refused before the file is posted, a file that arrives while words are written
module: ws_task_files
---

## How does a file join a task?
- Posted in the task's channel (`ws_attach`, `ws_library_attach`), then `ws_task_save` with `add_files` (ids): the server puts the tags at the end of the description as it is stored then (`ws_task_files_tagged()`), other fields of that request are not read. From JavaScript: `PGWsTaskCover.tag()`.
- Never send back a description read before the upload: words somebody changed while the file was on its way were overwritten.
- "Add a file" of the task page takes several files at once (`chooseFile()`) and sends them one after another, each tagged before the next goes; one that fails or is too large is named in its toast and the others go on. Before, the chooser took one file, so two photos from a phone took two rounds (#23249).

## What when the description is full?
- `task_id` beside the file (and `task_files`, how many of the same drop went before) lets `ws_task_file_send_refusal()` refuse it before it is posted: "The description is full: the file's tag does not fit." Before, the tag was cut at the 8000th character and the file stood only in the channel.

## What when the page has moved on?
- Another task opened meanwhile: the file is tagged on its own task all the same, and a toast says so.
- The description or a note being written (`.is-writing`): the page is not drawn again under it. `lateFile()` gives the tag to the task the page holds and `withLateFiles()` to the description saved next.

## How does a file leave a task?
- Its tag is taken out of the description: the page names it in `files_out` and `ws_task_refs_without_files()` takes it off the records the form still holds. A file a note tags stays. Before, it stayed in "Files" for good, as "Files" has no way to take one off.

Tests: `tests/ws_task_files_test.php`, `tests/workspace_task_read_test.php`, `tests/workspace_task_cover_menu_test.php`.

Related: docs/memory/workspace/workspace-task-files-cover.md, docs/memory/workspace/workspace-task-files-card.md
