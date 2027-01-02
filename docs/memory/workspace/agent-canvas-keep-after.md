---
name: agent-canvas-keep-after
description: An agent's canvas version is kept only over the version it was checked against; a save made meanwhile answers 409 instead of being buried (bug hunt agent-canvas-save)
module: image_editor
---

## Which writes are kept only over the version they read?
- The edit route and the motion route (`ws_api_canvas_edit_keep()`), a placed stock photo, an svg drawn again (`ws_api_canvas_new_version()`) and Pinegrap AI's `edit_canvas` (`canvas_ai.php`).
- Each passes the version it checked to `pg_image_editor_canvas_keep()` as `$after`, which hands it to `pg_file_versions_add()`.

## How is it held?
- `pg_file_versions_next_no($max, $after)` (pure): with `$after` > 0 the new number is `$after + 1` only while the newest is `$after`, else 0 and nothing is written. Two writes against the same version both get `$after + 1`; the unique key `idx_file_version (file_id, version_no)` refuses the second. 0 for `$after` keeps the old rule (over whatever is newest).
- A refused keep: the route answers 409 `conflict` with the newest version when one came in (`ws_api_canvas_keep_failed()`), else 503; the assistant is told "The canvas changed since … Read it again with read_canvas."

## What when a person saves the canvas in the Workspace?
- Put replaces the message's file by a new one (`ws_message_file_replace()`). Its versions go on after the old file's newest (`$from` of `pg_file_versions_add()`, `ws_canvas_keep()`), so the version an application read before no longer fits and its write answers 409. Counted from 1 again, `version: 1` fitted both and the person's words were covered (#24405).
- The other way round: `action: canvas` answers `file_id` and `version`, the panel puts them in the save's address (`opened`, `version`), and `as=replace` is refused ("This file was changed meanwhile…") when `ws_file_edit_stale()` finds another file or a newer version. The editor stays open: the canvas can still be sent to a channel. A save naming neither is not checked.

## Why?
- The version was checked at the start of the request and the write took `MAX(version_no) + 1` at the end. A person's Artifact Canvas save landing in between (a stock photo's download takes seconds) was buried under the agent's version made from the older document, and the agent's answer said nothing.

## And a person's Save in the Artifact Canvas?
- Held the same way since #16055 (`ui/image-editor-canvas-save-conflict.md`): the editor sends the version it opened, and a save over a newer one asks instead of burying it.
- Undo of an agent's edit and a version put back (`canvas.php`, `canvas_card.php`) write the file's pixels first and still add over the newest.

## Tests?
- `tests/image_editor_versions_test.php`: `pg_file_versions_next_no()`, `pg_image_editor_canvas_stale()`, `pg_image_editor_canvas_conflict()`. The keep, the 409 and the unique key need a database and were not run in a unit test.
