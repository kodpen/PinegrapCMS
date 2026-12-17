---
name: office-docx-sheets
description: A Word document drawn one sheet a section when the sections differ (a landscape part among portrait pages), each as wide as its page; a table held inside its sheet by its grid's widths (#15833)
---

## How are a document's sections drawn?
- `pg_office_docx_read()` reads each section's page (`pg_office_docx_sections()`): a section ends at the body paragraph whose `pPr` holds a `sectPr` (content controls included, table cells never), the last at the body's own `sectPr`.
- `pg_office_docx_section_page()` reads `pgSz` and `pgMar` in twips: a size missing, zero, under 2 in or over 24 in gives the default sheet (12240 wide, the preview's 72/96 px margins); `orient="landscape"` with a portrait pair swaps them, as Word reads it; a margin missing, negative or over a third of its side keeps the default; the gutter goes on the left.
- Sections that all have the same page, or a single one, give the markup as before, byte for byte (`pg_office_docx_sheets_differ()`). Otherwise each section is wrapped in `<div class="office-section" data-page="width top right bottom left">` in CSS px (1440 twips = 96 px); an open list is closed at the section's end. The 600,000 character limit counts all sheets together.

## How does the viewer draw the sheets?
- `renderDocument()` finds the `.office-section` children (`docSheets()`), marks the paper `.office-paper-stack` and sets each sheet's `--office-page-width` and `--office-page-margin`. The stack lays the sheets out 1.5rem apart (.5rem on a phone), each `max-width` its page and padded by its margins; under 600 px of view the small margins of the one sheet. What cannot fit scrolls `.office-doc` sideways, never the page.
- The paper stays the one editing host (`office-docx-page.md`): the caret, the arrows, a selection and Undo cross sheets. A paragraph or table added after a section's last paragraph is put beside it, so on that sheet, as the save keeps it in that section (`office-docx-section-end.md`). `docParts()` lists the top-level parts of every sheet, so a part with no paragraph is still shut.

## How is a table held inside its sheet?
- `pg_office_docx_table_shares()`: when every `gridCol` has a width, the columns get their share of the grid as percentages (`<colgroup>`), the table `width` its `tblW` (twips, or pct in fiftieths or "n%"; auto: the grid's sum) over the sheet's text width, at most 100%; inside a cell the shares only. Such a table is drawn `.office-table-sized` inside `.office-table-box`, which scrolls sideways with a scroll shadow when its cells still cannot fit. A table without grid widths is drawn as before.
- Before #15833 `tblW`, `tblGrid` and `sectPr` were skipped: one 816 px sheet for all, and a landscape section's wide table ran out of the sheet on the right.

## Who draws it?
- The File Manager's file window and Quick Look, and a channel's preview: all through `renderDocument()`. A note made from a document (`includes/fn/note_docx.php`) writes a file and never uses the reader.

## What is not drawn?
- Page breaks inside a section, headers and footers, columns of text, page numbers.

## What was checked?
- `tests/office_docx_sheets_test.php` (the page, the walk, the drawing, the shares) and the source checks in `tests/office_document_page_test.php`.
- Sandbox, File Manager file window, a portrait / landscape (12-column table) / portrait document at 1440 and 390 px, light and dark: sheets 816/1056/816 px at 1440, the table inside its sheet, at 390 the table scrolling in its own box and the page not; Enter at the first section's end added the paragraph on that sheet, the arrows crossed to the next sheet. Not opened in a channel's preview, Firefox or Safari.

Related: docs/memory/platform/office-docx-page.md, docs/memory/platform/office-files.md, docs/memory/platform/office-docx-section-end.md
