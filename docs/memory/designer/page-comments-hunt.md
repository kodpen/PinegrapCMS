---
name: page-comments-hunt
description: Bug hunt of page comments (2026-12-13): the bell's new comment entry on a page with the default label, what read clean in moderation, watchers, mails and the comments API
module: comments
---

## What was the area?
- A visitor's comment from `add_comment.php` to moderation: Edit Comment (`edit_comment.php`), the Comments list and its quick edit (`includes/fn/comment_list_edit.php`, `includes/forms/comment_form.php`), Allow New Comments, watchers (`add_or_remove_watcher.php`), the comment mails in `includes/fn/mail.php`, `job.php`'s scheduled publish, the moderation queue (`pg_dashboard_waiting_comments()`), the bell line and the API's `/comments` routes.
- The hunt before it: `comments-reviews-hunt.md` (links in a comment's text, a deleted page's notifications).

## What did it fix?
- The bell's entry for a new comment read the page's raw `comments_label`. Every page keeps it empty by default (or holds the English word Edit Page once saved), so the bell said "There is a new  exist." ("Yeni bir  var.") and the description began with ": ". `pg_notification_comment_texts()` in `includes/notifications.php` reads the label through `pg_comment_label_stored()` and falls back to "Comment" in the panel language, as the site does (`tests/comment_notification_label_test.php`).

## What was read clean?
- Moderation writes: Edit Comment, quick edit and `PATCH /comments/{id}` all rebuild the record's counters before the mails (`pg_comment_refresh_record_info()`), move the product's rating and mail watchers and the submitter only on the first publish, the writer left out.
- Delete: screen and API remove the attachment only when no other comment shares it, the comment's notifications, a question's answers; replies stay and read as comments of their own.
- Watchers: self add or remove and the manager's add or remove check the thread with `pg_comment_thread_verify()`; one address gets one mail.
- Scheduled publish: one claim per comment, counters before the mails; Edit Comment and the quick edit refuse a time in the past.
- Page cache: every moderation write is a signed-in or API-client POST and marks it; anonymous comments wait for the TTL (`platform/page-cache-invalidation.md`).
- Name longer than the 100-character column: the session sets `sql_mode` to NO_ENGINE_SUBSTITUTION (`includes/fn/core.php`), so MySQL cuts it; no failed insert.

## What was left?
- A watcher whose access to the page's folder was taken away still gets the watcher mail with the comment's text; whether a watcher row is checked against view access at send time is a behaviour choice, not changed.

Related: docs/memory/designer/comments-reviews-hunt.md, docs/memory/workflow/bug-hunt.md
