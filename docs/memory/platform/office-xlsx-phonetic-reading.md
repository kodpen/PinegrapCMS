---
name: office-xlsx-phonetic-reading
description: A Japanese Excel's phonetic reading (rPh) beside a text is left out of every xlsx text read: the preview, the importers and the editor (#13548, PR #13559)
module: office
---

## What is an rPh run and why is it left out?
- A Japanese Excel keeps each text's furigana reading in `<rPh sb=".." eb=".."><t>…</t></rPh>` inside the shared string `<si>` (and an inline `<is>`), with a `<phoneticPr>` beside it. Excel shows only the text.
- `pg_office_reader_text()` (office.php) passes over every `<rPh>` subtree, so a cell reads `漢字`, not `漢字カンジ`.

## What did the user see before?
- A .xlsx from a Japanese Excel previewed and imported `漢字` as `漢字カンジ` (#13548): the reader joined every text node of `<si>`, the reading included.

## Which reads go through it?
- `pg_office_xlsx_strings()` (the preview and `pg_sheet_xlsx_rows()` of the importers), `import_products_f.php`'s shared strings, and the editor's cell reads in `office_edit.php`.
- Inline strings in the preview are read by `pg_office_xlsx_cell_parts()`, which takes only `<t>` and `<r><t>`, so they never carried the reading.

## Tests
- `tests/office_xlsx_reader_test.php`: `test_office_xlsx_reader_phonetic_reading_left_out`.
- `tests/office_dom_ceiling_test.php`: the `readString()` reference leaves `<rPh>` out.
