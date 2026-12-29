---
name: signature-field-evidence
description: Signature form field (form_fields.type 'signature'): legal status, seal vs document hash, and the immutable capture and storage rules.
---

## What is the signature field and is it a qualified e-signature?
- Core `includes/fn/signature.php`; capture `assets/js/signature_pad.js`; type `form_fields.type = 'signature'` (custom forms only; `view_fields.php` / `add_field.php` / `edit_field.php`).
- It is NOT a qualified e-signature (e-imza) and does not replace a wet signature under Law 5070. It is an ordinary electronic signature; its value is entirely the record stored next to it. Never write on screen or in a document that it is "legally the same as a wet signature".

## Which three questions does it answer, and with what?
| Question | Answer |
|---|---|
| Was this record edited later? | `seal` (HMAC, `ENCRYPTION_KEY`) -> `pg_signature_verify()` |
| Did the signed document change later? | `document_hash` -> `pg_signature_document_matches()` |
| Is the drawing on disk the one signed? | `image_hash` -> `pg_signature_image_matches()` |
- The seal alone is not enough: editing the contract-text `information` field in the panel (no DB touch) moves the signature under another document.
- The hash covers the definitions of the fields a visitor sees (labels and `information` contents), their answers and the consent sentence; office-use-only fields (definition and answers) and the signature's own value are outside it (#12728). Field set: `pg_signature_signed_fields()`; how older records are read: `signature-document-readings.md`.
- Both sides read the answers from the stored `form_data` rows (`pg_signature_stored_document_hash()`): `custom_form.php` and `add_submitted_form.php` write the signature's row without a file, then call `pg_signature_store_pending()` after their field loop, which hashes, stores the record and sets the row's `file_id`. Until #5131 the signing side hashed the posted values (a ticked box as a one-item list, a date as typed), so such documents always showed "changed"; records written before keep their old hash.

## Which invariants must every change keep?
- Lock is in the schema: `UNIQUE (form_id, form_field_id)`; no second signature for the same field of a submission.
- A signature given is displayed, never submitted again (an editable signature is not evidence). The one left empty in a form saved for later is signed by its sender (`ui/submitted-form-edit-signature.md`). A new screen showing it calls `pg_signature_display()`.
- Time, address and identity never come from the request: `signed_at` is server time; address via `waf_client_ip()` (behind a CDN `REMOTE_ADDR` is the edge).
- A drawing's browser PNG is re-encoded through GD (`pg_signature_png_from_data_url`): the data URL is attacker-controlled and a PNG+PHP polyglot stops being both after GD. No GD: refused. Size is rejected before decoding.
- The image is a `files` row (`attachment = 1`, `optimized = 1`); `form_data` points to it by `file_id`. Never write base64 into `form_data.data` (that column is searched content).
- `strokes` are stored: order and timing of movement is the only thing separating a pasted picture from a drawn signature. For a signature given by typing the name the column holds the method and the name instead (`signature-typed-name.md`).
- The layout generator emits a call, not markup: `<?=pg_signature_field($custom_form_fields['<id>'])?>`. The pad is canvas + name box + hidden inputs + buttons + script agreeing; markup would freeze an old copy of that trio on every page.
- `touch-action: none` on the canvas is required: otherwise dragging on a phone scrolls the page and nothing draws.
- The field label is the consent sentence, stored as `consent_text`. Long text goes in a separate `information` field (also hashed).
- `pg_signature_ready()` probes the table AND the enum value (bridge rule): an install with the code but no DB upgrade never offers the field type.

Related: docs/memory/designer/signature-receipt-and-output.md, docs/memory/designer/signature-typed-name.md
