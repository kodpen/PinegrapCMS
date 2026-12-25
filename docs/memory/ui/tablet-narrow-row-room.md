---
name: tablet-narrow-row-room
description: Which part of a one-line row gives way on a tablet: the document head's name and saved time (My Notes), the figure strip's small chart (Orders), the task's number on a Board card (#18638)
---

## What gives way first in a note's document head?
- In this order: "Last changed by …", the name down to 7.5rem, then the state's words from their end ("Saved · 2 min ago" loses the time first), last to its dot. The order is set by `flex-shrink` values far apart in `backend.src.css`.
- The smallest width holds from 640 to 1,439 px in My Notes (`.ws-nb-page`) and a channel note's windows (`.ws-cn-head-window`). A shorter name keeps its own width through `calc-size()`; a browser without it leaves a gap after a short name.
- In My Notes from 1,024 to 1,199 px, where the list stands beside the note, the kind's tile is not drawn and the rules stand closer.
- Symptom (#18608): on a turned tablet the open note's name read "L", as the state never shrank and the name had no smallest width.

## Why have the other document heads no smallest name width?
- A Data table's head, the file window and the canvas hold their own controls in the slot. On the Design examples screen a smallest width pushed such full heads 40 to 110 px further out of their box. There the name still shrinks first, then the state.

## What does the figure strip do in a narrow cell?
- The small chart goes under its figure when the cell has no room beside it, at every window width, not on a phone alone. Only Orders uses the strip.
- Symptom (#18609): on Orders at 1,024 px the chart ran over the line into the next figure.

## Why does a task's number stay on one line?
- On a Board card the number never breaks after its hyphen. While the card's first line is at most 9.5rem wide the priority chip drops its flag icon and keeps its word and colour; beside a number that is still too long the chip goes to a second line whole.
- Symptom (#18610): "G-22" stood on two lines on My Tasks' Board at 768 and 1,024 px.

## Where is it pinned?
- `tests/tablet_row_room_css_test.php`.

Related: docs/memory/ui/document-head-part.md, docs/memory/ui/look-figure-cards.md, docs/memory/workspace/workspace-board-overview.md
