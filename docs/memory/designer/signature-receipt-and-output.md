---
name: signature-receipt-and-output
description: Signature evidence receipt, the ^^field^^ token output, the h() ampersand pitfall, and why 'signature' was added to the form_fields.type enum.
---

## What must the evidence receipt show?
- `signature_receipt.php` -> `pg_signature_receipt_html()` shows exactly the set the hash covers, no more: for the "document unchanged" line to mean anything, shown == hashed. `pg_signature_document_parts()` and the hash take the field set from `pg_signature_signed_fields()`, so office-use-only fields and their answers are not printed (#12728). If you add something to the hash, add it to the receipt.
- If the document changed, the warning goes at the very top: the rest of the receipt is the document's current state, and the reader must know that is not what was signed before reading it.
- A replaced or removed drawing (`pg_signature_image_matches()` false) gets its own warning at the top too; a record from before the digest was kept shows a dash on the "Signature file" row.

## Which checks must a screen that prints an integrity verdict run?
- All three: seal (`pg_signature_verify()`), document (`pg_signature_document_matches()`), drawing (`pg_signature_image_matches()`). The seal covers the file id, not its bytes, so seal + document alone call a swapped PNG "Record intact · Document unchanged".
- Submitted-form views print `pg_signature_verdicts()` through `pg_signature_display()`; until #7192 the display skipped the drawing check and only the receipt caught a swapped file.
- ERP: the quote screen reads seal && drawing as "intact"; `erp_signature_document_block()` prints no signature in the PDF unless document, seal and drawing all match (same PR). The external API's `seal_valid` is the seal alone.

## How does a `^^field_name^^` token render a signature?
- It prints the signature, not its name. Single point: the `signature` branch of `prepare_form_data_for_output()`, given the drawing's file name: the item view and e-mails join `files` for any row with a file; the list view's selects read the file name for `file upload` and `signature` alike (#12726; before, it read the empty `form_data.data` and printed nothing).
- The custom form confirmation screen prints no signature and only a file upload's name: `get_file.php` refuses an attachment there (it is not a view that grants it), so an image would be broken.
- HTML-requesting call gets `<img>`, plain-text call gets the URL; neither gets a control. The `<img>` carries `background-color:#ffffff`, as the ink is dark on a transparent PNG and could not be seen on a dark page or e-mail (#18790); the words under it keep the page's colour. A new place that prints the picture gives it a white ground too. A typed name's note follows both (`pg_signature_file_method_note()`, which finds the record by the file name; an unknown file prints as before).

## Why do signature links 404 when clicked?
- Pass the query-string separator to `h()` as `&`. An address already written `&amp;` comes out of `h()` as `&amp;amp;`, the browser sends a parameter named `amp;x` and the endpoint finds its value empty.
- Symptom: a link that works when typed but 404s when clicked. Test links by clicking, not by typing in the address bar.

## Why is 'signature' in the `form_fields.type` enum when other controls are not?
- General rule (see form palette): never add to the `form_fields.type` enum, because an unknown type in the palette falls back to a text box, which is acceptable.
- Not acceptable for signature: legacy field screens read the type from this column to decide what to draw, validate and where to write; falling back to a text box would show an empty text box instead of a signature. So `'signature'` was added.
- When adding, extend the enum from the existing definition, never retype it: the column accumulated values over the years and a literal list silently drops values added after that line (`upgrade_2026_4_4_signature_field()` is the example).

Related: docs/memory/designer/signature-field-evidence.md, docs/memory/designer/designer-form-palette-and-fields.md
