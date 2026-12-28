---
name: page-pdf-pictures
description: The PDF of a page (?pdf=true, wkhtmltopdf) draws only pictures its reader may open: which picture is read from the disk, by which check, and what stays a web address
module: page_pdf_pictures
---

## Which pictures does a page's PDF read from the disk?
- An `<img>` whose address leads to a file of Files that the PDF's reader may open: `pg_page_pdf_pictures()` (`includes/fn/page_pdf_pictures.php`), called by `get_page.php` alone. The PDF maker has no session, so such a picture could not be asked for at its address.
- The check is `get_file.php`'s own, `pg_files_open()` (`platform/file-copy-chat-attachments.md`), one question for all pictures of the page. An administrator's PDF may therefore show a picture a visitor's does not.
- The file lies right in the files folder; its size and version query (`?w=`, `?v=`) does not count.

## What of every other picture?
- It stays a web address and the server answers it as it answers anybody: a refused or missing file, the software's own pictures, another site's. Background pictures and `srcset` were never read from the disk.

## Where else is a PDF made from HTML?
- Documents (ERP, privacy export, the assistant's document) use dompdf with `pg_pdf_options()`: remote fetching and PHP off. No mail and no job makes a page's PDF.

Tests: `tests/page_pdf_pictures_test.php`.
