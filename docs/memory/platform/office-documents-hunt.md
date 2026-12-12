---
name: office-documents-hunt
description: Bug hunt of Office documents in the File Manager (2026-12-11, PR #15028): what was fixed, what read clean, what was left
module: office
---

## What was looked at?
- The File Manager's file window, Quick Look and side panel on a sandbox at 1440 and 390 px, light and dark, with an Arabic and Hebrew .docx, an Arabic workbook set right to left, a long .docx with a long name, a 1,500-row .xlsx, an empty .docx and .xlsx (python-docx, openpyxl), a .csv with semicolons and an empty one, a .pptx, and a failed save (the file changed on disk after opening).

## What was fixed?
- Right-to-left Word paragraphs drawn left to right; a new paragraph or picture after one drawn left to right until saved; Align right moving an Arabic paragraph to the left; a right-to-left sheet drawn with column A on the left: `office-right-to-left.md`.
- A .csv in the side panel showed no row: the separator and character set choice filled its 280 px box (`office-csv-preview.md`).

## What read clean?
- A failed save: the head says it could not be saved and the window says the file changed since it was opened, the edits kept on the page.
- Typing into a right-to-left paragraph and saving: the text and its `w:bidi` kept.
- The long name in the head (cut with an ellipsis at 390 px), the long document and workbook scrolling, the .pptx Slides tab at both widths, an empty .csv (the text editor, empty), the dark theme (the page stays light).

## What was left?
- Issue #15036: a blank Excel sheet (`<sheetData/>`) or a Word body with no paragraph showed "The sheet is empty." and could not be typed into; fixed as a bug (`office-empty-sheet-document.md`).
- At 390 px the file window's help line under a workbook takes about a hundred pixels, leaving about eight rows of the grid in sight.
