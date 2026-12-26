---
name: workspace-board-import-write
description: A staged Trello board written as a new channel (BD6 second part): the New channel window's row and dialog, the columns over the statuses and the 12-column count, the batches, finish, the summary line
---

## Where does the person start?
- New channel window: the row "From a Trello board" (violet tile, "Bring its lists, cards and labels") after the template cards; not on an open channel nor a channel made from a note. Script `assets/js/workspace_board_import.js` (`window.PGWsBoardImport`, in the `workspace.min.js` bundle), config `board_import` (`ready`, `max`) and `urls.board_import`.
- One dialog, three states (drawing board G): "Choose the file" (drop place that is a button, refusal in rose under it), "Check" (count pills, "Lists" with a status select a list, "People" with a team member select, "Bring archived cards as cancelled" starting off, warnings folded, "Cancel" and "Import"), "Importing" (8 px bar, "n of m cards"; no close while it runs), then "84 tasks in 6 columns" and "Open the channel".
- The channel is made with the window's fields (name, topic, who can see it, department, people, colour, icon, group); an empty name or topic takes the board's. A name already in use closes the dialog and focuses the name field.

## How are the columns laid out?
- `ws_board_import_columns()` (pure): lists grouped by their chosen status in the statuses' order, the board's order within one; a status no list was given gets one column of its own name, since a board holds a column for every status (`workspace-board-columns.md`). "Cancelled" is always that single column; archived cards go there when the switch is on.
- So the 12-column limit counts lists plus statuses left without a list, Cancelled always among them: 11 lists over To do, In progress, Waiting and Done fit; 12 lists never do. Over the limit, `import` refuses with the count before anything is written. Settles the open point of #13522.
- A list never takes "Cancelled" (`ws_board_import_choices()` falls back to the reader's guess); a board member maps only to someone the importer may give tasks to, else nobody.

## How are the cards written?
- Step `import`: the first call (`ws_board_import_begin()`) makes the channel, its columns (`ws_template_apply_columns()`), the board's labels as channel labels (`ws_label_save()`), its custom fields as task fields (`ws_task_field_write()`), and `write.json` beside the stage. Every call writes cards for `WS_BOARD_IMPORT_SECONDS` (5) and answers `done`, `next`, `total`, `channel_id`.
- A card: `ws_task_create()` as the importer (bells as for a template's tasks), then `stage_id` and for Done `completed_at`/`completed_by` written with no event, its labels by `ws_task_labels_write()`, its field values by `ws_task_fields_write()`, its comments as task notes `**Writer** · 03.03.2026 10:00` that ask nobody: the whole date, never the lists' "Yesterday" (it stays in the note), and the words cut with "…" to the 4000-character note limit rather than the comment lost.
- The place in `write.json` moves before a card is written, so a request that dies leaves at most one card half made and none twice.
- Step `finish`: the system line "Brought in from the Trello board …: n tasks in m columns, labels, comments." plus the task fields made, the cards, labels, fields and values that failed, archived cards left out and tasks on days their person is away (`task-handover-away.md`); the stage goes. Site Log line when the channel is made. No webhook event of its own.

## Can the API do it?
- Yes, over the same functions: `workspace-board-import-api.md`.

Related: docs/memory/workspace/workspace-board-import-trello.md, docs/memory/workspace/workspace-board-import-fields.md, docs/memory/workspace/workspace-board-depth-drawing.md
