---
name: workspace-board-file-drop
description: A file dropped on a channel Board card (BE2): which drags and cards take it, the ring and the cover place, the upload as "Add a file", the cover, the toast with "Undo"
---

## Which drags does a card take?
- Only files dragged from the computer (`dataTransfer.types` holds "Files"). A card being moved (`self.drag`) keeps the columns' drop places; files never show them.

## Which cards take a drop?
- A task card of the channel Board the reader may change (`can_edit`) in a channel they may write to (`can_post`). A workflow table's row cards, My Tasks' Board (a source board) and a phone (under 768 px) take none.

Related: docs/memory/workspace/workspace-board-card-menu.md, docs/memory/workspace/workspace-task-files-cover.md, docs/memory/plans/workspace-board-card-ease.md
