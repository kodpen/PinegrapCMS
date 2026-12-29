---
name: workspace-task-labels
description: Task labels: ws_labels and ws_task_labels, team and channel labels, limits, rights, labels on tasks and the API, workspace.task.labels_changed, the Labels row in Team settings
---

## What is a label, and where is it kept?
- A name (40 characters) in one of eight tones (`ws_label_tones()`: gray, blue, teal, green, amber, orange, rose, violet), put on tasks. Table `ws_labels` (step 11.0.309): `channel_id` 0 is the team's, offered on every task; any other is that channel's own, offered on its tasks only.
- `ws_task_labels (task_id, label_id)` ties a task to its labels. Module `includes/workspace/labels.php`; `ws_labels_ready()` probes both tables.
- Not the `@`/`#` tags of `channel-item-tags.md` nor a task's "Tagged records": on screen always "Labels".

## Which limits hold?
- `WS_LABELS_TEAM_MAX` 50, `WS_LABELS_CHANNEL_MAX` 30 (active labels; archived ones not counted), `WS_TASK_LABELS_MAX` 10 a task.
- A name is unique within its place, case not counted, archived labels included; a channel label may share a team label's name.

## Who may do what?
- A team label: made and changed by who holds the Workspace settings right (`ws_rights()['settings']`); a channel's: who manages the channel (`ws_can_manage_channel()`), both in `ws_label_can_manage()`.
- Reading: every member the team's, a channel's who reads the channel (`ws_label_can_read()`); a channel label the reader cannot read counts as missing, unless the task carries it already (`ws_task_labels_known()`, #13476): one of its people outside a private channel may still change the task's labels.
- Setting a task's labels: whoever may change the task, through `ws_task_update_check()` with `labels` in its data (`ws_task_labels_check()`, pure core `ws_task_labels_pick()`), written by `ws_task_update()`.
- A task moved to another channel drops the old channel's own labels (`ws_task_labels_kept_in()`, announced as `workspace.task.labels_changed`); labels sent with the move are checked against the new channel (#13476). Before, every later label change was refused.

## What does archiving do?
- `archived_at` > 0: the label stays on its tasks and leaves the pickers; it may stay on a task but is never put on anew (`label_archived`); a proposed task leaves it out. Bringing it back counts against the limit and is refused while an active label of the place has its name. Labels are never deleted.

## Where do labels show?
- `labels` on `ws_task_brief()` (so `ws_task_detail()` and the lists), read for a whole page in one query by `ws_task_labels_map()` (`_ws_labels` in `ws_tasks_list()`), team labels first, each by position.
- API: `labels` on `WorkspaceTask` (`ws_api_tasks_known()` reads the page's at once). Routes in `includes/workspace/api_labels.php`: `GET /workspace/labels` (`?channel_id=` adds the channel's, `?archived=1`), `POST /workspace/labels`, `POST|PATCH /workspace/labels/{id}`, `POST /workspace/labels/{id}/archive` (`archived` false brings back), `POST|PUT /workspace/tasks/{id}/labels` (the whole set, `tasks:write`). All writes have `dry_run`; all are MCP tools.
- Webhook `workspace.task.labels_changed` (`tasks:read`): the task payload with `channel_id`, `labels`, `added`, `removed`. A `pg_announce()` only: no `ws_event()`, so no flow start and no parity line yet; Flows' condition and box field: `workspace-flows-task-labels.md`.
- Site Settings > Team and working hours: the row "Labels" (`pgset-ws-labels`) lists the team's labels, a drawer each (`pgset-ws-label-<id>`, Name and Tone, `ws_label_save`), the archive button `ws_label_archive`. A channel's own labels are not listed there.

## Where else do labels show?
- The task screens: `workspace-task-labels-screens.md`. Flows (the condition "The task's label is", the task boxes' "Labels" field): `workspace-flows-task-labels.md`. `/task`, tone dots, the customer's history: `workspace-task-labels-places.md`; templates and export: `workspace-task-labels-templates.md`.

Related: docs/memory/workspace/workspace-task-labels-screens.md, docs/memory/workspace/workspace-team-settings.md
