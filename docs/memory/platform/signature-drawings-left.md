---
name: signature-drawings-left
description: Site Settings, Maintenance scan, Tools offers the signature drawings no record points at: which files it looks at, what counts as pointing, how they go to the bin, who may
module: signature_leftovers
---

## Why are there signature drawings no record points at?
- Until #19076 a submitted form was deleted without its signature's drawing: the file stayed in the file library, named by nothing.
- Architect (2026-12-23): Maintenance offers them for deletion with their number. Nothing goes by itself, and no upgrade step deletes a file; in doubt a file is not offered.

## Where is it?
- The line "Signature drawings" of the Tools row, beside Clean Up, drawn only on a site that holds such a drawing (`pg_signature_left_any()`). A tool, never a problem line.
- It opens in place through Clean Up's door, box and script: `pg_clean_up_open_button($box, 'signature_left')` puts `data-pg-list-action` on the door, the list's button has `data-pg-run-action`. A further list of this kind is added the same way.
- `api.php` `signature_left_list` and `signature_left_run` (Manager and above, token, the delete by POST), as Clean Up's.

## Which files does it look at?
- Only `files` rows with the exact name `pg_signature_file_name()` gives (`signature_<record>_<field>_<16 hex>.png`), an attachment, no design file, older than a day (a drawing is written before the rows that name it). A person's upload never has that name. A changed name there changes `pg_signature_left_record()`; a test holds them together.
- A sales quote's signature is not looked at: its drawing is filed by the ERP's document archive.

## What counts as pointing at one?
- Its submitted form is there; or any `file_id` / `…_file_id` column, a comma list of ids, or a record's History holds its id; or any text or binary column writes its name; or a written layout (`data/layouts`) or a design's text file does. A folder in the Recycle Bin keeps its files out too.
- The columns come from `information_schema`, not from a list kept by hand, so a new table counts by itself. The logs and `file_versions` are no use (`pg_signature_left_no_use_tables()`): a new log table that writes file names joins that list, or its rows keep drawings from being offered.
- A table that cannot be read offers nothing and is named.

## How are they deleted?
- `pg_recycle_file()`, the File Manager's delete: they can be restored until the bin is emptied. 100 a press (`PG_SIGNATURE_LEFT_BATCH`), the whole number shown.
- Everything is read again at the press; a list other than the one shown moves nothing. The Site Log gets one line with the number.
- `pg_recycle_file()` needs `view_folder_and_files_f.php` loaded: `includes/explorer/recycle_bin.php` alone lacks what makes the bin on a site that has none, and `pg_recycle_is_inside()`.

Tests: `tests/signature_leftovers_test.php`.

Related: docs/memory/designer/record-file-ownership.md, docs/memory/ui/settings-maintenance-scan-clean-up.md, docs/memory/ui/settings-maintenance-tools.md
