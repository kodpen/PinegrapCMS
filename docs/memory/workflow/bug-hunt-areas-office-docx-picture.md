---
name: bug-hunt-areas-office-docx-picture
description: Bug hunt of a picture put into a Word document (2026-12-06): media part, relationship, content type, drawn size, ids (office_docx_picture.php); what was fixed, what read clean, what was left
module: office_docx_picture
---

## Which area and files?
- A picture put into a .docx after a paragraph from the document bar's Picture button, in the file window and a channel's preview: `includes/fn/office_docx_picture.php`, `tests/office_docx_picture_test.php`. Hunted in PR #13995. The page script (`pg_office_view.js`) and the hosts were read, not changed.

## What was fixed?
- The drawing id was one past the main part's only: after a header holding a logo, the new picture took the logo's id, which Word reports as unreadable content. Headers, footers, notes and comments now count.
- A picture's base64 sent in MIME lines was counted with its line breaks, so a picture under 2 MB was refused as over 2 MB.
- After a right-to-left paragraph the picture stood at the left: its paragraph now takes `bidi` as it takes `jc`.
- In a document whose Normal style (or its base, or the defaults) sets an exact line height, Word cut the picture to a thin strip; its paragraph now sets single lines there.
- The same picture twice in a save was counted once against the 8 MB room while the preview counts each drawing; it now counts each time.

## What read clean?
- The kind sniffed and confirmed by `getimagesizefromstring()`, side and byte limits, the description cleaned and cut; a part name no entry has (case ignored); the relationship through `pg_office_docx_rel_add()`; a `Default` only for an extension without one, an `Override` for one given another type; strict namespaces; the size made as wide as the text, a column or a cell; which picture paragraphs may be deleted.

## What was left?
- A JPEG's EXIF orientation is not read: a phone photo taken upright is written at its stored (sideways) size. Not changed, since how Word and LibreOffice treat the orientation of an embedded picture was not checked.
- A `bidi` or exact line height coming from the anchor's own style (not the default paragraph style) is not looked at.
- The 8 MB room counts every `word/media` picture, also one the preview does not draw (over 2 MB, only in a header); a few saves are refused that the preview would show.
- Not opened in Word or LibreOffice.

Related: docs/memory/platform/office-docx-pictures.md, docs/memory/workflow/bug-hunt.md
