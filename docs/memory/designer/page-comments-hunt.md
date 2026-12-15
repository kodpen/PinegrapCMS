---
name: page-comments-hunt
description: Bug hunts of page comments (2026-12-13, 2026-12-15): the bell's comment label, the moderators' e-mail addresses and language, the comment e-mails' source in Sends, what read clean, what was left
module: comments
---

## What was the area?
- A visitor's comment from `add_comment.php` to moderation: Edit Comment, the Comments list and its quick edit (`includes/fn/comment_list_edit.php`, `includes/forms/comment_form.php`), Allow New Comments, watchers (`add_or_remove_watcher.php`), the comment mails in `includes/fn/mail.php`, `job.php`'s scheduled publish, the moderation queue (`pg_dashboard_waiting_comments()`), the bell line, the API's `/comments` routes, the classic comments block in `get_page_content.php`.
- The hunt before them: `comments-reviews-hunt.md`.

## What did the first round fix (2026-12-13)?
- The bell's new comment entry read the page's raw `comments_label` (empty by default), so it said "There is a new  exist.". `pg_notification_comment_texts()` reads it through `pg_comment_label_stored()` and falls back to "Comment" (`tests/comment_notification_label_test.php`).

## What did the second round fix (2026-12-15)?
- The moderators' addresses come from `pg_comment_admin_addresses()` (`includes/fn/comments.php`, pure): the page's address, the record's conditional administrators (an option may hold several, comma-separated) and the form editor, each once whatever its case, never an empty one. Before, an option ending in a comma added an empty address, and the mailer refused the whole e-mail for every moderator.
- Both senders use it: `add_comment.php` and `send_comment_email_to_administrators()` (`tests/comment_admin_mail_test.php`).
- The moderators' e-mail is built in the software language on both paths (`pg_staff_lang()`): `send_comment_email_to_administrators()` (the job's scheduled publish, a comment an order adds while the shopper reads another site language) built none of it there, and `add_comment.php` took in the comment label worked out in the page's language. Its label line now starts with a capital, as `add_comment.php`'s (`tests/staff_mail_language_test.php`).
- The submitter, watcher and scheduled moderator e-mails carry `'source' => 'comment'`, so Communication › Sends lists every comment e-mail under Comment, not System.

## What was read clean?
- Moderation writes: Edit Comment, quick edit and `PATCH /comments/{id}` rebuild the record's counters before the mails (`pg_comment_refresh_record_info()`), move the product's rating and mail watchers and the submitter only on the first publish, the writer left out.
- Delete: screen and API remove the attachment only when no other comment shares it, the comment's notifications, a question's answers; replies stay as comments of their own. The Fediverse removal rebuilds the counters.
- Watchers: self and manager add or remove check the thread with `pg_comment_thread_verify()`; one address gets one mail.
- Posting: page gates before the thread check, the parent check, a nameless comment stored as `Anonymous`, CAPTCHA, the attachment refusals, the staff-only publish choice.
- Scheduled publish: one claim per comment, counters before the mails. Page cache: every moderation write marks it.

## What was left?
- A watcher whose access to the page's folder was taken away still gets the watcher mail; a behaviour choice.
- A site reply to a Fediverse comment goes back as a Note only when it is published at once (`add_comment.php`); held and published later from Edit Comment, the quick edit, the API or the job, none is sent. A behaviour choice.
- The moderation queue and its counts (dashboards, brief, Workspace counter) count a staff comment scheduled for later as waiting for approval.

Related: docs/memory/designer/comments-reviews-hunt.md, docs/memory/workflow/bug-hunt.md
