---
name: office-sheet-format-styles
description: How the format of selected cells of an .xlsx writes its styles (office_format.php): copies beside the old ones, reuse, reserved fills, font order, number format ids
module: office_format
---

## How are the styles written?
- A style is never changed in place (other cells share it). For each style the range uses, `pg_office_format_styles()` copies its `cellXfs` entry, applies the set and adds the copy after the others; its border, protection, cell style and other alignment (vertical) are kept. The font or fill it needs is a copy of its own with the change, added after the others.
- An existing font, fill or cell format equal to the one needed is used instead of a new one (compared by name, attributes and children, not by prefix or spacing). So taking off what is not there gives back the cell's own style.
- A fill colour goes from place 2 on: 0 and 1 are Excel's none and gray125.
- Font parts go in Excel's order (b, i, strike, u, sz, color, name); what a font has already stays as written (a double underline, `11.0`). Wrap sets or takes off `wrapText`.
- `apply…="1"` is set only on what changed. Counts are updated; nothing else in the styles part changes.
- Number formats: general 0, number 4 (`#,##0.00`), percent 10 (`0.00%`), date 14 (the reader's built-in date), money a custom `#,##0.00\ "₺"` from 164 up (symbol from the entry, else the site's base currency; quotes and backslashes taken out), reused when the part has it already.
- The styles part is the one the relationships name (`pg_sheet_xlsx_part()`, #10765).

Related: docs/memory/platform/office-sheet-format.md, docs/memory/platform/office-sheet-format-borders.md
