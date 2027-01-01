---
name: workspace-channel-reads-api
description: CA12 (#9790) channel reads (api_channel_reads.php): GET /workspace/channels/{id}, its files, board and eras, the Markdown export (REST only), channel_id on the tables list
---

## Which routes are there?
- `api_channel_reads.php`, scope `workspace:read` (the board `tasks:read`: `workspace/workspace-api-tasks-scope.md`), each channel read through `ws_api_channel_or_404()` (the panel's `ws_can_read_channel()`, Claude's key also by `claude_access`): a channel the owner may not read is 404.
- `GET /workspace/channels/{id}` (`WorkspaceChannelDetail`): `ws_channel_detail()` cut to what Channel info shows every reader: `channel` (WorkspaceChannel), owner, member and agent counts (their lists: `/members`, `/agents`), guests with an open share, eras count, pinned message id, Decisions and open-task counts, discussion, the owner's scheduled messages here, `reading_as_staff`, and the `can_*` flags.
- Its `open_items`: the open items line's list (`ws_channel_open_items()`); whose answer each waits for follows the caller: `workspace/channel-open-items-line.md` (OI2 #9827).
- `GET …/files`: the Files tab's rows (`ws_channel_file_rows()`, shared with `ws_channel_files()`), newest first, 300 a page with a cursor, as `WorkspaceMessage`; a message the reader deleted for themselves is left out.
- `GET …/board` (`WorkspaceChannelBoard`): `ws_channel_board()` with the tab's filters, `label` and `figure` included as the panel's `ws_channel_board` action passes them; a discussion or a guest's room has no board (`ws_channel_board_available()`): 404. The four groupings: status (own columns), person, date, label.
- The board's answer (GB1 of the Workspace API catch-up): `figures` (open, week, overdue, done) and `figure`; a column has `count` and `stage` (`WorkspaceChannelBoardStage`: id, status, tone, `work_limit`; id null on a board with no own column; null outside "By status").
- A card (`WorkspaceChannelBoardCard`) is a task as the Board draws it: `stage_id`, `labels` (WorkspaceTask's shape), `cover` (the card-sized picture's address the panel shows), `files_count`, `notes_count`, `checklist_done`/`_total` (`ws_task_progress()`), `field_line` (fields "On the card", as on `WorkspaceTask`), `start_date`, `blocked_by`, `parent` (an id).
- `blocked_by` holds only tasks on the board and only "By status" (`ws_channel_board_with_links()`); empty otherwise. `ws_channel_board_task_card()` carries `parent` for it.
- `GET …/eras` (`WorkspaceChannelEras`): `ws_channel_eras()` newest first, the current conversation's start and count as the panel's list counts it, `can_clear`. Clearing and renaming are CA14's.
- `GET …/export` (`WorkspaceChannelExport`, `'mcp' => false`): `ws_channel_export_collect()` and `ws_channel_export_markdown()`, the drawer's range rules (422 for a bad date naming from or to, 422 above 5,000 messages), written in the audit log as the drawer writes it. The Markdown comes back as text in JSON, not as a file download.
- `GET /workspace/tables?channel_id=`: only that channel's own tables (`ws_api_wtables_of_channel()` over `ws_wtables_reached()`), 404 for a channel the owner cannot read.

## What does a reader not get?
- A guest's last seen only for a manager of the channel (`seen` null otherwise), as in Channel info. The rest of the panel's detail (summary, switches, watch, customer, mail, sales quote) is left out: summary and switches are CA13's routes, the customer has `/customer`.

## Which PR?
- #9790, CA12 of the channel API comparison (`api-panel-coverage-channels.md`); the board in today's shape, GB1 of plan workspace-api-catch-up.
