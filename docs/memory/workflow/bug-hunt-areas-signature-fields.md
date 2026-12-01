---
name: bug-hunt-areas-signature-fields
description: The bug hunt in signature fields (signature-fields, 2026-12-01, #12726): five faults fixed, one issue (#12728), what was read clean, what is left
---

## Which area was it?
- `signature-fields` of `bug-hunt-areas-13.md`: `includes/fn/signature.php`, `includes/erp/signatures.php`, `assets/js/signature_pad.js`, `signature_receipt.php`, and where a signature is drawn and shown (custom form, list view, confirmation, receipt). Quote screens were read by the ERP quotes hunt (`bug-hunt-areas-erp-quotes-purchase-orders.md`).

## What was fixed? (#12726)
- A custom form with the system layout (no custom layout) drew a signature field as its label beside an empty cell, with no capture script: a required signature could never be given. `get_form_info()` now draws `pg_signature_field()` in a row spanning both cells (the pad prints its own label and star, so it gets the label as written) and sets `signature_exists`; `get_custom_form_screen_content.php` then loads `pg_signature_includes()`.
- With object storage on, the move job sends signature PNGs to the store and removes the local file; `pg_signature_image_matches()` read only the file directory, so every moved signature read "Signature file changed since it was signed" and the receipt opened with the red "replaced or removed" warning. It reads through `pg_file_reader_path()`, as the ERP check does.
- A `^^signature^^` token in a form list view printed nothing: the selects read `form_data.data`, empty for a signature. They read the file name for `file upload` and `signature`.
- The receipt said the stamped digest is rebuildable from what it prints, but printed the signing time only as a local date without its zone; the digest takes Unix seconds. The Stamped digest row now prints `pg_signature_stamp_time_line()`.
- An ERP signature cut the browser string with `mb_substr()` and sealed it; a byte that is not UTF-8 is dropped by the column, so the record failed its seal and the quote PDF printed no signature. It goes through `pg_signature_record_text()` as the form signature does.

## What became an issue?
- #12728: the document hash covers office-use-only answers, so staff filling one marks every signed submission "Document changed since it was signed". Decided and fixed in #12728: office-use fields are outside the signed document, older records read three ways (`designer/signature-document-readings.md`).

## What was read clean?
- PNG decode (size before decode, GD re-encode, dimension caps), stroke cleaning, the unique key and the check before the file write, temp file and rename, the seal material, `hash_equals` checks, the stored-answers hash after the field loop, delete with the submission, the API refusing signature answers, edit save passing over a signature, the receipt's access check (same as the submitted form screen), the TSA request (address check, cap, minimal DER nonce).

## What is left?
- `signature_pad.js`: a pad restored only from its image (no strokes) loses the drawing on the first resize, and new strokes after a restore restart the time count at 0. Rare (strokes are posted with the image); not changed.
- A sandbox check needs the field's upload folder public: `get_file.php` grants a form attachment only through a view that prints the field.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/signature-field-evidence.md, docs/memory/designer/signature-receipt-and-output.md
