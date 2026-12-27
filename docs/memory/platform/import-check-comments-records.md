---
name: import-check-comments-records
description: Import from another platform: which comments, records and files the check counts as "Will be skipped", how it knows a comment's post, and which refusals only the run can know
module: importers
---

## Which comments, records and files does the check count as "Will be skipped"?
- Comment: on neither a post nor a page, its post neither earlier in the file nor imported before, its record's form without a page that shows records, no text. Record: private or password-protected on the old site. File: no web address, or fetched already by an earlier import for a body.
- A post the check itself refuses takes its comments with it. Before #22068 all of these were promised as New: a small WordPress file said 7 comments and the run made 2.
- One function per kind gives the reason, asked by the check, the run and the writer: `pg_import_precheck_comment()` (`pg_import_comment_place()`), `pg_import_precheck_record()`, `pg_import_precheck_file()`. A reason alone is counted as skipped in the run; an array with `result` failed keeps it failed (`pg_import_refusal()`).

## How does the check know a comment's post?
- It walks the file once and keeps the keys of the posts it counted as New (`$import['check']['posts']`, `pg_import_check_state()`); no second reading. A comment before its post is skipped, as the run skips it; the WordPress reader always gives the post first.
- `$import['check']` is set only in the check: a precheck uses it to tell the check from the run.
- Measured on a WordPress file of 303 posts and 6,007 comments: the check 0.67 s before, 0.70 s after, peak memory +5.4 MB both (confirmed 1, 2026-12-27).

## What does the check still not know?
- The form is chosen after the check. So a form that is gone at the start, and a chosen form without a page that shows its records, are named only in the report; the check refuses the comments of new posts for that reason only when no form of the site has such a page.
- A picture or file that cannot be fetched, a save that fails, and what changes on the site between the check and the run.
- A file fetched by an earlier import is refused in the check only: the run's writer still gives it to the record waiting for its picture.

Tests: `tests/import_check_test.php`, on `tests/helpers/import_check_run.php` (SQLite).

Related: docs/memory/platform/import-records.md, docs/memory/platform/import-pages-without-design.md
