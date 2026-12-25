---
name: form-reply-rules
description: A reply to a form submission (Reply card or API reply route) is a comments row with page_id 0: its mark, its one writer, what it must never do, every comments reader sorted, the guard test
module: form_reply
---

## What marks a reply, and why no table?
- A `comments` row in the submission's thread with no page: `page_id` 0, `item_type` `submitted_form`, `item_id` the submission, `published` 1, `created_user_id` the person who answers, `message` the text as typed, without what the e-mail quotes under it (`data/form-reply-mail-quote.md`). Owner (2026-11-29): no table, column or migration step; rows kept apart by rules (`workflow/decisions-made-schema-58.md`).
- The test lives once in `pg_form_reply_sql()` / `pg_form_reply_out_sql()` (`data/form-reply-helpers.md`); no query writes it by hand. `comments.kind` is not used: a fourth kind changes the ENUM, a table copy (`data/comments-table.md`).
- The address a reply went to is not kept: the card shows the submission's address.

## Who writes one?
- Only `pg_form_reply_write()`, once the mailer took the e-mail, called by `pg_form_reply_send()` alone: the Reply card (`ui/submitted-form-reply-card.md`) and `POST /forms/{id}/submissions/{sid}/reply` (`api/api-form-reply.md`). It writes the row and nothing else: no `submitted_form_info` row (keyed by page), no notification, no comment e-mail, no comment event. `pg_form_reply_send()` then writes the reply into the submission's support request, if it has one (`data/form-answer-both-places.md`).
- The six other INSERTs (`add_comment.php`, `order_completion.php`, `includes/import/write_comment.php`, `activitypub_comments.php`, `product_questions.php`, `duplicate_page_f.php`) all take a page that exists.

## What must a reply never do?
- Show anywhere but the panel's submission screens, its support request, the e-mail and the API's reply routes: not on the site, in Comments or through the comments routes (`GET /comments`, a comment by id).
- Change the site's conversation, a form's e-mails, a comment counter, or what unread means.

## Which readers never meet a reply?
- The site: every read names a page or follows `submitted_form_info.newest_comment_id`: `pg_comments_rows()`, recent comments, `add_comment.php`, comment e-mails, form list views, site search, sitemap, Fediverse.
- Comments waiting (`published` 0): moderation queue, its dashboard counts, the brief, the Workspace counter, `job.php`. Reviews and product questions (another item type or kind); attachments; step 11.0.33's recount (INNER JOIN on `page`).

## Which readers leave replies out?
- Comments (`pg_comment_list_sql()`), the Activity card, the new dashboard's "comments" figure and pipeline Comments box, the API's `GET /comments`.
- By id, answering as for a comment that does not exist: `edit_comment.php`, `api_comment_load_or_fail()`.
- `pg_comment_live_page_sql()` is no guard: '' while the Recycle Bin is empty, and its IS NULL arm keeps a comment without a page.

## Which readers meet a reply on purpose?
- `pg_comment_delete_record_thread()`: deleting the submission deletes its replies (`data/submitted-form-delete-thread.md`).
- The privacy export: a reply is in its writer's export. The Reply card and the condition "answered".
- The API's reply routes (`includes/api/resources/form_reply.php`): `GET …/replies` through `pg_form_reply_rows()`, FormSubmission's `answered` through `pg_form_answered_sql()`; no query of their own on comments.

## How is a later reader kept in line?
- `tests/form_reply_test.php` lists every PHP file with `FROM comments` or `JOIN comments`, each with its class; a new file fails until sorted, a file that stops querying fails until taken off. It also holds that the API's reply routes read and send only through the helpers.

## What was not verified?
- An old comment with `page_id` 0 on a submission on a running site: no writer makes one; it would show as a reply and leave Comments.
- A query that builds the table's name (a backup, a census): only `FROM comments` and `JOIN comments` were looked for.
