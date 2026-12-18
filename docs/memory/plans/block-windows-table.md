---
name: block-windows-table
description: Plan block-windows, BW3 and BW4 in words: the table window in the Excel editor's parts (head, bar, formula line, grid, letter and number menus, status line); Undo, moving, pasting into the grid
---

## The window in order (BW3, board 2)
- Head: tile `bi-table`, `pg-tone-teal`; the name in place of the "Title" field, which goes (it is the block's title; empty: "Untitled table", the field's old help as its tooltip); the size as meta, as the drawing writes it; the state; the main button; Close. BW4 adds Undo and Redo.
- Bar, `div.office-format[role=toolbar]`: "Add a row", "Add a column" (`pg-button pg-button-quiet pg-button-sm`), the three alignments as one `span.pg-seg` that shows the chosen column's, "Functions" (`button.office-functions` with `.office-fx-mark`: today's "Formula" menu, its twelve ready formulas in the same order), "Add a total row" and "Copy the formula to the cells below" as icon buttons, the last open only on a formula cell.
- The bar has no text size, colour, border or number format: a note's table stores none. The two delete buttons leave it.
- Formula line `div.ws-sheet-bar` stays (`.ws-sheet-ref`, `input.ws-sheet-formula`, `.ws-sheet-result`), under the bar, on the bar's ground and bottom line.
- Grid: `div.office-pane` > `table.office-sheet[role=grid]`, at least 19rem high, so the window does not jump as rows come. The chosen cell is framed as in the Excel editor (`office-selected`); typing or a double click writes in it (`office-editing`), Enter keeps, Escape puts the old text back, Tab goes on. Row 1 is the head row and stays at the top. A formula cell shows its result; chosen, the formula line shows the formula and, at its right, the result. The server works it out as today.
- Status line `div.office-note.office-status`: one line in place of today's two hints, with the limits (12 columns, 200 rows).
- The body has no padding and is a column: bar, formula line, grid (it grows), status line.

## Letters and numbers (BW3, board 3)
- A column's letter and a row's number are `button.office-head` and open the Excel editor's menu (`div.menu.office-head-menu`, rows `button.menu-item`, the checked row `.office-menu-check`).
- Column: "Insert a column on the left", "Insert a column on the right", the three alignments (the column's checked), "Delete column C". Row: "Insert a row above", "Insert a row below", "Delete row 3". Shut: delete on the last column or row, insert at the limit. BW4 adds the moves.
- The right-click menu stays, with the same rows.

## On a phone (BW3, board 7)
- Under 640 px the window is full screen. The bar wraps to two lines; the formula line keeps the full width; the grid scrolls sideways with the number column and the head row held; the status line is at most 8em high and scrolls inside.

## Undo and Redo (BW4)
- Every change is one step: a cell's text, a row or column added, removed or moved, an alignment, a formula, the total row, a paste. Ctrl+Z and Ctrl+Y, the Excel editor's rule; the head's buttons are dim at the ends (`setUndo`). The steps live with the window, 100 at most.

## Moving (BW4)
- "Move left" and "Move right" in a column's menu, "Move up" and "Move down" in a row's, shut at the ends; the head row does not move. A move carries the cells and the column's alignment. A formula's text is not rewritten, as when a row or column is added or removed today.

## Pasting into the grid (BW4)
- Cells copied in Excel or another sheet (rows of tab-separated cells) pasted on a chosen cell fill the grid from it, right and down. The table grows up to 12 columns and 200 rows; what does not fit is left out and the status line says so. One paste is one step.
- A paste while a cell is being written goes into that cell as text, as today. A sheet range pasted into a writing box still opens the window filled (`workspace/workspace-editor-smart-paste.md`).

Related: docs/memory/plans/block-windows.md, docs/memory/plans/block-windows-screens.md, docs/memory/workspace/block-windows-drawing.md
