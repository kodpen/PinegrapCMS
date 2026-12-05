---
name: whatsapp-template-header-files
description: Which files the WhatsApp template designer offers for a picture, video or document header, and what happens to a header it does not make (LOCATION)
module: whatsapp_design
---

## Which files does the header list offer?
- `pg_whatsapp_design_header_files()`: files of a Files folder (`pg_whatsapp_design_library_sql()`: `design = 0`, `attachment = 0`, `folder > 0`), by name ending (files.type is cut at four characters), size within the format's limit, newest 200, never `pg_file_withheld()`.
- `pg_whatsapp_design_resolve_file()` reads a posted or saved file id under the same condition; a file outside it reads as gone, and the check asks for a file ("Choose the header's file from Files.").

## Why the folder condition?
- Bug hunt (2026-12-05): before it the list offered a form's upload and a volunteer's document (`attachment = 1`) and an ERP document's PDF (`folder = 0`), and Send for approval uploaded the chosen one to Meta. Other file readers keep the same rule (`core/volunteer-document-file.md`, `ui/picker-folder-zero-and-name-case.md`).
- Files in the Recycle Bin are still listed.

## What about a header the designer does not make?
- A rejected template made in WhatsApp Manager may have a LOCATION header. `pg_whatsapp_design_posted()` keeps any such format, and `pg_whatsapp_design_check_header()` refuses it ("Choose the header type."), so the person picks None or another.
- Before (fixed 2026-12-05): Save dropped the header without a word and Send for approval sent the template without it.

Related: docs/memory/platform/whatsapp-template-approval.md
