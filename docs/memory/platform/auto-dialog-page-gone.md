---
name: auto-dialog-page-gone
description: An auto dialog whose address is a page off the site (draft, scheduled off, Recycle Bin, archived) is not printed: an urgent notice's bar ends with its page (#19309)
module: auto_dialogs
---

## How does a notice on every page end by itself?
- Make its page, give the page a time to come off the site (Page Settings, Schedule), and an auto dialog at the top that shows the page's address. When the page goes off, the dialog is no longer printed; when it comes back, so does the dialog. An auto dialog has no end date of its own.
- `pg_auto_dialogs_on_page()` leaves out the rows `pg_auto_dialogs_page_gone()` names: the page is a draft, in the Recycle Bin or in an archived folder. An address of a record (`/notice/<name>`) is judged by its page. A file, a short link, another site's address and a designed pop-up are left alone.
- The preview link of the panel still opens the dialog.

## Which symptom did it fix?
- After the page's time was over, every visitor on every page got a box with the site's sign-in page in it.

## What does it cost?
- One small query a page, only while an enabled dialog names a page of this site. `pg_page_schedule_run()` makes the kept pages old, so a cached page drops the dialog too.

Tests: `tests/auto_dialog_form_test.php`.

Related: docs/memory/platform/auto-dialog-open-settings.md, docs/memory/designer/page-schedule.md
