---
name: bug-hunt-areas-zip-import
description: Bug hunt of Import ZIP File (import_zip.php, update_imported_items.php), 2026-12-06, #13962: eight faults fixed, what read clean, what was left
---

## What was looked at?
- `import_zip.php` whole (form, over-size refusal, archive walk, names, folder, pages, files, tag backup, notices) and `update_imported_items.php` (title, meta, tag patterns, reference rewriting for Import ZIP File and Import My Site). Tests: `tests/import_zip_hunt_test.php`, `tests/imported_page_title_test.php`.

## What was fixed in #13962?
- A tag with two entries of one name in different folders (`images/logo.png`, `blog/images/logo.png`): the second renamed the first, written moments before, to `-backup`, so its references showed the second one's bytes. The ids written by the import are kept; one of them is never an old file.
- Page and folder names over 100 characters were cut by the column after `get_unique_name()`, so two imports gave the same name. `pg_zip_import_page_name()` (stem before the first dot after leading dots, tag, hyphens, `pg_import_name_fit()`) and `pg_site_import_folder_name()` (time and tag kept whole) cut first.
- A page saved in windows-1254 / iso-8859-9 kept its bytes under the new utf-8 tag: broken letters, style code cut by MySQL. `pg_imported_page_to_utf8()` converts from the meta tag's or XML declaration's charset, windows-1252 when none, before the tag is taken out; valid UTF-8 is left alone.
- Meta description and keywords stopped at the first apostrophe (`Türkiye'nin` → `Türkiye`). `pg_imported_page_take_meta()` reads to the value's own quote.
- `pg_imported_page_take_title()` took the `<title>` of inline SVG icons out too, and read one as the page title. It now reads only before `<body` or the first `<svg`.
- An XML declaration (`<?xml …?>`) stayed in the style code; with `PHP_REGIONS` and `short_open_tag` on, every view stopped with a parse error. `pg_imported_page_drop_xml_declaration()` takes it out.
- A file quoted in a script with a query string (`"img/a.png?v=2"`) was looked up with the query string and never rewritten. `pg_imported_item_name()` also tries it without the bookmark and query.
- An archive whose every entry was left out still said "Items in ZIP file have been imported."; it now warns "Nothing in the ZIP file was imported."

## What read clean?
- Over-size upload (`pg_upload_refuse_discarded_body()`, `pg_upload_file_refusal()`), entry ceilings and raw names (`pg_zip_import_open()`, `pg_zip_entry_contents()`, `pg_zip_entry_path()`), blocked types, a failed write moving a backup back, the send-once form, `send_to`.

## What was left, and why?
- Import My Site (`import_design.php` lines 578, 593) reads meta values the same broken way. It is outside this hunt's files and opening a `bug` issue was refused in the session: a later hunt or coordinator should file it (fix: `pg_imported_page_take_meta()`).
- The other reference crawls (img, link, script, url()) still repeat their lookup inline; they already drop the bookmark and query, so only the script crawl was changed.
- Archive names not written in UTF-8 (old Windows zip tools, CP437/CP857) are kept raw as keys; their page and file names are not decoded. Needs a decision on guessing an encoding, so left alone.
