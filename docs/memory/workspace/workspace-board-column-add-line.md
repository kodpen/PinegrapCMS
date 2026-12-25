---
name: workspace-board-column-add-line
description: The line "Add a task…" at the foot of a channel Board column: Enter makes the task in that column and keeps the line, titles typed fast are saved in turn, a redraw keeps the text and the focus
---

## What does the line at a column's foot do?
- A title and Enter make a task with what the column stands for (its status or own column, its person, its day, its label), as "New task" from the "+" in the column's head does, and the line is free for the next title. `addLine()` in `workspace_board_channel.js`, `.ws-cb-line` in `backend.src.css`; it took the place of the foot button "New task in this column".
- It stands in every column a task can be added to (`column.add`), for a reader who may write in the channel (`can_post`): not under Done or Overdue, not in an archived channel, not on My Tasks' Board or a data table's board. A work limit does not stop it, as it does not stop a drop: the count turns amber.
- Tab from a typed title, or the icon button at its end, opens "New task" with the title. Escape and a click elsewhere leave the line; what is typed stays and nothing is saved.

## What is saved?
- `ws_task_save` (no endpoint of its own), then the column's own write: `ws_task_stage`, `ws_task_status` or `ws_task_labels` (`columnTakes()`, shared with "New task"). When that second write is refused the task stands all the same: a notice says why and the title does not come back, or it would be made twice.
- Titles entered while one is being saved wait their turn and are saved in the order entered; the field is never locked. My Tasks' line locks it (`readOnly`) for the second title.

## How is a refusal said?
- Under the field in the server's words, the title back in it. When the next title already stands there, the line names the refused one ("“One” was not added: …") and puts it back once the field is empty and nothing is being saved. A line no longer on the screen says it in a notice.
- A clash the server asks about (`needs_confirm`) opens "New task" with the title, which asks; closed without saving, the title is still in the line.

## Why does a new reading not disturb who types?
- One line a column for as long as the board is open (`self.lines`, by grouping and column), so its text outlives every reading.
- The line with the focus is never taken out of the page: `draw()` keeps its column's node and `columnNode(…, kept)` fills it anew around the line. Taken out and put back it would lose the focus, a word being composed, and close a phone's keyboard, which a script cannot open again.
- That is why a column's drag handlers are properties (`ondragover`), not listeners: the column filled anew replaces them.

## Where does the new card stand, and who hears it?
- Where the column's order puts it (`workspace-board-card-place.md`), not beside the line. A polite live region reads "title. Put in the column X. Place n of m" (`madeShown()`); no notice pops up. A card the filters or a long column leave out is told by the notice "The task was created."
- Tests: `tests/workspace_board_column_add_line_test.php` runs the line in Node.

Related: docs/memory/workspace/workspace-my-tasks-add-line.md, docs/memory/workspace/workspace-channel-board-look.md, docs/memory/workspace/workspace-board-card-place.md
