---
name: workspace-task-list-create-api
description: GB4 (#14314) task list and create in the API/MCP: GET /workspace/tasks Board filters and cursor=first paging; POST /workspace/tasks with column, labels, fields
---

## Which filters does GET /workspace/tasks take?
- Beside scope, status, department, channel, record, updated_since, delegate, agent_channels and made_by: `label` (a label id, -1 no label), `field` with `field_value` (`workspace/workspace-channel-board-list-read.md`), `column` (a board column id), `search` (title words, `ws_text_like_sql()`), `priority` (one, or `hot` for urgent and high), `parent` (the sub-tasks of one task), `from` / `to` (due date range, YYYY-MM-DD; another form is 422).
- `department_id` and `channel_id` narrow every scope (`in_department` / `in_channel` of `ws_tasks_filters_sql()`); before #23489 only the scope of the same name read them, and `scope=all&channel_id=3` answered every task without a word.
- All go through `ws_tasks_list()` (`includes/workspace/tasks.php`) as SQL, so they narrow before the page is cut: `ws_tasks_label_sql()`, `ws_tasks_stage_sql()`, `t.parent_task_id`.
- `column` places tasks as the Board does (`ws_channel_stage_of_task()`): the first column of a status also holds the tasks that name no other column of that status. A column the owner cannot read answers 422 on column, as one that is not there.

## How is the list paged?
- Only when asked: `cursor=first`, then each answer's `next_cursor` until it is null. A call without `cursor` keeps its old answer: one page of at most `limit` (250 at most) with `has_more` false, whether more are there or not.
- The cursor is a keyset place in the list's own order (finished last, no due date after dated, due date, priority, newest id first): `ws_tasks_place()`, `ws_tasks_cursor_encode()` / `_decode()`, `ws_tasks_after_sql()`. An unreadable one is 400 `invalid_cursor`.
- `ws_tasks_list()` reads `limit * 2 + 1` rows and drops the ones the owner may not see in PHP, so a page can hold fewer than `limit` tasks while `next_cursor` is set; the cursor is the last row read, hidden or not.

## What does POST /workspace/tasks take beside the task fields?
- `column`: a column id of the channel's board (GET /workspace/channels/{id}/columns) or a status key for that status's first column; needs `channel_id` (422 on column otherwise). Without `status` the task takes the column's status; a different `status` is 422 on column (`ws_task_create_stage_status()`).
- `labels`: the whole set, checked by `ws_task_labels_check()` against the channel it is made in; `fields`: the channel's own field values, `ws_task_fields_check()`. Both are checked before `api_dry_run_stop()`; a dry run's detail carries `stage_id` and `labels`.
- `ws_task_create()` writes `stage_id` from its data before `workspace.task.created`, so the event names the column; labels and values are written after, announced as `workspace.task.labels_changed` and `workspace.task.fields_changed`.
- `refs` of a type a task cannot name are left out, not refused; create, update and rehearsal name them in `warnings` (`ws_api_task_refs_left_out()`).
- `GET /workspace/tasks/{id}` and the list already answered `stage`, `labels`, `fields` and `parent`; nothing changed there.

Related: docs/memory/api/workspace-task-checklist-api.md, docs/memory/workspace/workspace-board-columns-api.md, docs/memory/workspace/workspace-task-labels.md, docs/memory/api/api-list-newest-device-lists.md
