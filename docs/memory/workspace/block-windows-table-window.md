---
name: block-windows-table-window
description: The table window on the block frame (BW3): head with title and size, the Excel editor's bar, formula line, grid, status line; choose a cell then write; letter and number menus; phone
---

## What does the table window's head show?
- Tile `bi-table`, `pg-tone-teal`; the block's title as the name, renamed in place (at most 160 characters), "Untitled table" while it has none, the title field's old help as the name's tooltip; the size as meta ("{var:1} columns × {var:2} rows", the header row counted; "{var:1} column × …" for one column); the state; Undo and Redo (`block-windows-table-history.md`); the main button from `windowMain()`; Close.
- The title can be emptied: no `::: ` line is stored and the name shows "Untitled table" (`placeholder`).
- The "Title" field is gone, as in Calculation (`block-windows-calc.md`): `titled()` keeps the title. Without `pgDocHead` the old frame and the field stay; the body is the new one either way.

## What is in the body?
- `dialog.ws-table-window`: the body is a column without padding: `div.office-view > div.office-book` holding the bar `div.office-format[role=toolbar]`, the formula line `div.ws-sheet-bar`, `div.office-pane > table.office-sheet[role=grid]` (at least 19rem high) and `div.office-note.office-status` (one line with the limits, 12 columns and 200 rows).
- Bar: "Add a row", "Add a column" (`pg-button-quiet`), the chosen column's alignment as one `pg-seg` (pressing the lit one clears it), "Functions" (`office-functions`, today's twelve ready formulas in the same order, in the cell menu's popover), "Add a total row", "Copy the formula to the cells below" (open only on a formula cell above the last row). The delete buttons and the dividers left it.
- A formula cell shows its result at the right (`office-num`); chosen, the formula line shows the formula and the result at its right, without "= ".

## How does a cell take text?
- A click or the arrows choose a cell (`office-selected`, the only one with tabindex 0). A key typed starts its new text; a double click or F2 writes in its text (`office-editing`, the surface gets `office-editor` and becomes contenteditable).
- One click only chooses. The frame's rule must outrank `body.workspace *:focus:not(:focus-visible)`: a cell clicked with the mouse was chosen but had no frame (#18112).
- Writing: Enter keeps and goes down, Tab keeps and goes on, Escape puts the old text back and keeps the window open, a click elsewhere keeps. Delete or Backspace on a chosen cell empties it.
- Enter and Tab past the last row add a row, as before. The formula line writes into the chosen cell as before.

## What do a letter and a number open?
- `button.office-head` opens `div.menu.show.office-head-menu` in the book: a column's "Insert a column on the left / right", "Move left / right", the three alignments (the column's checked), "Delete column C"; a row's "Insert a row above / below", "Move up / down", "Delete row 3". Shut rows: delete on the last column or row, insert at the limit, a move at an end, the header row's "Insert a row above", moves and delete. The menu takes the focus: Escape closes it, not the window.
- The right-click menu on a cell keeps its rows.

## What does it do on a phone?
- Under 640 px the window is full screen (`sm-down:dialog-fullscreen` stops at 576 px, so a rule of the window covers 576 to 640). The bar wraps; the grid scrolls sideways with the number column and the header row held (the header row's sticky offset is the letters' height, set by `holdHead()` as `--ws-sheet-head-top`); the status line is at most 8em and scrolls.

## What did the step fix beside it?
- At 390 px the grid ran past the window's edge and the bar showed two dividers side by side (PR #16192's finds); the title field's placeholder was cut. The pane now scrolls inside the window, the bar has no dividers, the field is gone.

Related: docs/memory/workspace/block-windows-frame.md, docs/memory/workspace/block-windows-calc.md, docs/memory/workspace/workspace-block-windows.md
