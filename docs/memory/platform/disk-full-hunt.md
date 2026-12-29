---
name: disk-full-hunt
description: What a full disk or an unwritable folder does to each write: the helpers that keep files whole, the test helper that imitates a full disk, what was fixed and what is left
module: core, files, list_excel, signature, parasut, problem_report_send
---

## What does PHP answer on a full disk?
- `fwrite()` answers a short count, not false: comparing with `=== false` misses it. `file_put_contents()` and `copy()` answer false but leave the cut-off file behind.
- `php://temp` spills to the system temporary folder after 2 MB. When that folder is full the text is lost without a warning, even the part held in memory.

## Which helper keeps a file whole?
- A stored file or a new one from bytes: `pg_file_write_whole()` (`file-write-keeps-old.md`).
- A new file from another file: `pg_file_copy_new($source, $destination)` (`includes/fn/core.php`): a cut-off copy is removed, a file that was there before stays.
- A file whose folder takes no new file, so no temporary file beside it (config.php, `.htaccess`, `web.config`): `pg_file_write_in_place()`: it takes the extra room at the end first, then writes over; on failure the old text is put back.
- A stream: `pg_stream_write_all($handle, $text)`, true only when every byte went in; check `fclose()` too.

## What was wrong and is fixed?
- `pg_write_config_file()`: its in-place write emptied config.php when the text did not fit, and the site stopped. Web Server Rules did the same to `.htaccess` and `web.config` (every address answered 500 or 404).
- File Manager: an upload whose last piece did not fit was stored cut off with a success message; the file window's text Save cut the stored file and left it under the new name while its record had the old one.
- A Workspace attachment, a contact's photo, an incoming mail, a comment's file, Add Design File, the editor's upload, the API's file upload, the sample files and a folder paste left a cut-off file that held the name.
- Export to Excel of a list sent the rows that fitted as the whole list (1,723 of 15,001). `pg_list_excel_whole()` compares the bytes held with the bytes printed; the answer is "The export file could not be created. Please try again."
- The accounting CSV was written cut off and its records marked as exported; `erp_export_write_csv()` now answers false and nothing is marked.
- The ban mirror (`waf_ban_shield_write()`) and the sales watch's norm (`pg_sales_watch_norm_keep()`) left an empty `.tmp` in `data/temp` at each try of the scheduled job, one a process id. The `.tmp` now goes when the write or the rename fails; old ones are not swept. So do a drawn signature's, the Paraşüt token's, the problem report state's, and the note and board imports' stage and progress files.

## How is a full disk tested?
- `tests/helpers/full_disk.php`: `pg_test_full_disk_run($code, $arguments, $kilobytes)` runs the code in a child process with a file size limit (`ulimit -f`), which needs no root and gives the same short writes. It answers null on Windows. Tests: `tests/disk_full_test.php`.
- On a sandbox: a small tmpfs over `data/`, a read-only bind mount over one folder. A file under about 49 KB is needed to meet the last-piece fault of the upload.

## What was looked at and is right?
- The panel's lists, the welcome screen, the Workspace and the home page open with `data/` full or read-only, and with only `data/files`, `data/temp` or `data/layouts` read-only. An upload is refused with a sentence, and works again once there is room.
- The database dump of a backup (`pg_backup_dump_database()`) throws and leaves no file.

## What is left?
- `bug` issues: `pg_file_store_upload()` (#18054), a file paste in the File Manager (#18055), a page copy's layout (#18056), sign-in with a full session folder, which says the session has expired (#18057).
- Updates, restores, backups and the PDF and Word exports: `disk-full-backup-hunt.md`.
