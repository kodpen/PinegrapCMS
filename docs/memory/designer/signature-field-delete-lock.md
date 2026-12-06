---
name: signature-field-delete-lock
description: A signed Signature field, and an Information field of the signed document, is not deleted from a classic custom form (#14099): the count, both delete paths, the message
module: signature
---

## Can a signed Signature or Information field be deleted from a classic custom form?
- No. Owner (2026-12-06): a field whose signed submissions exist is not deleted, because its values, drawing and text are what the `form_signatures` records are checked against (seal, document hash, image hash).
- Symptom fixed (#14099): Delete Selected on View Fields (`delete_fields.php`) or Delete on Edit Field (`edit_field.php`) took the field's `form_data` rows and drawn PNG (`files` row and file) while its `form_signatures` rows stayed, pointing at nothing; the submission showed no signature and its seal and hash could no longer be checked.
- Nothing else is deleted differently: other fields, and these fields on a form nobody signed, go as before with their submitted values.

## Which fields are held, and by how many submissions?
- Pure rule: `pg_signature_field_delete_lock($field, $field_signed, $page_signed)` (`includes/fn/signature.php`, test `tests/signature_field_delete_test.php`).
- Signature field: the submissions signed with it, `COUNT(DISTINCT form_id)` of `form_signatures` by `form_field_id`.
- Information field that is not office-use-only (the field set of `pg_signature_signed_fields()`): every signed submission of its page, `COUNT(DISTINCT form_id)` of `form_signatures` by `page_id`. An office-use-only Information field is outside today's signed document and is deleted as before.
- The database side: `pg_signature_field_signed_count($field_id)` returns `count`, `name`, `type`; count 0 when there is no `form_signatures` table.

## What does each screen do with a held field?
- Only a custom form (`$form_type == 'custom'`) is checked; a designer form's fields are never deleted on these screens anyway (the canvas reconcile `pg_cf_reconcile_page_form()` keeps `signature` and `information` rows).
- Delete Selected: the held field is skipped, the other ticked fields are deleted as today; one error per held field on View Fields.
- Edit Field's Delete: nothing is deleted; the screen comes back with the error and the posted form (`add_fields_to_session()`): without a posted form in the session the screen calls `remove_form()` and the error is dropped unseen.
- Message (`pg_signature_field_delete_refusal()`, HTML; the name escaped in a `text-break` span, which a 390 px screen needs for a long one-word name): "The field {name} was not deleted, because {n} submitted form(s) are signed with it." or "… because its text is part of the document signed in {n} submitted form(s)."

Related: docs/memory/designer/signature-field-evidence.md, docs/memory/designer/signature-document-readings.md
