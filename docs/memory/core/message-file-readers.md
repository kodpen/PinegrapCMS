---
name: message-file-readers
description: Who opens a file sent with a message (comment) on a submitted form's record: whoever the page shows that message; the function that answers and what it asks
module: file_open
---

## Who opens a file sent with a message on a record?
- A file sent with a message on a record opens for whoever the page shows that message (#20482).
- `pg_file_open_comment_shown()` (`includes/fn/file_open.php`) answers: the page's editor always; anybody else while the page's comments are on, this one is published and they may view the page. A comment that is on no record (a post, a review, an event) asks no more.
- On a record it goes on to `pg_file_open_comment_record_shown()`:
  - the form's folder editors and the record's form editor open it;
  - a classic form item view page asks its submitter security, without it whether the record is Complete (`classic-record-shown.md`);
  - any other page asks the first `form_item_view` on it, the one its comments belong to: that it shows this form, its access setting, then its filters and its Complete rule;
  - a record that is gone, or that the page does not show, has the staff above only.
- The record's own people (`pg_file_open_record_own()`): its sender by account, the account with its proven address, a watcher on that page, and a visitor who sent it in this browser session.

## Whose rights are asked?
- The person's `pg_file_open()` is asked about, never the request's own: accounts are read from the database, and the browser session counts for its own person only. So the Workspace, the assistant and the File Manager get the same answer as the address.

## Where does the page's rule come from?
- `includes/record_files.php`, as `get_file.php` never loads `functions.php`: `pg_record_file_page_view()` finds the widget, `pg_record_file_page_view_records()` names the records its filters pass for one reader. They stand for `pg_sw_record_comment_context()`.
- `pg_record_file_filter_sql()` with its fourth argument builds every filter a record view takes (standard fields, the viewer, dates in the site's order, reference fields). A form field's own upload gives it no `viewer`: a filter on the person reading, or on a standard field of another table, keeps that file closed (`designer/designer-form-uploads-for-readers.md`).
- Change an original and its copy together: the tests compare them.

## What else hands such a file on?
- The small copies (`?w=`, `?f=`) come after the same answer. The recent comments list, the site search and the feeds print no comment's file; the comment e-mails and the API give the address, which asks again.
- A list bound to Comment Attachments prints the names its designer chose to print; the files behind them open by this rule.

## How many queries?
- At most 15 more than a file of a post, whatever the thread's length.
- Many files of one person ask together, up to 500 ids a query: the comments, the submitted forms, the records, their addresses, the watchers, and what a list or a page's view shows. A new query about one record goes through `pg_file_open_joint()`: null is "asked, none", false is "the query failed", and both refuse.
- 2,000 form uploads (#23767): 20,000 queries and 2.6 s became 180 and 0.16 s, 62 for an administrator; one file asks as many as before.

## Tests?
- `tests/message_file_readers_test.php` runs the real modules over a SQLite copy (`tests/helpers/message_file_readers_run.php`): each kind of reader, signed in and not. `tests/file_refusals_together_test.php`: many files answer as each does alone, for 13 people and every kind of file, and a failed query opens nothing.

Related: docs/memory/core/submitter-email-access.md, docs/memory/platform/get-file-attachment-cache.md, docs/memory/platform/file-copy-chat-attachments.md, docs/memory/designer/designer-form-uploads-for-readers.md
