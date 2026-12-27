---
name: workspace-file-by-number
description: A file is read and changed over the assistant and the API by whoever may open it on the site: which functions ask pg_file_open(), an answer others read, what a refusal says
module: file_open
---

## What is the rule?
- A file is read and changed over the assistant and the API by whoever may open it on the site. `pg_file_open()` (`platform/file-copy-chat-attachments.md`) is the one answer; `includes/workspace/file_readers.php` asks it for a Workspace viewer and decides nothing beside it.
- A change asks the folder's edit right and the design rule as well, as the file manager does.

## Which function does a new road call?
- `ws_files_opened($viewer, $rows)`: many rows at once (id, name, folder, attachment). `ws_file_ids_opened($viewer, $ids)`: by number. `ws_files_open_to_all($people, $ids)`: whether everybody opens all of them, for a channel's readers.
- Never one call a file in a loop: a list is read in one call, 50 tags cost what two do.
- The file is not in `bootstrap.php` (`workspace-files-apart.md`): `require_once` it in the branch that uses it.

## Where is it asked now?
- `ws_refs_resolve()`: every tag, its card, `read_record`, the record routes and a task's files rest on it.
- `ws_change_allowed()`: a proposed change, its approval, its undo, a flow's step.
- `ws_change_people_open()` and `ws_change_opened_by()` (`change_open.php`): the card of a change and a request's title, for managers too.
- `ws_bulk_match()`: a change of many files reaches, counts and names only these.
- `ws_ai_made_files()`: a file an answer made and that was moved since. `api_files_delete()` and the panel's search ask `pg_file_open()` / `pg_files_open()` directly.

## Why are there two measures for a read?
- In the person's own talk and their own API reads a read goes by `pg_file_open()` alone: the talk tells them nothing they cannot open in the browser, and nobody else reads it.
- An answer others read reaches people who may not open the file, so it asks more (`ws_files_opened()`): `ws_file_told_to_others()` (the asker edits the folder, or it is public, or the file is of the conversation the answer is written in), and for a file of a conversation or a note what `ws_answer_draws_on()` / `ws_note_assistant_reached()` lets that answer tell. Do not make the two one.
- A user (role 3) who may only view a file reads it in their own talk, not in a channel's answer, and changes it in neither.
- With a second person (`$viewer['both']`) both must open the file, except one of the channel they meet in.

## What does a refusal say?
- What is said of a number no file has: "There is no such record, or the person who asked may not see it.", and for a change that the record may not be changed. A tag shows "File", as any tag of a record the reader may not see.
- Only an asker who opens it alone hears that not everyone who reads the answer may see it (`ws_ai_record_refusal()`).
- Nothing tells anybody else that a file with this number stands in a closed place, so no count of files goes with a search (`ws_search_count_records()` gives none).

## Whose right counts?
- The person's of the request. Opening a channel for inspection on the screen gives an assistant's request nothing (`pg_file_open_inspects()`). A flow's run has its owner.

## Tests?
- `tests/workspace_file_readers_test.php`: six people over 25 kinds of place on each road, the lock open and closed, answers for others, the number of queries, and that each function still asks. A stand-in world that runs `ws_refs_resolve()` from its source needs `ws_files_opened()`.

Related: platform/file-copy-chat-attachments.md, workspace/workspace-file-address-gate.md, workspace/workspace-files-apart.md
