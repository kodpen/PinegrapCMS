---
name: workspace-task-files-cover-duplicate-api
description: GB5 task files as objects, POST /workspace/tasks/{id}/cover and POST /workspace/tasks/{id}/duplicate in the API/MCP (api_task_files.php): shapes, checks, what a copy keeps
module: ws_task_files
---

## What are a task's files in the API?
- `files` on `GET /workspace/tasks/{id}` and the task lists is a list of objects (`WorkspaceTaskFile`): id, name, kind (`ws_file_kind()`), size, picture, cover, `message_id`, `api_url`. Before GB5 it was the tagged file ids.
- The list is the drawer's "Files" (`ws_task_files_detail()`): tag order, a deleted or binned file left out, the name it was first sent with.
- `message_id` is the first non-deleted message carrying the file in a channel the owner reads, outside an earlier version of the conversation (`ws_task_files_messages()`, pure `ws_task_files_messages_pick()`). `api_url` is `GET /workspace/messages/{id}/file` for it (scope `workspace:read`). Both null when no such message, or the owner may not open the file.

## How is the cover chosen over the API?
- `POST /workspace/tasks/{id}/cover`, `file_id`: a picture the task tags, 0 back to the first picture (or the first product's), -1 none. It stores the value as given; the drawer's "Use as cover" keeps its toggle (`ws_task_cover_pressed()`).
- Both go through `ws_task_cover_check()` (site upgraded, `ws_can_edit_task()` else 403, a tagged picture else 422 on file_id) and `ws_task_cover_write()` (announces `workspace.task.updated` with changed `cover`). No new event.
- The API writes only when the choice differs from the stored `cover_file_id` (`ws_api_task_cover_changes()`, also the dry run's `changes`); the same choice again leaves `updated_at` and sends no event. Before, it moved `updated_at` and announced while the dry run said no change.

## How is a file added over the API?
- `POST /workspace/tasks/{id}/files` (PP5d), as the drawer's "Add a file", `cover` in the same call: `workspace/workspace-task-parts-assistants.md`.

## What does Duplicate over the API make?
- `POST /workspace/tasks/{id}/duplicate` reads `ws_task_duplicate_defaults()` as the panel's `ws_task_duplicate` does, turns it into a POST /workspace/tasks body (`ws_api_task_duplicate_body()`, pure) and calls `ws_api_tasks_create()`: same checks, dry run, card in the channel, `workspace.task.created`.
- The copy starts todo; its column is kept only while that column is a to do one. An archived label is left out (the create check refuses it). Body: optional `title`, `force`.
- The cover choice rides as the internal key `copy_cover`, written after creation; `copy_of` shows in the dry run's detail. The router passes only declared params, so a client cannot send either to POST /workspace/tasks.

Related: docs/memory/workspace/workspace-task-files-cover.md, docs/memory/workspace/workspace-task-duplicate.md, docs/memory/api/workspace-task-list-create-api.md
