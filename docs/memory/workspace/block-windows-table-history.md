---
name: block-windows-table-history
description: The table window's Undo and Redo, moving a row or a column, pasting sheet cells into the grid (BW4, #16355): what one step is, the keys, the 100-step limit, what a paste that does not fit does
---

## How do Undo and Redo work in the table window?
- The head's pair (`undo` of `pgDocHead.build()`), dim at the ends (`setUndo`); on a phone the first rows of ⋯. Keys anywhere in the window: Ctrl/Cmd+Z undo, Ctrl/Cmd+Y and Ctrl/Cmd+Shift+Z redo (`tableHistoryKey()`, the Excel editor's rule).
- A cell being written in and the formula line keep the keys while their text differs from what they started with; the head's name field keeps its own. A press while writing keeps the text first, so that is the step taken back.
- The steps live with the window (`tableHistory(100)`): the grid as JSON (header, rows, alignments) with the cell chosen then; the oldest past 100 are dropped, a new change drops what could be redone. Undo draws the grid again and chooses that cell.

## What is one step?
- A cell's text kept (Enter, Tab, a click away, Delete), a formula line's change, a row or column added, removed or moved, an alignment, a ready formula, the total row, a fill down, a paste. A change only counts when the grid differs (`remember()` compares with the last state).
- A bar or menu action while a cell is written in keeps the text first as a step of its own (`change()`).

## How does moving work?
- "Move left" / "Move right" in a column letter's menu, "Move up" / "Move down" in a row number's menu, after the inserts; shut at the ends; the header row does not move. `tableMove()` swaps with the neighbour: a column takes its header, cells and alignment. A formula's text is not rewritten, as when a row or column is added or removed. The right-click menu keeps its rows.

## How does pasting into the grid work?
- A paste (Ctrl+V) while a cell is chosen but not written in: the clipboard's text, rows of tab-separated cells, fills the grid from that cell right and down (`tablePaste()`), each value trimmed; on the header row the first line is the header. Columns are added up to 12 (named "Column N"), rows up to 200; what does not fit is left out and the status line says "Some pasted cells did not fit and were left out: …" until the next change.
- A paste in a cell being written in goes into it as text, as before; a sheet range pasted into a writing box still opens the window filled (`workspace-editor-smart-paste.md`).
- The listener is on the document while the window is open (a chosen `td` is focused but not editable), removed when it closes.

## How was it checked?
- `tests/workspace_editor_block_windows_test.php`: the four pure functions under Node, red first, and the wiring.
- Sandbox, Chromium: My Notes (new table and one opened again) and a channel's writing box ("Small table in the message"), 1440 and 390, light and dark; a range pasted with Ctrl+V from the clipboard. Not tried: Firefox, Safari, a real Excel or Google Sheets clipboard.

Related: docs/memory/workspace/block-windows-table-window.md, docs/memory/workspace/workspace-block-windows.md, docs/memory/platform/office-sheet-undo.md
