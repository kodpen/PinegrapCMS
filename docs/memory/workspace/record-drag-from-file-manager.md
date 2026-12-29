---
name: record-drag-from-file-manager
description: The File Manager's files and pages carry their record tag (<#file:N>, <#page:N>), drag into the Assistant column's field, and the right-click menu offers "Ask the assistant" (PP17b)
---

## Which items carry a tag?
- A file or a page, on the grid tile and the list row (`view_folders.php`, `assistantRef()` / `assistantRefAttrs()`): `<#file:N>` (`bi-file-earmark`) or `<#page:N>` (`bi-window`), named by the item's name.
- Never in the bin, backups, ERP documents, the store or short links: what is listed there has no file or page record of its own.

## How does the drag work there?
- Its tiles and rows drag already (moves between folders); `workspace_ref_drag.js` adds the tag beside that drag. A file the viewer may not edit does not drag at all (the File Manager's own rule), so only its menu reaches the column.
- Several picked items dragged together put in all their tags (`record-drag-several-picked.md`); dragging an item outside the picking leaves the picking as it was.
- Its document `dragover` for its own drag leaves a target inside `#assistant_panel` alone, else it set the drop effect to none and the field could not take the drop; `workspace_ref_drag.js`'s capturing drop stops the move there.
- Its right-click menu's "Ask the assistant" (`ask_assistant`, one item or several picked, on a `pg-assistant-on` screen) calls `pgAssistantPanel.ask()`; focus comes back to the row.

## How was it checked?
- `tests/list_row_ref_test.php` (`test_list_row_ref_file_manager`).

Related: docs/memory/workspace/record-drag-from-panel-lists.md
