---
name: screen-reader-user-hunt
description: Bug hunt of the panel with a screen reader (2026-12-22, #18214): what is named and said now, which helper does it, what read clean, what was left
module: product_list
---

## How does a dialog or drawer get its name?
- `nameByTitle()` in `assets/js/pg_ui.js`, on `show.bs.dialog` and `show.bs.drawer`: one without `aria-label` or a working `aria-labelledby` is named by its `.dialog-title` / `.drawer-title`. Before, every Workspace drawer (New task, a task, a channel's settings) was read as "dialog" alone. New code needs only the title.

## What does a screen reader get on the Planning Board?
- `.ws-board` is `role=table` with a row for the days and one per person. The rows are `.ws-board-row { display: contents }`, so the CSS grid lays the cells out as before: no rule may ask for `.ws-board > .ws-board-head`.
- "Add here" stands in every cell and is named "Add here: (person), (day)".

## What is said when a message arrives?
- In a channel or a discussion `sync()` hands the messages of others to `pgAnnounce()` as "name: text" (`arrivedWords()`; over three: the count and the last one). A chat between two has `role=log`, which is read by itself, and is left out.
- The pane of a channel is a tab's panel and is redrawn whole, so it is no log: the whole conversation would be read again.

## Where does the focus go in a channel?
- A tab pressed with Enter: `drawCenter()` builds new tabs, the pressed one takes the focus again. The Messages tab goes to the writing box.
- A message deleted: the line left in its place, else the next message, else the one before, else the writing box (`focusAfterDelete()`), once the question has closed and only when nothing else has the focus (`focusIsLost()`).

## What do the values at the top of a task say?
- `valueChip()` in `workspace_task_read.js` puts the value's name before it, hidden from the eye: "Due: Thu 12/31". A chip that adds a value, and one that shows its name ("Starts"), are left as they are.

## And the rest?
- Products list: the check mark says "Yes". Dashboard: the "…" of the work line card follows the drawn title ("More for Sales line"); the Sales Map's shapes are hidden links, since the map names each place under the arrows.

## What read clean?
- The list driver's count, loading and sort; Workspace notices over an open drawer (the toast stack moves into it); a Data table's grid, row drawer and cell field; the Flows editor's boxes, settings card and tabs; the dashboard's cards and charts; the channel's board.
- axe-core found nothing else on about 70 panel screens.

## What was left?
- #18294: icons read as letters or unnamed marks in files other work held (the Products list's Enabled column, Contacts, Catalog Manager, the Flows editor).
- The visitor's side is another hunt's (#18259); met on the way and left: #18292, #18293, #18300.
- No screen reader program was run: names, states and live texts were read from Chromium.

Related: docs/memory/ui/panel-accessible-names.md, docs/memory/ui/dialog-focus-on-open.md
