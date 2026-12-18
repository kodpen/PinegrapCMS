---
name: office-sheet-format
description: Format of selected cells of an .xlsx (office_format.php, OE3a): the save entry, how new styles are written beside the old ones, the number formats, what is refused and why
module: office_format
---

## How is the format of selected cells changed?
- An entry `{op: format, sheet, name, range: "B2:D5", set: {...}}` in a save's `cells` list, sent to the endpoints cell edits use (`explorer_file_save`, `ws_file_office_save`). `pg_office_xlsx_save()` applies it in its place in the list with `pg_office_xlsx_format_parts()` (`office-save-list.md`). No new endpoint, permission or schema.
- `set` holds one or more of: `bold`, `italic`, `underline`, `strike`, `wrap` (true/false), `size` (whole points 8 to 72, an integer), `border` (`none`, `all`, `outline`, `bottom`), `color`, `fill` (`RRGGBB` or `#RRGGBB`; `""` takes it off), `align` (`""` general, `left`, `center`, `right`), `number` (`general`, `number`, `money`, `percent`, `date`) with an optional `symbol` for money. Anything else: `none`. Borders: `office-sheet-format-borders.md`.
- At most 5000 cells a range (`PG_OFFICE_EDIT_MAX_CHANGES`, `many`), columns inside the grid's 200.
- Architect (2026-12-18): the range grows to cover wholly every merged area it touches, again while it touches another; the whole set is written to the grown range, the 5000 cells count it, a merge not coverable refuses with `many` (`office-sheet-format-merges.md`).

## How are the styles written?
- Beside the old ones, never in place; reuse, reserved fills, font order and number format ids: `office-sheet-format-styles.md`.

## What happens to the cells?
- `pg_office_xlsx_format_sheet()` rewrites only the rows of the range; a cell gets `s` of its new style (`s` dropped for 0). A cell or row the range covers and the sheet lacks is made, with no value, from the row's, the column's or the default style, and only when its new style is not 0. `spans` is widened.
- Number, Money, Percent and Date turn the range's text that reads as one (`office-sheet-number-text.md`). Only then are simple formulas worked out again, other results stripped, `fullCalcOnLoad` set; else only the sheet and the styles part change.

## What is refused?
- A signed file, a password to change it (as cell saves), a chart sheet, a sheet renamed since (`changed`).
- A protected sheet unless its `sheetProtection` has `formatCells="0"` (`format_protected`); no or unreadable styles part (`format_styles`); a styles part over 8 MB (`format_large`). Messages: `pg_office_format_message()`.

## What was checked?
- `tests/office_format_test.php`: the request, the money code, the style writer (reuse, new entries, existing ones untouched), the sheet splice with new cells and rows, a save read back by `pg_office_read()` with untouched parts byte for byte, every refusal, the looks read back. Read back by LibreOffice in the hunt (`office-format-hunt.md`); not opened in Excel.

## Where are the editor's controls?
- `office-sheet-format-controls.md` (OE3b): the format bar and the preview drawing each cell's look; its Underline, Strikethrough, Size, Borders and Wrap text: `office-sheet-bar-text-borders.md`.
