---
name: workspace-task-labels-screens
description: Task labels on the task screens (BD5): the drawer's "Labels" row and picker, chips on the board card, List row and channel task card, "Label" in Filter, the Board's "By label"
---

## Where do labels show on the task screens?
- Board card (`taskCard()` in workspace_board_channel.js, the channel's Board and My Tasks' Board): tone chips under the title, three at most and a gray "+n" whose title lists the rest. Two lines at most (`.ws-lb-chips`).
- A task row (`taskRows()` in workspace.js: the Board tab's List view, the Tasks tab, a record's window): the same chips under the title.
- The channel's task card message (`ws_task_card_html()`): `ws_task_label_chips_html()` after the title.
- Task drawer: the value row "Labels" after "Task priority", every label as a chip, "None" when empty.
- The task menu's "Labels…" opens the drawer's picker by the card (`workspace-board-card-menu.md`); the first six labels and "Make labels": `workspace-task-labels-starter.md`.
- Other places: `workspace-task-labels-places.md`; templates, export: `-labels-templates.md`; Flows: `workspace-flows-task-labels.md`.

## How are the chips drawn?
- `PGWsTaskLabels.chips(labels, max, title)` in `assets/js/workspace_task_labels.js` (in workspace.min.js); the server's twin is `ws_task_label_chips_html()` with `ws_label_chips_cut()` and `ws_label_chip_name()` (16 characters, then "…").
- A tone is `.ws-lb-tone-<tone>` (`--ws-lb-tone`); green is `--pg-tone-lime`, orange amber and rose mixed.

## How does the drawer's picker work?
- `PGWsTaskLabels.row(ctx, parts)`, called from `rows()` in workspace_task_read.js with its `valueRow`, `redraw` and `stillShown`. It saves on its own with `ws_task_labels` (the whole set), not through the hidden form and `ws_task_save`.
- 280 px, the search "Search or make a label" with the focus, the groups "Team" and "This channel", tick rows (box, tone dot, name). A press ticks and saves; the page is drawn again with the picker open and the search kept. A refusal (the eleventh label) is the store's sentence under the row.
- An archived label the task carries is listed with "In the archive", so it can be taken off; never offered.
- "Make a label “name”" is the last row when the typed name matches no label and the person may make one. Its form: the name, the eight tones (the first unused one chosen), the Segmented control "This channel" / "Team" only for who may make both, "Cancel", "Make the label". The new label is ticked on the task.
- A row's pencil (for `can_change`) opens the same form filled, with "Move to the archive" (rose quiet) at its left.

## What does "Label" in Filter do?
- Board tab (both views) and My Tasks: "Every label", "No label", then the labels. The Board tab offers the team's and the channel's, My Tasks the team's alone (it mixes channels).
- `label` on `ws_channel_board`, `ws_channel_tasks` and `ws_tasks`, read by `ws_tasks_for_label()` (a label id, -1 none). Not kept between visits.

## How does "By label" group the board?
- The fourth grouping of `ws_channel_board_groupings()`, after "By date"; the API's `group_by` enum takes it too.
- `ws_channel_board_label_columns()`: a column a label offered (team's, then the channel's), "No label" last with a gray dot. Open tasks only, as By person and By date; with "Done in the last 7 days" pressed its finished tasks (`workspace-channel-board-done-figure.md`). A task with two labels stands in both; a task whose only labels are archived stands in "No label". An empty label keeps its column; an archived label has none.
- A drop sends add (the column's label) and remove (the label it came from); "No label" on either side is 0. The drop place reads "Drop here: gets the label “name”" or "Drop here: no label".
- "New task in this column" puts the column's label on the saved task. No "⋯", work limit or rule line here.

## Where is it tested?
- `tests/workspace_label_screens_test.php`.

Related: docs/memory/workspace/workspace-task-labels-actions.md, docs/memory/workspace/workspace-board-places.md
