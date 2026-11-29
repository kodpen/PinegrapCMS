---
name: form-reply-helpers
description: includes/fn/form_reply.php: the reply mark (a comments row with page_id 0 on a submission), "answered", the write, the read, and the readers of comments that leave replies out
module: form_reply
---

## What marks a reply?
- `pg_form_reply_sql($alias)`: `page_id` 0, `item_type` `submitted_form`, `item_id` above 0. `pg_form_reply_out_sql($alias)` is its NOT. The rules and every reader of `comments` sorted: `data/form-reply-rules.md`.
- No query writes the three columns' test by hand; `tests/form_reply_test.php` fails on one that does.

## What is "answered"?
- `pg_form_answered_sql($forms_alias)`: EXISTS a published comment with `item_type` `submitted_form` on the submission, on any page or none, whose `created_user_id` is above 0 and not `forms.user_id`.
- A guest comment never answers: in a conversation on the site only the submitter writes as a guest.

## How is a reply written and read?
- `pg_form_reply_write($submission_id, $user_id, $message)`: one `comments` row (`published` 1, `name` the person's username, the text trimmed with "\n" breaks, `pg_form_reply_message()`); returns the id or 0. Nothing else is written: no `submitted_form_info`, notification, e-mail or event. Called once the mailer took the e-mail (`ui/submitted-form-reply-card.md`).
- `pg_form_reply_rows($submission_id)`: the replies newest first with `created_username`.
- The module is loaded with `require_once` where needed, not by `functions.php`.

## Where does the panel use "answered"?
- All Submitted Forms' pill "Answered", the toggle "Not answered" and the dashboard's Reply row (`pg_submitted_form_list_waiting()`): `ui/submitted-forms-answered-filter.md`.

## Which readers leave replies out?
- `pg_comment_list_sql()` always adds the condition: Comments and its quick edit.
- `pg_dashboard_activity_comments()` (Activity card), the "comments" figure in `figures.php`, the pipeline card's Comments box (`$live` in `pipeline.php`).
- `edit_comment.php`'s not-found check; `api_comment_load_or_fail()` (GET, PATCH, DELETE, answer) and `api_comments_list()`: a reply answers as a comment that does not exist.

## How is a new reader of comments caught?
- `tests/form_reply_test.php` lists every PHP file with `FROM comments` or `JOIN comments`, each with its class; a new file fails until it is sorted, a file that no longer queries the table fails until it is taken off.
