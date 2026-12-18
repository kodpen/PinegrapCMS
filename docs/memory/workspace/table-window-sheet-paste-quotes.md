---
name: table-window-sheet-paste-quotes
description: The table window and the writing box read a sheet's quoted cells on paste (#16401); a shut item of a letter's or number's menu is dimmed (#16402)
---

## How does a paste on a chosen cell read the clipboard?
- `tableClipboardRows(text)` (assets/js/workspace_editor.js) cuts text/plain into rows of cells for `tablePaste()`: tab between cells, a line break between rows, CRLF read as LF, the empty line a copy ends with dropped.
- Excel and Google Sheets quote a cell holding a line break, a tab or a quote, with `""` for a quote inside: `"Kira⏎Ocak"\t100`. A field opening with `"` is read up to its closing quote (followed by a tab, a line break or the end), its line breaks kept in the cell.
- A quote that opens no closed field (`"open`, `5" pipe`) stays as written, so plain text pastes as before.
- A table cell holds one line: `tablePaste()` turns a line break in a cell into one space ("Kira Ocak").

## What symptom did it fix?
- Before PR #16413 the text was split on every line break and tab: such a cell became two rows, `"Kira` and `Ocak"`, quote marks kept (#16401).
- The writing box's `pasteSheet()` (a range pasted in the box opens the window) reads its rows through the same function: before, such a range failed the "every row as wide" test and went in as text with its quotes.

## How does a shut item of a letter's or number's menu look?
- `.office-head-menu .menu-item:disabled`: opacity .5, default cursor, no pointer events, as `.pg-doc-head-menu-item:disabled`. Light and dark alike.
- Why opacity: the items carry `pg-link-body-emphasis`, whose colour is unlayered and `!important`, so Bootstrap's `.menu-item:disabled` colour in its layer never showed; a shut "Move up" or "Move left" looked live (#16402).

## How is it tested?
- tests/workspace_editor_block_windows_test.php `test_workspace_editor_table_paste_quoted_cells`: a quoted cell with LF, with CRLF, doubled quotes, a plain TSV block, a single cell, a stray quote (Node); tests/workspace_editor_paste_test.php `test_workspace_editor_paste_sheet` for the writing box.

Related: docs/memory/workspace/block-windows-table-window.md, docs/memory/workspace/workspace-editor-smart-paste.md
