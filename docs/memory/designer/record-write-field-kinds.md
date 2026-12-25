---
name: record-write-field-kinds
description: Which collection fields record edit in place writes, with which control kind (text to reference, RW3), how a field of several values travels as one string, and what refuses a choice
module: record_edit
---

## Which kinds does pg_rec_edit_control() give?
- `text`: text box (a duration too, read by the edit screen's check), e-mail, plain text area. `rich`: formatted text area. `number`: number kind. `date`: date. `picture`: image kind of a file upload.
- From RW3 (`record-write-on-page`): `address` (slug kind, the text the record's address is made from), `choice` (a pick list of one value, radio buttons), `check` (check boxes, a pick list of several), `reference` (reference kind of a text box, pick list, radio buttons or check boxes).
- Not written from the designer: products, pages, rows, date and time, time, other files, signatures, information. A choice or check box field with no option rows (a lone box) is left out of the read.

## How does a field of several values travel?
- As one string, by `separator` (`pg_rec_edit_separator()`): check boxes and a pick list of several join their `form_data` rows with `\n` in id order; a reference text box keeps its one row with commas (','); a field of one value has ''.
- The writer splits a `\n` value into rows again (`pg_rec_edit_value_rows()`, blanks dropped; none ticked writes no row) in the liveform `pg_submitted_form_save_value()` reads.
- The changed-meanwhile check compares these strings byte for byte, as for any field.

## What does the read add?
- Per field `separator` and `options`, a list of `{value, label}` in the form's order (a list, so codes of digits keep their order): the option rows, or for a reference the records of its collection that the site shows (`pg_reference_visitor_options()`, at most 500) and the ones the field holds.

## What refuses a choice?
- `pg_rec_edit_option_refusal()` after the edit screen's checks: each value must be an option or a value the record holds now, so an option the list has since lost may stay. A reference's codes are checked by `pg_coll_check_field()` against the options the read gave.
- Required: none chosen or no box ticked is "… is required." (`pg_rec_edit_value_refusal()`); an address keeps its field's maximum length like a text.

## Where are they edited?
- `address` is a line of text in place where the page prints it (`record-edit-in-place-spots.md`); the others only in the side panel (`record-write-fields-panel.md`).

## Which test guards it?
- `tests/record_edit_test.php`: `test_record_edit_control`, `_separator`, `_option_refusal`, `_options_out`, `_save_writes_rows`, `_stored`.

Related: docs/memory/designer/record-edit-in-place-server.md, docs/memory/designer/record-write-fields-panel.md
