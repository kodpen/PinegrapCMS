---
name: classic-record-shown
description: Whom a classic form item view page without submitter security shows a record that is not Complete, what follows the record (uploads, comments, watching, calls by id), and the one rule all of them ask
module: classic_record_shown
---

## What is the rule?
- A page that shows its records to everybody shows everybody the Complete ones. A record that is not Complete shows to its sender (the account it belongs to, or the browser session that sent it) and to whoever that page lets edit it: who manages the form's records, the record's form editor, and any member where the page lets registered users edit.
- For anybody else it is an unknown record: the same sentence and status 404, and it is not counted as viewed.
- Every form, with no setting. A page with submitter security keeps its own rule (`form-item-view-edit-access.md`).
- A watcher, and a member who only has the address of the record's contact, are not its sender here.

## Where is it decided?
- `includes/fn/classic_record_shown.php`: `pg_classic_record_shown()` (pure), `pg_classic_record_sees()` for the request's person, `pg_classic_record_hidden()` by the record's id, `pg_classic_record_live()` for a page's Complete records whoever asks.
- The file gate runs without `functions.php`: `pg_file_open_classic_shown()` gathers its own facts for the same pure function.

## What follows the record?
- Its uploads: `pg_file_open_list_shows()`, and for everyone (`og:image`, the feed) `pg_record_file_classic_anonymous_access()`.
- Its comments: drawn, posted, liked, edited (`pg_comment_thread_verify()` refuses with `missing`), their files, and the watchers' e-mail (`pg_comment_record_view_state()` answers `rows`). Adding a watcher answers as for a record that is gone; taking one away still works.
- The calls by id: the search index and the SEO passes are asked as nobody, whoever runs them; a confirmation shows to its own sitting; an e-mail drawn for a record the server named is drawn.

## Which working paths stay?
- A form waiting for its payment saves a Complete, unpaid record, so nothing changes for it (confirmed 1, 2026-12-28).
- Save for Later stores the one kind of record that is not Complete by itself; its sender gets no address for it, and editing on the record page needs a sign-in.

Tests: `tests/classic_record_shown_test.php`, `tests/message_file_readers_test.php`, `tests/record_files_test.php`.

Related: docs/memory/designer/record-view-complete-only.md, docs/memory/core/message-file-readers.md
