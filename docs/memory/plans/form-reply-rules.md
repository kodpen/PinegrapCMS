---
name: form-reply-rules
description: Rules of plan form-reply: what marks a panel reply among comments rows (page_id 0), its one writer, every reader of comments sorted (119 queries, 44 files, read 2026-11-29), the guard test
---

## What marks a reply?
- `page_id` 0 with `item_type` `submitted_form` and `item_id` above 0. `includes/fn/form_reply.php` holds the test once, for a reader that wants replies and for one that leaves them out; no query writes the three columns' test by hand.
- No other writer makes such a row. The six INSERTs (`add_comment.php`, `includes/fn/order_completion.php`, `includes/import/write_comment.php`, `includes/fn/activitypub_comments.php`, `includes/fn/product_questions.php`, `duplicate_page_f.php`) all take a page that exists.
- `comments.kind` is not used: a fourth kind would change the ENUM, a schema change that copies the table (`data/comments-table.md`).

## Who writes and reads one?
- Only the write of `form_reply.php`, once the mailer took the e-mail. It writes the row and nothing else: no `submitted_form_info` row (that table is keyed by page), no `notifications` row, no comment e-mail to a watcher, the administrator or the submitter, no comment event.
- Written and read by whoever may open the submission in the panel (the gate of `edit_submitted_form.php`), nobody else.

## Which readers never meet a reply, and why?
- The site: every read names a page or follows `submitted_form_info.newest_comment_id`, which a reply never becomes. So `pg_comments_rows()`, the recent comments list, `add_comment.php`, the comment e-mails, the form list views, the site's search (`item_id` 0 and a page open to search), the sitemap, a Fediverse reply (a thread without a page has no published object).
- Comments waiting (`published` 0): the moderation queue, its counts on both dashboards, the brief, the Workspace counter, `job.php`.
- Reviews and product questions: a product's item type, or a kind that is not `comment`. Attachments: a reply has no file.
- Step 11.0.33's recount: an INNER JOIN on `page`.

## Which readers must leave replies out? (FR1)
- Lists across pages: Comments (`pg_comment_list_sql()`, `includes/fn/comment_list_edit.php`), the Activity card (`pg_dashboard_activity_comments()`, `widget_7.php`), the new dashboard's "comments" figure (`figures.php`) and the Comments box of its pipeline card (`pipeline.php`, the spans), the API's `GET /comments`.
- By id, answering as for a comment that does not exist: `edit_comment.php`, the API's `GET`, `POST` and `DELETE /comments/{id}`.
- `pg_comment_live_page_sql()` is no guard: it gives '' while the Recycle Bin is empty, and its IS NULL arm keeps a comment without a page.

## Which readers meet a reply on purpose?
- `pg_comment_delete_record_thread()`: deleting the submission (the three screens, the API, the import's undo) deletes its replies, as it deletes its comments on every page. Nothing to change.
- The privacy export (`includes/fn/privacy_export.php`): a reply is in the export of the person who wrote it, as their comments are.
- The Reply card and the condition "answered".

## How is a later reader kept in line?
- `tests/form_reply_test.php` lists the files that query `comments` (`FROM` or `JOIN`), each with its class above. A file not on the list fails the test until it is sorted; the lists and the by-id screens of FR1 are checked for the helper.

## What was not verified?
- Whether a running site holds an old comment with `page_id` 0 on a submission: no writer of today makes one. Such a row would show as a reply on that submission's card and leave Comments.
- A query that builds the table's name (a backup, a census) was not looked for: only `FROM comments` and `JOIN comments` in the code.

Related: docs/memory/plans/form-reply.md, docs/memory/data/comments-table.md, docs/memory/designer/comments-moderation-counters.md
