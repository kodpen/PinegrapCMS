---
name: workspace-task-board-events
description: workspace.task.updated (changed[]) and workspace.board.changed (a column, label or task field made, changed, moved, removed), start_date and parent in task payloads, the board stamp, the Trello hush
---

## What does workspace.task.updated tell?
- A task changed in a way the narrower task events do not tell. `changed` lists the names, in the order of `ws_task_updated_names()` (`includes/workspace/task_events.php`): title, description, start_date, due_date, priority, channel_id, blocked_by, cover, ticks.
- Status, people, column, labels and field values keep their own events (`status_changed`, `assigned`, `column_changed`, `labels_changed`, `fields_changed`); a change of those alone sends no `updated`.
- Announced with `ws_task_updated_announce($task_id, $changed)`, which reads the task back and does nothing for an empty list. Scope `tasks:read`.

## Which writes announce it?
- `ws_task_update()` (tasks.php): `ws_task_changed_names($task, $clean)` lays the cleaned values on the row; a date is compared as `YYYY-MM-DD`, empty and null alike. Estimate, department, due time and reminder are not listed.
- `ws_task_link_add()` / `_remove()` (task_links.php): `blocked_by`, only when a link was written or deleted. `ws_task_links_set()` (the API's blocked_by) calls them with `$announce = false` and sends one event for the whole list.
- `ws_task_cover_set()` (`includes/fn/ws_task_files.php`, "Use as cover"): `cover`.
- An item of the task's own checklist ticked or cleared (`ws_task_check_set()`, task_work.php): `ticks`.

## What does every task payload carry now?
- `ws_task_event_payload()` adds `start_date` (null for none) and `parent` (the task whose checklist item it was made of, null for none) to every `workspace.task.*` event, `note_added`'s `task` too. Fields and samples: `includes/workspace/webhook_payloads.php`.

## What does workspace.board.changed tell?
- `channel_id`, `part` (column, label, field), `action`, `id`, `by`. Actions per part: `ws_board_changed_parts()`: a column or a field created, updated, moved, deleted; a label created, updated, archived, restored (labels are never moved or deleted). `channel_id` 0 is a label of the whole team, which a subscription narrowed to a channel group never hears. Scope `tasks:read`.
- Announced by `ws_board_changed_announce()` from the column writes (channel_stages.php), the label writes (labels.php) and the task field writes (task_fields.php). The five default columns written by the first change are not announced on their own.

## How does a client see that the board went stale?
- `ws_channel_board_stamp()` (channel_board.php), carried by `ws_sync` while the Board tab is open and by `GET /workspace/sync` as `board`: the tasks' count and newest `updated_at`, plus the whole rows of the channel's columns, of its labels and the team's, and of its task fields (labels and fields keep no change time).
- Before GB3 a renamed column, a new label or a field did not move it; the board kept the old one until a task changed.
- A deleted column moves its tasks to its heir with `updated_at` set, so `changed_since` and the stamp see them; before, they moved untouched and a synced app kept the old column.

## Is a bulk import announced?
- No (`api/api-webhook-events.md`). The Trello import wrote three events a card (created, labels_changed, a note_added per comment). `ws_board_import_card_write()` now runs under `ws_events_hush(true)`, and `pg_announce()` drops a `workspace.*` event while it holds (`ws_events_hushed()`): no webhook, flow or channel line per card. The hush is given back in `finally`.

Related: docs/memory/api/api-webhook-events.md, docs/memory/workspace/workspace-board-columns.md, docs/memory/workspace/workspace-api-sync-inbox.md
