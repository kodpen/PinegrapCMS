---
name: office-docx-pictures
description: A PNG, JPEG or GIF put into a .docx after a paragraph (office_docx_picture.php, DA6): save entry, parts written, size drawn, refusals
module: office_docx_picture
---

## Which save entry puts a picture in?
- In a save's `paragraphs` list (`office-docx-add-delete.md`): `{after: p, picture: {data, name?}}`. `data` is the picture's bytes in base64 (white space allowed and not counted against the 2 MB, #13995), `name` its description (alt text, one line, at most 255 characters).
- It reads after paragraph p in the order listed beside added paragraphs and tables after the same p. The bar's Picture button that sends it: `office-docx-picture-bar.md`.

## What is taken, and what is refused?
- PNG, JPEG or GIF, known by its first bytes and read by `getimagesizefromstring()` as the same kind, 1 to 20000 pixels a side; anything else is `picture_type`.
- The preview's picture limits (`office-files.md`): one picture over 2 MB (`PG_OFFICE_MAX_IMAGE`) is `picture_large`; a save's pictures together, or the document's `word/media` pictures with the new ones, over 8 MB (`PG_OFFICE_MAX_IMAGES`) is `picture_room`, as the preview would no longer show them. The same picture twice counts twice, as the preview counts each drawing (#13995).
- After a paragraph where none may be added: `add_locked`. Nothing is written when any entry is refused.

## What is written?
- The bytes as `word/media/imageN.png|jpeg|gif`, N the first no entry has (case ignored); the same bytes twice in a save are one part.
- An image relationship of the main part (next free `rIdN`, strict type in a strict document), kept in the links' context so the rels part is written once (`office-docx-links.md`), with a numbering a kind adds in the same save (`pg_office_docx_rel_add()`). The content types build on the ones that kind changed.
- A `Default` content type for the extension, before the overrides, only when `[Content_Types].xml` has none (case ignored); an extension already given another type gets an `Override` for the part. A content types part that cannot be read refuses the save as `unusual`.
- A new paragraph after the anchor holding one `w:drawing` / `wp:inline` / `pic:pic` run, the namespaces declared on that paragraph. It takes only the anchor's alignment (`jc`) and right-to-left direction (`bidi`, #13995), not its style or list: a picture is not a heading.
- Where the default paragraph style (through `basedOn`, then `docDefaults`) sets `lineRule="exact"`, the paragraph gets `w:spacing w:line="240" w:lineRule="auto"`: Word cuts an inline picture to an exact line height (#13995).
- `docPr` id: one past the highest in the main part, its headers, footers, notes and comments (Word reports a clash with a header's logo as unreadable content, #13995); name `Picture N`, `descr` the description.

## What size is it drawn at?
- Its pixels at 96 per inch (9525 EMU a pixel); wider than the text, it is made as wide as the text keeping its shape. The text's width is the table step's (`office-docx-text-width.md`).
- Still taller than the text, it is made as tall as the text: the page's height less the top and bottom margins (their size when negative) of the paragraph's section (`pg_office_docx_picture_text_height()`), 13958 twips when not written. Before the Word picture hunt a phone screenshot was cut at the page's foot.
- A JPEG's EXIF orientation turns the drawing, sized as shown: `office-docx-picture-turn.md`.

## Which picture paragraphs can be deleted?
- A paragraph holding only plain pictures, like one of text: `office-docx-picture-delete.md`.

## What was checked?
- `tests/office_docx_picture_test.php` and `office_docx_picture_hunt_test.php`: the entry's checks, the size, parts, relationships, content types, ids, direction and line spacing, read back by `pg_office_read()`, deletes, a strict document, each refusal leaving the file as it was, the text height. A tall screenshot opened in LibreOffice (PDF): whole on its page. Not opened in Word.

Related: docs/memory/platform/office-docx-add-delete.md, docs/memory/platform/office-files.md
