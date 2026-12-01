---
name: form-record-upload-field
description: How Add and Edit Submitted Form draw an upload field and a signature: parts stacked in a frame inside the grid column, never a wrapping input group
---

## How is an upload field drawn?
- `pg_submitted_form_fields_markup()` (`includes/forms/submitted_form_form.php`): a `col-12` column holding one `border rounded p-3` frame, then its parts one under another: the label, a Recycle Bin or deleted note, the image (an image field), the current file as a button, "Replace File:" over the file box, the "choose again" note, and the Delete File switch for an optional field.
- A signature, shown or drawn, gets the same frame inside its column.

## Why not an input group?
- The parts were one `input-group` with `flex-wrap`. At 390 px it fell into loose boxes with mismatched corners, "Replace File:" alone on a line and "or" stuck to the file box. The frame was drawn on the column, gutters included, so it stood past every other field's edge (bug hunt of 2026-12-01).

Tests: `tests/submitted_form_upload_field_look_test.php`.
