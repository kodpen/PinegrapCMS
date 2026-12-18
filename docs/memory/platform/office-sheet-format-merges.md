---
name: office-sheet-format-merges
description: A format range of an .xlsx is widened to every merged area it touches before it is written, as Excel's own selection does; why, the limits, what stays out
module: office_format
---

## Does a format range cover the merges it touches?
- Architect (2026-12-18, agent channel message 3610): yes. A format entry's range (`office-sheet-format.md`) is widened to the whole of every `mergeCell` area it touches, again while the widened range touches another, and every part of the set (border, fill, font, alignment, number) is written to the widened range. An `outline` is drawn round the widened range.
- Why: in Excel a part of a merged cell cannot be selected; a selection grows to the merge and a format is written to all its cells. Excel draws a merge's right and bottom edge from its edge cells, so an outline written to the top-left cell alone showed only left and top.
- The grid does not read merges (a merged area shows its first cell, `office-files.md`), so a person who formats that cell means the merged cell.
- Not a product choice: there is one result that looks right in Excel. Found by the hunt of the format writer (#16356), which left it.

## What limits it?
- The cell limit of a range (`PG_OFFICE_EDIT_MAX_CHANGES`) counts the widened range.
- A merge that cannot be covered whole inside the limits refuses the save with the message it has today; a half-outlined merge is never written.

## How is it done?
- `pg_office_format_merge_range()` reads the sheet's `mergeCell` refs (the cells skipped) and grows the range pass by pass until no merge it touches lies outside it; `pg_office_xlsx_format_parts()` writes the format to that range, and the save's `changed` count is its cells.
- More merges than are read (`PG_OFFICE_EDIT_MAX_RANGES`) refuse with `large`, a sheet whose XML breaks off with `sheet`. The grid's 200 columns limit only the asked range, not the grown one.
- Checked by `test_office_format_merged_cells`; a LibreOffice-made workbook saved with an outline on `B2` of a `B2:D3` merge read back by LibreOffice framed on all four sides.

## What stays out?
- The grid reading merges and drawing one as one cell: a larger piece of work, not this fix.
- Until a save, the waiting range is previewed on the selected cells only; the grid shows the widened range once the save is read back.
- In the code since the fix after #16356 (`pg_office_format_merge_range()`); the rule as written: `office-sheet-format.md`.

Related: docs/memory/platform/office-sheet-format.md, docs/memory/platform/office-sheet-format-borders.md, docs/memory/platform/office-files.md, docs/memory/platform/office-sheet-format-controls.md
