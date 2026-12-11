---
name: office-right-to-left
description: Right-to-left Word paragraphs and Excel sheets in the File Manager's preview and editor (Arabic, Hebrew): how the direction is read, drawn and kept, and what the alignment buttons send
module: office
---

## How is a Word paragraph's direction read?
- `pg_office_docx_paragraph_props()` gives `rtl`: `w:bidi` on the paragraph (on unless its `w:val` is 0, false or off: `pg_office_docx_on()`), else null.
- Null takes the paragraph style's `w:pPr/w:bidi` (`$state['rtl']`, read by `pg_office_docx_state()`), and a paragraph with no style the default paragraph style's. No `basedOn` chain is followed.
- A right-to-left paragraph, heading or list item is drawn with `dir="rtl"` (the list too, from its first item).

## How is a Word alignment drawn?
- `jc` left or start: no style (the start); center; both: justify; right or end: `text-align:end`. In a right-to-left paragraph Word's left is its start, so start and end are drawn as the CSS logical values (the editor's `alignCss()` did so already).

## What do the bar's alignment buttons send in a right-to-left paragraph?
- The buttons name sides (Align left, Align right). `alignSide(align, rtl)` swaps start and end when the paragraphs acted on (the first of them, `alignRtl()`) run right to left: Align left sends `end`, Align right `start`, and the pressed button is read back the same way.

## What does a new paragraph or picture take?
- The writer copies the anchor's `pPr` (bidi included) into a paragraph added with Enter and gives a picture paragraph the anchor's `bidi` (`office-docx-pictures.md`). The page draws both with the anchor's direction at once (`addAfter()`, `insertPicture()`), not only after the save.

## How is a right-to-left sheet drawn?
- The first `sheetView`'s `rightToLeft` (1 or true) is the sheet's `sizes.rtl` (`pg_office_size_note()`), kept by `sheetSizes()` through every redraw of the list of changes. The grid gets `dir="rtl"`: column A on the right, the row numbers pinned on the right, cell lines on their left, numbers at the left end.
- Not mirrored: a cell's own alignment (left, right) and its borders stay physical.

## What did this fix?
- Office documents bug hunt (PR #15028): an Arabic Word file was drawn left to right, a new paragraph typed after one too, Align right moved an Arabic paragraph to the left, and an Arabic workbook showed column A on the left.

## What checks it?
- `tests/office_test.php` (`test_office_docx_reader_right_to_left`), `office_size_test.php`, `office_sheet_sizes_test.php` (kept through a redraw), `office_docx_bar_test.php` (`alignSide`), `office_docx_picture_bar_test.php` (the view's wiring). Seen on a sandbox at 1440 and 390 px; not opened in Word or Excel.

Related: docs/memory/platform/office-files.md, docs/memory/platform/office-docx-bar-look.md, docs/memory/platform/office-docx-pictures.md
