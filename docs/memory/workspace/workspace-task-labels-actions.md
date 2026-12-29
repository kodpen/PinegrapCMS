---
name: workspace-task-labels-actions
description: The panel actions behind labels on the task screens: ws_labels, ws_label_save, ws_label_archive, ws_task_labels (a whole set, or add and remove for a drop and the picker)
---

## Which panel actions serve it?
- `ws_labels` (channel_id): `ws_labels_panel_list()`: team and channel labels with `can_change`, `can_team`, `can_channel`, the next tone. Read once per channel, again after a label changes.
- `ws_label_save` (label_id, or a new one with channel_id and scope `team` / `channel`), `ws_label_archive` (label_id, restore): `ws_label_save()` / `ws_label_archive()` with their refusals in `ws_label_error_text()`.
- `ws_task_labels` (task_id, labels) through `ws_task_update()`; or add and remove, worked out by `ws_task_labels_moved()`, for a drop and for the drawer's picker (`moved()` in workspace_task_labels.js): the picker sent the whole set, and a label a colleague had put on since the task was opened was lost.

## Why a route of its own for a task's labels?
- The drawer's other rows write the hidden form and save the whole task with `ws_task_save`; the form has no labels field, so the picker writes labels alone through `ws_task_update()`, as the API's `POST /workspace/tasks/{id}/labels` does.
- A drop on "By label" sends add and remove instead of a set, so a card read before another change does not put back labels taken off meanwhile.

Related: docs/memory/workspace/workspace-task-labels-screens.md
