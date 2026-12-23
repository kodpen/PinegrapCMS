---
name: signature-typed-name
description: Signing a signature form field by typing the name: what is posted, the server-drawn picture, the strokes column, allowed letters, where "not drawn" is said, the privacy export.
module: signature
---

## Can a signature field be signed without a mouse or a finger?
- Yes. Under the pad stands the button "Type your name instead"; it swaps the pad for a text box, and "Draw your signature instead" swaps back. Each side keeps what it holds; only the one in use is posted. Either fills a required field.
- Owner (2026-12-22): every signature field offers it, with no setting, because the pad alone shuts out whoever signs with a keyboard or a screen reader.
- Existing pages get it without being generated again: `pg_signature_field()` draws the field.

## What is posted and who draws the picture?
- The field's value is a PNG data URL for a drawing and `typed:<name>` (`PG_SIGNATURE_TYPED_PREFIX`) for a name. The text box has no `name` attribute; `signature_pad.js` writes the hidden input.
- `pg_signature_png_from_data_url()` draws the PNG from the name, so the picture and the recorded name are the same from the start and no picture from the browser is used. Callers (`custom_form.php`, `add_submitted_form.php`) did not change.
- `pg_signature_typed_drawn()` remembers, for the request, which picture came from which name; `pg_signature_store()` records by the picture, whatever strokes were posted. A record can neither name somebody else nor pass for a drawing.

## What does the `strokes` column hold?
- A drawing: a list of strokes. A typed name: `{"method":"typed","name":"…"}`, non-ASCII letters escaped. Read it with `pg_signature_typed_name()` ('' for a drawing).
- No new column and no new seal version: the seal already covered `strokes`, so older records verify as before.

## Which names are refused?
- Empty or without a letter, over 100 characters (`PG_SIGNATURE_NAME_MAX`), or with a character the font lacks: `pg_signature_typed_name_problem()`. The reason stands under the box and, the same sentence, in the alert at the top (`pg_signature_refusal_message()`).
- Font: dompdf's `DejaVuSerif-Italic.ttf` (Latin with Turkish, Greek, Cyrillic, Armenian, Georgian). Arabic, Hebrew, Indic and East Asian names are refused with "Type it in Latin letters, or draw your signature" (chosen over drawing an unreadable picture; it names both ways out, and the pad is one press away with the typed text kept): GD neither joins letters nor writes right to left, and a missing glyph is an empty box.
- `#` and `;` are refused because `imagettftext()` reads `&#65;` as the character it names.
- GD built without FreeType: the field offers drawing only (`pg_signature_typing_ready()`).

## Where is it said that the signature was not drawn?
- `pg_signature_display()` (submitted form screen) and the receipt's first row, "How it was signed", through `pg_signature_method_note()`. A new screen that prints a signature prints this note too. Never write that it equals a wet signature.
- A `^^field_name^^` token prints the picture alone, without the note.

## Does a person's own data export say how they signed?
- Yes. Each row of the export's `signatures` section carries `method` (`drawn` or `typed`) and `typed_name` (the name, empty for a drawing), read with `pg_signature_typed_name()` by `pg_privacy_export_signature_row()`.
- The raw `strokes` value never leaves: they prove the picture and are not for reading. A record without strokes, or from before typing existed, reads `drawn`, as nothing else was possible then.

## Does the ERP quote pad offer typing?
- No. It shares `signature_pad.js`, which offers typing only where the markup carries the name box and the button.
- A quote's signature is a drawing: `erp_signature_store()` refuses a picture written from a typed name (`erp_signature_is_drawing()`), because the ERP record has no column that could say so.

Related: docs/memory/designer/signature-field-evidence.md, docs/memory/designer/signature-receipt-and-output.md
