---
name: workspace-board-depth-views
description: Plan workspace-board-depth: BD11 and BD14 the Board tab's "Timeline" view, BD12 a read-only share link of a channel's board, BD13 the close-out
---

## What do BD11 and BD14 add (Timeline)?
- A third choice in the Board tab's segmented control: "Board", "List", "Timeline". The toolbar's search, "Only mine" and "Filter" are shared; the view is kept per browser as today (`ws-board-view`).
- Rows are tasks with a start or a due date, grouped by column; a task is a bar from start to due (a diamond with one date), in its status's tone; today is a line. Tasks without a date stand in a folded list "No date" under the rows.
- "Dependencies" (`ws_task_links`) are drawn as thin arrows from the task waited for; a bar that starts before the task it waits for ends is rose.
- Dragging a bar moves both dates through `ws_task_move_dates()`; dragging an end changes one date. Keyboard: arrows move a day, with Shift an end. Who may not change the task gets no drag.
- Scale: "Week", "Month", "Quarter". At phone width the view is the List view grouped by week: no bars.
- No new table or column. Two steps: BD11 the view (reading and drawing, the scales, the phone list), BD14 moving (the grips, the drag, the keys).
- Drawn: `workspace/workspace-board-depth-timeline-drawing.md`; the owner opened it on 2026-12-06 (`workflow/decisions-made-workspace-61.md`).

## What does BD12 add (a share link of the board)?
- Owner (2026-12-06, `workflow/decisions-made-workspace-62.md`): built in 2026.11.0. Not free yet: the line is marked once its drawing and the switch's column are answered (`workspace-board-depth-rules.md`).
- A share link of kind `board` (`workspace/share-links.md`): `board` added to `ws_share_links.kind`, approved. Its page shows the board's columns and cards read-only: title, column, labels, due chip, progress; no people's names unless a switch of the link says so, no description, notes, files or tagged records.
- Made from the Board tab's menu by who may share in the channel; the days, revoking and the count of opens are the share links' own.
- A security step of its own before the ready label: what the page answers to a guessed token, an expired link, a private channel, a task of an agent channel.

## What does BD13 do (close-out)?
- Moves the lasting rules into `docs/memory/workspace/` under the prefix `workspace-board-` with an overview file, corrects the files this plan made stale (`workspace-channel-board-tab.md`, `-look.md`, `workspace-task-read-page.md`, `workspace-my-tasks-board.md`), and deletes the plan files. The drawing stays.
- Names the `[NEW]` changelog line and the user documentation pages to write (`workflow/user-docs-pages.md`).
- Tells the owner the migration story is true from then on: a Trello board imported with its columns, labels and cards (`workspace-board-depth-trello.md`).
