---
name: form-reply-helpers
description: includes/fn/form_reply.php: the reply mark (a comments row with page_id 0 on a submission), "answered", the write, the read, and the readers of comments that leave replies out
module: form_reply
---

## What marks a reply?
- `pg_form_reply_sql($alias)`: `page_id` 0, `item_type` `submitted_form`, `item_id` above 0. `pg_form_reply_out_sql($alias)` is its NOT. The rules and every reader of `comments` sorted: `data/form-reply-rules.md`.
- No query writes the three columns' test by hand; `tests/form_reply_test.php` fails on one that does.

## What is "answered"?
- The last word decides. `pg_form_answered_sql($forms_alias)`: the newest published comment with `item_type` `submitted_form` on the submission (`created_timestamp`, then `id`), on any page or none, has a `created_user_id` above 0 that is not `forms.user_id`. When the submitter or a guest writes after a reply, the submission is not answered until the next one (#18717); before, one reply answered it for good and the visitor's next message was in no list.
- A form that opened a support request: the request's last word counts beside the thread's, the later of the two decides (`data/form-answer-both-places.md`).
- A comment waiting for approval counts once it is published. A guest comment never answers: in a conversation on the site only the submitter writes as a guest.
- 0 or 1, never NULL (`COALESCE`), as callers put NOT before it. For the comments alone no index was needed: over 100,000 submissions and 200,000 comments the "Not answered" count took 0.4 s (0.25 s before), through the index on `item_id`.
- The order is `created_timestamp + 0` and the condition says `item_id > 0` too: neither changes a row, both keep the servers on the index on `item_id`. Before, on a site whose comments stand on pages and few or none on submissions, MySQL 8.4 and MariaDB 10.11 walked the whole table for each row of the Forms list: 101 rows over 20,000 comments took 2.6 s and 2.1 s, now under 10 ms on each (#21480). MySQL needs both, MariaDB either.

## How is a reply written and read?
- `pg_form_reply_write($submission_id, $user_id, $message)`: one `comments` row (`published` 1, `name` the person's username, the text trimmed with "\n" breaks, `pg_form_reply_message()`); returns the id or 0. It writes nothing else: no `submitted_form_info`, notification, e-mail or event. Called once the mailer took the e-mail (`ui/submitted-form-reply-card.md`).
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
