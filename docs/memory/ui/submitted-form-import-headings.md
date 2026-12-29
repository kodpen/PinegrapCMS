---
name: submitted-form-import-headings
description: Import Submitted Forms: a heading is a field's name or its label, what the screen says about the chosen file before the import, and how a quote after a backslash is read
module: submitted_form_import, import_dates
---

## Which field does a heading fill?
- The field of that name (the column's collation, `pg_field_form_pick_by_name()`). Only when no field of the form has the name, the field with that label: `pg_submitted_form_import_by_label()`.
- A label is compared as plain text (`pg_submitted_form_import_label_text()`: no HTML, entities read, spaces as one, an ending ":" or "*" left out): written just so first, then without case, then without diacritics. İ, I, ı, i are one letter; が stays other than か.
- A label two fields have fills neither; the heading is named with both names.
- A field a column fills by its name, wherever that column stands, is not filled again by a label.
- The name of an information block or a signature fills nothing and is not tried as a label.

## Where is a label never read?
- In a file that starts with the export's record columns: its headings are names, and the old name of a field renamed since could be another field's label.
- Where the map is asked with a stored name (`$labels` false, `pg_record_import_write_part()`): the options of the field a value is written to.

## What does the screen say before the import?
- With the file and the form chosen: the number of records, the headings that name no field, that are the label of two, that are repeated, that fill a rows field, and which were read by a label; one blue line when all fit. With no usable heading: what a heading has to be, with an example from the form. A workbook gets a box a sheet.
- It is the `told` of the `read_dates=1` answer that asks about the dates (`submitted-forms-import-date-order.md`): one upload, one reading of the file (`pg_import_dates_told()`). Import Contacts, Import Users and Import Key Codes pass no `$tell` and answer the marks alone.
- With "Correct existing records" chosen the box is hidden: the preview says the same sentences (`pg_submitted_form_import_notes()`), as does the import's result.
- Whoever may not edit the form's folder gets an empty `told`.
- Before, the columns left out were named only after the records had been made without them.

## How is a quoted cell ending in a backslash read?
- `pg_csv_row_read($handle, $separator, $width)`. Excel, LibreOffice and the panel's exports (`pg_csv_export_line()`) write `"C:\"`, plain CSV; `pg_sheet_import_csv_line()` (converted workbooks, files exported before #23527) writes `"C:"\` for `fgetcsv()`'s backslash escape. Before, only the second was read right: the first swallowed the cells after it.
- A row where a quote follows a backslash is read with the escape when it is well formed so, every cell quoted and one for each of the `$width` headings; else as plain CSV (escape `"\0"`, which PHP 7.1 takes) when it is well formed so.
- Left: a line break right beside a backslash and a quote can end a row both ways; the escape is taken.

## Traps
- `clear_warnings()` stands beside `clear_notices()` on the screen: without it an import's warnings came back on every visit.

Tests: `tests/submitted_form_import_test.php`, `tests/record_import_test.php`.

Related: docs/memory/ui/submitted-form-import-export.md, docs/memory/ui/record-import-engine.md, docs/memory/core/csv-escape-argument.md
