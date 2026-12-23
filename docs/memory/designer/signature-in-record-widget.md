---
name: signature-in-record-widget
description: A signature field bound in a designed form list view or form item view widget prints the signature's picture as a written layout does; where its file name comes from, and what stays empty
module: widgets
---

## What does a widget that shows a form's records print for a signature field?
- The signature's picture, through the `signature` branch of `prepare_form_data_for_output()`, with the note of a typed name: what the same token prints in a form list view or form item view with a written layout (#18829).
- `form_data.data` of a signature is empty: the drawing is a file and its name comes from `files`. `pg_sw_index_form_data()` (`includes/fn/widgets.php`) takes that name as the field's value and keeps the type `signature`; before, it read the name only for a `file upload` and the element printed nothing.
- A record without a signature, or one whose file row is gone, gives an empty value: no picture is printed.

Related: docs/memory/designer/signature-receipt-and-output.md, docs/memory/designer/designer-form-uploads-for-readers.md
