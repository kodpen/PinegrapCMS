---
name: signature-in-record-widget
description: A signature field bound in a form list view or form item view widget prints the picture in text, the file's address in an attribute or condition; missing, double and filtered signatures
module: widgets, widgets_entity_fields
---

## What does a widget that shows a form's records print for a signature field?
- In text the signature's picture, through the `signature` branch of `prepare_form_data_for_output()`, with the note of a typed name: what the same token prints in a view with a written layout (#18829, PR #18852).
- `form_data.data` of a signature is empty: the drawing is a file and its name comes from `files`. `pg_sw_index_form_data()` (`includes/fn/widgets.php`) takes that name as the value and keeps the type `signature`; before, it read the name only for a `file upload` and the element printed nothing.
- The queries of the list, the record view and a reference field's records all join `files` for any type of field, so no query had to change.

- In an e-mail (a designed page sent as one) the words "Signed", or how it was signed: no picture loads there.

## What does it print where markup is no markup?
- The file's address: in an attribute (`src`, `href`, `alt`), in a `textarea`, and in the hidden carrier a condition or an attribute reads, which drops tags (a drawn signature would read as empty). `pg_sw_token_wants_text()` finds the place, `pg_sw_signature_output()` writes the value.
- A link bound to the field for both its address and its words shows the picture and opens it. A signature has no `__file_name` token: its file's name is generated and tells a reader nothing.
- A text filter (`%%upper%%`) leaves a signature alone, in an attribute too.

## What about a missing signature, or two?
- Not signed, or the file's row deleted: an empty value, so no broken picture, `pg-hide-if-empty` drops the element and "is empty" holds.
- Two signature fields each print their own by name; under a label they share, both pictures (an attribute takes the first one's address). A signature and another kind of answer under one label are not joined: the first one given stands.

## What does it never do?
- Its file name does not become the record's title or summary (`pg_sw_entity_post_values()` passes over a signature with that RSS role), and it is not translated (only text boxes and text areas are).
- It does not change who may open the file: `get_file.php` decides, as for an upload ([[designer-form-uploads-for-readers]]).

## Where are the tests?
- `tests/signature_in_record_widget_test.php`.

Related: docs/memory/designer/signature-receipt-and-output.md, docs/memory/designer/designer-form-uploads-for-readers.md
