---
name: explorer-upload-copy-rename-hunt
description: The bug hunt of the File Manager's upload, copy and paste, Duplicate and Bulk Rename (2026-12-22, #17561): the eight faults fixed, what was read clean, what was left open
---

## Which area was hunted?
- Upload (Upload files window, dropped files and folders), Copy + Paste and Duplicate of files, pages and folders, Bulk Rename: `view_folders.php`, `includes/explorer/handle_files.php`, `handle_items.php`, `view_folder_and_files_f.php`.
- New, rename of one item, Move and the Recycle Bin were hunted before (#16677, #14320, #12697, #11492).

## What did it fix?
- Bulk Rename, four faults: page names shown as typed, names the server takes as one, a series numbered one up, refused items not named (`explorer-bulk-rename.md`).
- Paste: a partial paste says what was copied (`explorer-bin-records-and-names.md`); a folder copy leaves out other people's direct-message folders (`core/explorer-child-folders.md`).
- Upload: a dropped folder whose files were all refused was made but not shown, and had no Undo; the listing is now read again and Undo takes the folder back.
- Upload files window: a second photo.jpg picked from another folder was dropped from the list without a word. `uploadEntryKey()` tells files apart by path, size and time of last change; in the backup folder, where a second file would overwrite the first, by path alone.

## What was read clean?
- Upload on the server: the right on the folder, the bin refused, blocked types, the size limit, a free name for a taken one, an empty file. Leaving the page during an upload asks first.
- Paste: the right on source and target, a folder into itself or below refused, the signing key and chat attachments refused, every column of a file and a folder copied, Duplicate beside the original.
- Bulk Rename: Find and replace with İ and ı, extensions kept, numbering, the undo of a partial run.

## What was left open?
- Copying a draft page to a public folder puts it on the site, where Move refuses it: #17564, waiting for a decision.
- A file uploaded into the backup folder overwrites one of the same name there without asking.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/explorer-items-hunt.md
