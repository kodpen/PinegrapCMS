---
name: tablet-narrow-row-room
description: Which part of a one-line row gives way on a tablet: the document head's name and saved time (My Notes), the figure strip's small chart (Orders), the task's number on a Board card
---

## What gives way first in the document head?
- The name shrinks to a readable smallest width and no further; then the saved time is cut with an ellipsis, last to its dot. A name shorter than that width keeps its own width.
- Symptom (#18608): on a turned tablet My Notes' open note read "L" in its head, because the state never shrank and the name had no smallest width.

## What does the figure strip do in a narrow cell?
- The small chart goes under its figure when the cell has no room beside it, at every window width. Symptom (#18609): on Orders at 1,024 px it ran over the line into the next figure.

## Why does a task's number stay on one line?
- On a Board card the number never breaks after its hyphen and never shrinks; the priority chip beside it gives way. Symptom (#18610): "G-22" stood on two lines on cards with a flag.

Related: docs/memory/ui/document-head-part.md, docs/memory/ui/look-figure-cards.md, docs/memory/workspace/workspace-board-overview.md
