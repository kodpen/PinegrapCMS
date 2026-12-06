---
name: bug-hunt-areas-edit-file
description: Bug hunt of the File Manager's Edit File screen (2026-12-06, PR #14019): rename, replace, folder, description, design flag, access, audit, links; six faults fixed, what read clean
---

## What was the area?
- `edit_file.php` (the Edit File screen) and the tests that read it: rename and replace of a file, its folder, description and Design File switch, the access it checks, the audit line of a content save, the links it draws. PR #14019.

## What did it fix?
- A file in the Recycle Bin was saved, rotated, converted and duplicated. The folder list leaves the bin out, so Save moved the file out of the bin to the list's first folder without its restore record. Now every button but Delete answers "{name} is in the Recycle Bin. Restore it first." (`pg_recycle_binned_message()`); Delete still deletes it for good.
- The folder a save or a copy stores is one checked id: never the bin, never 0, the stored folder when the request has no `folder` field (it used to write 0).
- Convert this SVG with the copy switch off (replace) wrote its own row and left: the name, folder, description and design flag typed beside it were dropped, and a logo or site icon naming the SVG kept the deleted name. Now it goes on through Save (`pg_file_rename_follow_settings()`, storage, picture translations, audit with `content_sha1`), Save & Return goes back to the list. Only an SVG, only with Save or Save & Return.
- A taken name and the signing key renamed are refused before the "Create a .webp copy" file is written; a refused save used to leave a copy, and each retry added one.
- Duplicate of a file missing from the disk stops with "{name} is recorded here but is not on the disk." instead of a copy record with an empty size.
- Delete's Site Log line names the stored file, not the name typed in the field.
- A name left as it was is kept as stored: a file named before today's rules (a space) was renamed on disk by a save of its description alone, breaking its links.

## What was read and found clean?
- Access: the folder's edit right and the designer rule for design files on every request, ERP documents refused, list fields refused before any write, a new name keeps the upload rule, `dkim.key` never renamed, copied or shown.
- Rotate goes through `pg_file_rotate_quarter()` with its own form; the WebP copy and the raster copy are written whole before their rows; a renamed file goes back under its stored name when the content write fails.
- Delete goes to the Recycle Bin when it is ready; send_to and the notices follow the screen the redirect opens.
- Names now stored by `prepare_file_name()` hold only `A-Za-z0-9._-[]`, so the unescaped preview addresses are safe.

## What was seen and left?
- The file manager's file window (`includes/explorer/handle_file_window.php`) also prepares an unchanged name, so a legacy name with a space is renamed by a description save there too; outside this hunt's file, issue #14022.
- A database failure after the disk rename leaves the file under its new name; rare, not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-file-manager-permissions.md, docs/memory/core/audit-trail-file-content.md
