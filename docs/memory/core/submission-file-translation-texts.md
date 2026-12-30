---
name: submission-file-translation-texts
description: The texts of a picture that belongs to a submission (translation store, owner type file) are read by whoever may read the file, and leave the store when the file is deleted
module: translate
---

## Who reads the texts of a submission's file?
- Architect (2026-12-30): whoever may read the file. A file belongs to a submission when an answer names it (`form_data.file_id`); an upload no answer names any more (`files.attachment = 1`, kept for the record's History) is asked too.
- `pg_tr_reach_closed_files()` in `includes/translate/reach.php` asks `pg_files_refusals()` once for a reach and `pg_tr_reach_where()` leaves the closed files' uses out. The rule itself is only in `includes/fn/file_open.php`.
- An application without `forms:read`, or an account without the forms right, gets no such upload, nor one of a comment on a record; an upload of a page's comment goes by the file's own rule.
- An update opened for one file (scope `file:<id>`) is told to a reader who reaches a text of that file (`pg_tr_reach_scope_where()`).
- A picture of the site that no submission holds is told as any text of the site.

## And a file that a page uses as well?
- The file's own rule decides, whatever page uses it: an upload by the record it belongs to, a picture of the File Manager chosen in an answer by its folder. A text the page draws itself stays readable for that use.

## When do they leave the store?
- Architect (2026-12-30): when the file is deleted, alone, with its submission or by the privacy erase. A text something else uses stays, with its translations.
- `pg_tr_files_texts()` in `includes/translate/record_texts.php` reads them before, `pg_tr_texts_drop()` drops them after. Asked by `pg_record_files_delete()`, `pg_pfu_remove_files_where()` (product forms), `_pg_privacy_erase_apply_files()` (every file of the person, an earlier wording elsewhere cleared too) and `pg_picture_tr_forget()`. A new road that deletes such a file asks them as well.
- `pg_picture_tr_forget()` drops the texts only when the file's row is gone and an answer names it: a rotated or flattened picture still draws them.
- Architect (2026-12-30): texts left from before stay as they are, no clean-up step; one whose file is gone is given to nobody.

## What does the question cost?
- 200,000 uses, 5,000 pictures, 2,000 of them uploads (MariaDB, 2026-12-30): about 80 ms for a reader of the form, 30 ms without the forms right. An account the form is closed to costs the file rule's 9 queries an upload, 2.4 s for those 2,000 (confirmed 1, 2026-12-30).

## Where is it tested?
- `tests/translate_record_texts_reach_test.php` (reading), `tests/translation_record_texts_test.php` (deleting).
