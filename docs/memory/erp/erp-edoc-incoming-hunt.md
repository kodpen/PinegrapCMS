---
name: erp-edoc-incoming-hunt
description: Bug hunt of ERP incoming e-invoices (2026-12-18): the zip reader, the DOCTYPE refusal, the XML size limit, set aside under the row lock; what read clean and what is left
---

## What was fixed?
- `erp_ubl_unpack()` read each central directory entry two fields early (it skipped the modification time and date), so sizes and lengths came from the wrong bytes. A stored (uncompressed) zip came out with the central directory after the XML and could not be read; a zip of several entries (a stylesheet beside the invoice, a folder) was reported as "The zip archive is damaged."
- The 32 MB limit of an entry was checked against the compressed size. A single deflated entry, İşbaşı's usual answer, worked by chance.
- `erp_ubl_read()` refuses a document that declares a DOCTYPE. Entities were not substituted while parsing, but an element's text still read through an entity reference, so a declared entity became the supplier's text.
- XML handed over without a zip is held to the same 32 MB limit (`ERP_UBL_MAX_BYTES`) before the parser builds its tree.
- `erp_edoc_inbox_set_aside()` reads the state under the row's lock, as Link does; before, a Set aside pressed while the document was being taken in wrote `ignored` and invoice 0 over the new draft.
- Tests: `tests/erp_edoc_ubl_test.php` (zip and UBL fixtures built in the test), `tests/erp_edoc_inbox_link_test.php`.

## What read clean?
- Amounts: `erp_ubl_kurus()` rounds with `round()`; line discounts with or without a rate, prices of more than four decimals folded to one unit, a kuruş of VAT per rate group tolerated, line withholding carried with its code, document-level allowances and document-only withholding refused, rounding added only on the document side.
- Double take-in: the import compares status and invoice id under `FOR UPDATE`; a second tab or a double press is refused; a re-read's auto-mark touches only `new` rows and never `status` or `invoice_id` of a decided one.
- Rights and CSRF: both screens pass `validate_erp_access()` (a read-only accountant's POST is refused there) and `validate_token_field()`; the forms are hidden under `USER_ERP_READONLY`.
- Escaping: supplier text, numbers, notes and references go through `h()`; the breadcrumb escapes its label; the UBL download is an attachment, never shown. Translation: `check_lang.php` clean.

## What is left?
- Two documents of a supplier with no account, taken in at the same moment in two tabs, each open a supplier account (the account lookup is outside the lock).
- A foreign currency document whose exchange rate names `TL` lost the supplier's rate, and the invoice was booked at the recorded rate of its day: fixed in PR #22896, `erp_edoc_inbox_rate()`.
- The review screen's Total row marks a difference when the document carries a payable rounding, though the take-in check leaves the rounding out.
- An incoming `IADE` (a customer's return to the store) is offered as a purchase draft; whether it should be is not decided.
