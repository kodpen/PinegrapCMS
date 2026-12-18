---
name: office-docx-picture-hunt
description: Bug hunt of a picture put into a Word document (office_docx_picture.php, 2026-12-18): what was fixed, what read clean, what was left
module: office_docx_picture
---

## What was fixed?
- A picture taller than the page's text (a phone screenshot, 1170 × 2532 px on A4) was made only as wide as the text, 13.6 inches tall on 9.7 inches of text: LibreOffice put it on the next page and cut it at the foot, as Word does. It is now made as tall as the text too (`office-docx-pictures.md`).
- A JPEG stored on its side with an EXIF orientation (a phone photo from a channel's Upload, which sends the device's bytes) showed upright in the preview but sideways in the saved file. The drawing is now turned by the orientation (`office-docx-picture-turn.md`).
- Both checked by `tests/office_docx_picture_hunt_test.php` and in LibreOffice (PDF render beside the browser's upright picture).

## What read clean?
- The part under `word/media` (a name no entry has, case ignored, an existing `IMAGE1.PNG` kept), the relationship, the `Default` content type only when missing.
- The size at 96 dpi and shrunk to the text width: a landscape section, a section break moved to the picture's paragraph after a section's last paragraph, a picture in a table cell (cell width less margins).
- Two pictures after the same and after different paragraphs, the same picture twice as one part, the reading order kept.
- Refusals: over `PG_OFFICE_MAX_IMAGE`, the room over `PG_OFFICE_MAX_IMAGES`, a PDF sent as a picture (`picture_type`), a signed document (`_xmlsignatures`), a protected one (`documentProtection`). Each read back by `pg_office_read()` and opened in LibreOffice.

## What was left, and why?
- A PNG's or JPEG's own resolution (pHYs, JFIF density) is not read: 96 per inch, as `office-docx-pictures.md` says and the preview draws it.
- The text height ignores a header taller than the top margin (Word then starts the text lower): a picture exactly as tall as the text may still go to the next page there, whole.
- Not opened in Word; Word's own way of writing a turned inline picture was followed.

Related: docs/memory/platform/office-docx-pictures.md, docs/memory/platform/office-docx-text-width.md
