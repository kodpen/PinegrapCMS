---
name: signature-document-readings
description: Document hash of a signed form and a signed sales quote: what is bound, what stays out, and the readings that keep signatures made with an older hash unchanged.
---

## Are office-use-only fields part of the signed document?
- No. Architect (2026-12-02): a signature binds what the signer was shown and answered; an office-use-only field's definition and answers are outside the hash and the receipt (#12728).
- Symptom fixed: staff filling an office-use field on Edit Submitted Form made the submission read "Document changed since it was signed" and the receipt open with the red warning.
- One field set for hash and receipt: `pg_signature_signed_fields()` (`office_use_only = 0`); `pg_signature_signed_document_hash()` also drops the office-use `form_data` rows. Read from `pg_signature_document_source()`.

## How is a stored hash checked?
- Stored records are never rewritten: `document_hash` is inside the seal, the stamped digest and receipts handed out. No recipe column, no migration.
- `pg_signature_document_matches()` -> `pg_signature_document_hash_matches()` (pure) is true when the stored hash equals any of:
- a. today's recipe: the form's other Signature fields' empty rows are out too (#23143);
- a2. the recipe from #12728 until then, those rows in. Before, a Signature field added to the form and signed in a later sitting made the first signature read "changed";
- b. the recipe until #12728: every field and every answer (older records nobody touched);
- c. recipe b with each office-use answer put back to what the site form stores for a field the visitor does not see: `pg_signature_office_site_value()` (default value, or the folder name with `use_folder_name_for_default_value`, shaped as the `custom_form.php` field loop writes it).
- Equality is the proof each time. A changed visible field definition, answer, information text or consent sentence fails all of them.
- The folder name for (c) is the folder of the form's own page; the site form used the folder of the page it was shown on.

## What still reads "changed", and is accepted?
- An older record (c) cannot rebuild: signed through Add Submitted Form with office-use answers typed in, a default value or folder name changed since, an office-use field added since, a form shown on a page in another folder. These read as before #12728.
- A field switched to or from office-use after signing reads "changed" for a record of today's recipe. Recipe b never held the flag, so an older record with that field's answer kept reads as before (unchanged).

## Which readings has a sales quote's signature?
- `erp_signature_document_matches()` (`includes/erp/signatures.php`) is true when the stored hash equals any of:
- a. today's recipe: b plus the quote's date (`issue_date`) and its stored exchange rate (from #17835 on);
- b. a quote signed from #17677 on: c plus the notes;
- c. older ones: lines, totals, currency, account id, end date, number.
- Out, with the reasons: the total in the home currency (follows from the rate and the lines); the customer's name, address, tax details, e-mail and phone (read live from the account: a corrected title or an erasure would read "changed"); the seller's details, logo and invoice template (presentation, not a term).
- A new term is a new reading on top; an older one is never edited and no signature is worked out again. Details: docs/memory/erp/erp-quote-signature-notes.md

Related: docs/memory/designer/signature-field-evidence.md, docs/memory/designer/signature-receipt-and-output.md
