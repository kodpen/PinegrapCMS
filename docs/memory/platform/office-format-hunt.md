---
name: office-format-hunt
description: Bug hunt of the server's Excel cell format writer (office_format.php, 2026-12-18): the reserved fills fixed; styles, sheet splice, LibreOffice and Google Sheets files read clean; merges fixed after it
module: office_format
---

## What was read?
- `includes/fn/office_format.php` whole: the request, the style writer `pg_office_format_styles()`, the sheet splice `pg_office_xlsx_format_sheet()` / `pg_office_xlsx_format_row()`, the protection check, `pg_office_xlsx_format_parts()`, the text-to-number converter; `tests/office_format_test.php`.
- Saves run on a LibreOffice-made .xlsx (every part of `set` at once, then a second range) and read back by openpyxl and by LibreOffice itself (converted again): bold, size, fill, money code, outline sides, centre and wrap all came back as sent.

## What was fixed?
- A fill colour on a workbook whose fills list holds fewer than two entries (some generators write only `none`) was written at place 1. Excel always draws fill 1 as the gray125 pattern, so the cells showed grey dots instead of the colour; a list whose place 1 held a colour was reused the same way. Now `none` and `gray125` are written first where missing and a colour is matched and added from place 2 on (`test_office_format_fill_reserved_places`).

## What read clean?
- No style is changed in place: the cell format, font and border are clones, fills and number formats new entries; equal entries are reused, so four saves of the same bold/fill/border/money on and off left every list's count unchanged after the first.
- `count` attributes follow the real entry count on every append. Custom number formats start at 164 and take the highest id + 1; built-ins 4, 10, 14 are used as is. A conditional format's own `numFmt` ids (dxfs) are a separate space (LibreOffice gives them ids of its own on import), so they are not counted.
- A cell with no `s` is style 0; a missing cell takes the row's style under `customFormat`, else its column's; missing rows are made in order; `spans` widened; Excel's `x14ac:dyDescent` rows and prefixed (`x:`) parts come out unchanged.
- Theme and indexed font colours: replaced only when a colour is asked; Google Sheets' `sz val="10.0"` equals 10; `wrapText="0"` reads as off.
- A quote-prefixed text cell turned into a number keeps `quotePrefix="1"`: LibreOffice reads and sums it as a number. Not opened in Excel.

## What was left, and why?
- Merged cells: an outline asked of a merge's top-left cell showed only left and top in Excel. Left as a behaviour choice; the architect's rule then grew a range to its merges (`office-sheet-format-merges.md`), fixed in the PR after this hunt, read back by LibreOffice with all four edges.
- A whole row or column formats the drawn cells only, not the row's or `<col>`'s own style; that is the entry's described behaviour (`office-sheet-format.md`).
- Strict OOXML workbooks were not tried (no tool here writes them).
