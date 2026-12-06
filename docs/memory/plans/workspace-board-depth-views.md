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
- Owner (2026-12-06, `workflow/decisions-made-workspace-62.md`): built in 2026.11.0, as drawn: `workspace/workspace-board-depth-fields-share-drawing.md`, boards E, F and G.
- One schema step, both approved: the value `board` in `ws_share_links.kind` and the column `show_people` TINYINT(1) NOT NULL DEFAULT 0. A board's row: `channel_id` the channel, `message_id` 0, `item_id` the channel's id.
- Made from the board's "⋯" menu, "Share the board…", by who may post in an agent channel and in any other channel by who manages it. One open link a board; the days, taking back, the count of opens, the channel's limit of open links and the line written in the conversation are the share links' own (`workspace/share-links.md`). API and MCP: a route beside the share links' own, with the same checks.
- The page (`workspace_share.php`): the board's columns and cards, read only. A card shows its number, title, labels, due chip and steps bar; faces only with `show_people`; never the description, notes, files, cover, priority, a field's value or tagged records. Every fault is the share links' one line and status; their headers stay.
- A security step of its own before the ready label, named in the PR: what the page answers to a guessed token, an ended link, a link taken back, an archived channel, a private channel; that with the switch off no name, face or user id stands in the page's source, and that no file address or record id beyond a task's number does.

## What does BD13 do (close-out)?
- Moves the lasting rules into `docs/memory/workspace/` under the prefix `workspace-board-`, brings their start file `workspace-board-overview.md` up to date (it names this plan and its files), corrects the files this plan made stale (`workspace-channel-board-tab.md`, `-look.md`, `workspace-task-read-page.md`, `workspace-my-tasks-board.md`), and deletes the plan files. The drawing stays.
- Names the `[NEW]` changelog line and the user documentation pages to write (`workflow/user-docs-pages.md`).
- Its PR body says what a Trello board keeps when imported (columns, labels, cards, `workspace-board-depth-trello.md`) and what it does not; the architect tells the owner from it.
