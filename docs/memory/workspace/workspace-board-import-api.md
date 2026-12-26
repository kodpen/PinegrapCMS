---
name: workspace-board-import-api
description: The Trello import in the external API: POST /workspace/board-imports stages the export with the choices, /{id}/run writes a batch a call; no MCP, the run lock
---

## Which routes bring a Trello board in through the API?
- `POST /workspace/board-imports` (`workspace.board_imports.create`, 201) and `POST /workspace/board-imports/{id}/run` (`workspace.board_imports.run`), both `workspace:write`, `dry_run`, `'mcp' => false` (an export is too large for a tool call; over MCP a board posted as a file is proposed with `workspace.changes.propose`, kind `board_import`). Code: `includes/workspace/api_board_imports.php`. Plan workspace-api-catch-up GB7.
- They call the panel's functions (`ws_board_import_trello_read()`, `_choices()`, `_columns()`, `_begin()`, `_batch()`, `_finish()`), so the New channel window's import and the API write the same channel.

## What does the first call take and answer?
- `board` is the export as a JSON object (re-encoded and held to `ws_board_import_bytes_max()`, else 413 `file_too_large`). The choices of "Check" ride in the same body: `lists` (list key => todo, doing, waiting, done), `members` (member key => user id, 0 nobody), `archived`, and the channel's `name`, `kind`, `topic`, `department_id`, `channel_members`, `color` (hex), `icon`.
- A list or member left out keeps the preview's guess; a key not on the board, `cancelled`, or a person the owner may not give tasks to is a 422 naming `lists.KEY` / `members.KEY` (`ws_api_board_import_request()`, pure). The 12-column count, a taken name (409 `name_taken`) and the department are checked before anything is staged.
- Answers the preview (`WorkspaceBoardImport`): `id` (the stage token), lists with the status and members with the `user_id` the import will use, `people`, labels, `fields` (key, name, type, on_card), `columns`, warnings.

## Where is the stage kept?
- The panel's stage folder (`ws_board_import_stage_board()`, shared with the upload) with `app` and `request` (the choices and channel fields) in `stage.json`, plus `app.txt`. A new create removes this application's stages that were never run (no `write.json`); the day sweep removes the rest.
- `ws_api_board_import_or_404()`: only a stage of the calling application and its owner is found; the panel's (no `app`) and another application's answer 404.

## How does the run go?
- Call until `done`: the first call makes the channel, columns and labels (`ws_board_import_begin()` inside `ws_api_as_owner()`, for the Site Log name), every call writes cards for `WS_BOARD_IMPORT_SECONDS`; the last one writes the summary line and removes the stage, so a later call is 404. Answer `WorkspaceBoardImportRun`: `channel_id`, `next`, `total`, `tasks`, `failed`, `comments`, `text`, `away`, `clashes_url` (only at the end).
- `run.lock` in the stage folder, `flock` without waiting: a second call of the same import answers 409 `import_running`. A dry run answers `begins`, `next`, `total` and takes no lock.

Related: docs/memory/workspace/workspace-board-import-trello.md, docs/memory/workspace/workspace-board-import-write.md, docs/memory/workspace/workspace-api-endpoint-rules.md
