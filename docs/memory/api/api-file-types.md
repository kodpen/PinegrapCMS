---
name: api-file-types
description: The types POST /files takes (pictures, pdf, docx, xlsx, pptx, txt, csv) and how the bytes are checked against the name: the office package, macros refused, plain text, a name without an extension
---

## Which types, and which stay closed?
- `api_files_allowed_types()` (`includes/api/resources/files.php`): jpg, jpeg, png, gif, webp, pdf, docx, xlsx, pptx, txt, csv. Before, an application that made a price list or a document for a page could not upload it.
- Architect (2027-01-01): the last five are taken for pages; macro types (docm, xlsm, pptm), the old binary ones (doc, xls, ppt), SVG and HTML stay closed; a form's upload fields and pictures take what they took (`api_files_form_field_types()`, `api_files_picture_types()`). Reason: an application prepares a price list or a document and links it on a page (channel message 14648).
- The size limit is one for all: `api_files_size_limit()`.

## How is an office file checked?
- `api_files_office_type()` answers docx, xlsx, pptx or ''. The file starts as a ZIP; `_rels/.rels` names its main part, which must be in the archive, and `[Content_Types].xml` gives that part's type (its own or its extension's).
- Only these two parts are unpacked, each only when it declares at most 1 MB, so a zip bomb in another part is never opened. A broken ZIP, a plain archive, a template or slide show under these names and a file with a password (no ZIP) are refused.
- A macro anywhere refuses it with its own sentence (`api_files_office_has_macro()`): a macro-enabled or VBA content type, a `vbaProject*.bin` or `vbaData.xml` part, an Excel 4 macro sheet.
- Without PHP's zip or xml extension office files are refused with a sentence that says so, never taken unread.

## What is a text file?
- `api_files_is_text()`: no control byte but tab, line feed, form feed and carriage return, and no PDF mark. UTF-8 and the older sets (Windows-125x, Shift JIS, GBK) pass; UTF-16 does not.
- Markup under .txt or .csv is accepted: it is never sent as a page (`platform/get-file-served-types.md`).

## What does a name without an extension get?
- The address's extension, else the one of the bytes (`api_files_extension_from_bytes()`): a ZIP is asked which office file it is; text gets `.txt`, or `.csv` only where finfo knows the table, so a table separated by `;` became `.txt` (tried on PHP 8.6). Send a `.csv` with its extension.

Tests: `tests/api_files_office_types_test.php`.

Related: docs/memory/api/api-file-endpoints.md, docs/memory/api/api-form-upload-answers.md, docs/memory/platform/get-file-served-types.md
