---
name: office-docx-section-end
description: A paragraph, table or picture added after a Word section's last paragraph stays in that section: the section break moves after it (pg_office_docx_section_move(), #14872)
module: office_docx_paragraphs
---

## Where does what is added after a section's last paragraph go?
- It stays in that section, as Enter does in Word: `pg_office_docx_section_move()` moves the anchor's `sectPr` to the last paragraph added after it (put in CT_PPr order), or to a new empty paragraph after a table added last. An anchor left with an empty pPr loses it.
- Run at the end of `pg_office_docx_paragraphs_add()`, so a split (a text entry and an `{after}` entry) sends the text after the caret into the new paragraph of the same section too.

## Can the anchor then be deleted?
- Deletes are checked after the adds, so the anchor no longer refuses as `delete_section`: the break lives on in the added paragraph. The preview's `edit.keeps` still marks it `section`, as read from the file.

## What did it fix?
- #14872: the break stayed on the anchor, so a line added at a section's end (a cover page ending in a next-page break, a landscape section) opened in Word at the top of the next section, often on the next page. The preview then drew no section breaks, so nothing showed it before Word; now a section that differs is a sheet of its own and an added paragraph is drawn on its section's sheet at once (`office-docx-sheets.md`).

## What width do tables and pictures take there?
- The section they stay in: `pg_office_docx_table_text_width()` counts the paragraph's own break (`office-docx-text-width.md`). #14047 had taken the next section, as the break then stayed on the paragraph.

## What was checked?
- `tests/office_docx_paragraphs_test.php` (`test_office_docx_paragraphs_section_end()`, the save test) and `tests/office_docx_table_test.php` (width after a section break). Not opened in Word or LibreOffice.
