---
name: signature-receipt-signer-file
description: What the signature evidence receipt says of a signer whose account was deleted or erased and of a file sent with the form, and why the fingerprint does not change.
---

## Who does the receipt name under "Signed by"?
- The account's username; "Deleted user #<id>" when the record holds a user id whose account is gone; "Guest" only without an id (`pg_signature_signer_name()`). Until #23250 a deleted signer read "Guest".
- An erasure of personal data deletes the account, so the number is all that is left: never print a name kept elsewhere in its place.

## What does the receipt say of a file sent with the form?
- An answer whose `form_data.file_id` is set says a file was attached, or that it has been deleted since (its `files` row is gone), and that the file itself is not part of the signed fingerprint. Never its name, which is its address. Until #23250 it read "—", as an empty answer does.
- "Delete File" on Edit Submitted Form empties `file_id`: nothing is left to tell it from an upload never sent, so the row is a dash.
- `pg_signature_attached_files()` reads this apart from `pg_signature_document_source()`: the hash covers the upload's empty text only, so receipts made before still check.

## Where else is the signer or the file shown?
- Nowhere else is the signer named: the receipt is one page, and its print view is the PDF. The submission's screen prints the picture, how it was signed, the date, the address and the verdicts (`pg_signature_display()`); in an e-mail, and to a visitor the file is closed to, the `^^field^^` token says "Signed" or how it was signed; the API gives the picture's file.
- Edit Submitted Form tells a deleted upload itself ("The attached file was deleted from the File Manager.").

Tests: `tests/signature_receipt_signer_file_test.php`.

Related: docs/memory/designer/signature-receipt-and-output.md, docs/memory/designer/signature-document-readings.md

## What does an e-mail say of a signature?
- An e-mail says "Signed", or how it was signed, as neither the drawing nor its address opens without a session: a view's page (`pg_form_view_signature_text()`, #23276), a designed page's widget (`pg_sw_signature_output()`, #23895) and the text or subject the owner writes in the form's settings (`get_variable_submitted_form_data_for_content()`, #23408).
