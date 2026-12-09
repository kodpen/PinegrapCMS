---
name: bug-hunt-areas-file-copy-gate
description: Bug hunt of the chat attachment check of the doors that copy a file (2026-12-09): four faults fixed (folder zip, folder reads, .xls copy mark, channel picker), what read clean
module: file_copy_gate
---

## What was hunted?
- `includes/fn/file_copy_gate.php` and every door that copies a file: File Manager paste, folder copy, selection and folder zip, the Workspace "from the files" picker and `ws_library_file()`, the .xls "Save a copy as .xlsx", the mail writing box's file. Rules: `platform/file-copy-chat-attachments.md`, `platform/chat-attachment-access.md`.

## What was fixed?
- A folder zip left out a chat attachment the person may not open, a design file (role above Designer) and `dkim.key` with no word, and said "N files were compressed" as if it held the whole folder. It now names each with "Access denied for …" and answers partial, as the folder copy does (`pg_explorer_zip_add_folder()`, `archives.php`).
- The folder copy and the folder zip read `FILE_DIRECTORY_PATH/<name>`, so a file moved to the object store was refused ("does not exist on the file system") or silently missing; both now read through `pg_file_reader_path()`.
- The .xls "Save a copy as .xlsx" wrote no `attachment`, so a submitted form's .xls copy opened for anyone its folder served (#1989's rule); it now keeps the original's mark.
- The channel picker listed a chat attachment the person may not copy as choosable; the send then said "Sorry, we could not find the file." It is now marked refused with its reason (`pg_chat_attachment_mark_refused()`, `includes/fn/picker.php`).
- Tests: `tests/file_copy_gate_test.php`.

## What read clean?
- The gate's verdict: a file carried by several conversations opens for a side of any one; role 0 passes; nobody signed in and ids 0 or negative ask nothing; ids that exist in no chat message are no chat attachment. Every caller hands a row with `id` and `role` (`validate_user()`, `ws_viewer()`), so a missing role never reads as 0.
- Paste and selection zip: a refused file is named, the rest of the batch goes on. WebP preparation makes no new row (a derivative at the same address, gated by `get_file.php`).

## What was left, and why?
- A side or an administrator may still paste or zip their own chat attachment into a plain file: decided by the gate's design (they could download it), not a fault.
