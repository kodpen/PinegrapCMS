---
name: comments-moderation-counters
description: Comment moderation on designed record pages: the stored row decides, edit_comment.php and the API rebuild submitted_form_info and mail the record's submitter unless they wrote it
module: comments
---

## Which comments belong to a form record?
- Those whose row has `item_type` 'submitted_form' and `item_id` > 0 (`pg_comment_record_id()`, `includes/fn/comments.php`). `add_comment.php` stores that only after its record-page check ([[comment-thread-verify]]).
- Never decide from `page.page_type`: a page built in the visual designer that shows a record (a `form_item_view` widget) is 'standard'.

## What symptom did this fix?
- On a designed record page, approving, holding, scheduling or deleting a comment in Comments > Edit Comment or through the API left the list's comment count at 0 or too high, the newest comment and last activity stale, and the piece's author was never mailed on approval.
- A scheduled publish set `newest_comment_id` to the comment it published, and a staff-scheduled comment by the submitter mailed them (#8552).

## What does moderation rebuild?
- `pg_comment_refresh_record_info($page_id, $item_type, $item_id)` rebuilds the (record, page) row of `submitted_form_info`: `number_of_comments` (published comments of that thread), `newest_comment_id` (created_timestamp DESC, id DESC; 0 when none), Duplicate rows collapse into one; every value is an integer.
- The row is changed in place, `number_of_views` never written (#20900; DELETE + INSERT lost the views when cut between the two). A missing or doubled row takes the view counter's lock `pg_sfi_<form>_<page>`: one row added, or the lowest duplicates deleted one by one. Lock timed out and no row: false.
- Not a record comment: no query at all. A failed query is logged (`error_log()` behind `function_exists`) and answers false; a failed read writes nothing. It never calls `db()`, whose error screen would break the API and MCP.
- `comment_attachments` is a live subquery, not a stored counter; it only needs the row to exist.

## Which paths call it, and when?
- `edit_comment.php`: after the delete, and on every save (publish, hold, schedule, edit) right after the UPDATE.
- API `POST /comments/{id}`: after an update that sends `published` (not `featured` alone); `POST /comments/{id}/delete`: after the delete.
- `job.php` (scheduled publish): after the claim, before the e-mails; submitter mail by the writer rule (#8552).
- `add_comment.php` and the order's comments (`pg_order_complete_line_comments()`), before the mails. `add_comment.php` keys on page type, after it sets 'form item view' for a designed record page (`pg_comment_thread_verify()` returned a record); the order maps classic page types only.

## Why before the e-mails?
- The subjects of the submitter and watcher e-mails (`^^number_of_comments^^`, `^^newest_comment^^`) read that row (`get_variable_submitted_form_data_for_content()`), so they show the count after the change, as on `add_comment.php`.

## Who is mailed on a first publish?
- The record's submitter when `pg_comment_submitter_mail_due()` is true: a record comment, the page's `comments_submitter_email_page_id` > 0, and the writer (`comments.created_user_id`) is not the submitter (`forms.user_id`) or filled the form in for somebody else ([[comment-mail-says-who-reads]]). 0 is anonymous and never matches, as on `add_comment.php`.
- Watchers (watcher e-mail page set), the writer excepted ([[comments-watcher-mail]]). Both once a comment (`pg_comment_announce()`, [[comment-announced-once]]); the API dry run's `emails` flag asks the same.

## Who fixes the counters that went wrong before?
- Upgrade step 11.0.33 counts every record pair of a designed page again once ([[comment-counters-recount]]).

## What is left?
- `includes/fn/mail.php`: the admin e-mail link is built from page type (no `?r=` on a designed page); the submitter mail's From address comes via `form_item_view_pages`, which a designed page lacks.
- `submit_order.php` product comments; `duplicate_page_f.php` copies no counter rows.
