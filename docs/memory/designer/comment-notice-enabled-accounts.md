---
name: comment-notice-enabled-accounts
description: The moderators' e-mail about a new comment goes to a record's form editor only while the editor's account is enabled; where the condition sits and what tests it
module: comments
---

## Which rule holds?
- A notice goes to enabled accounts. The moderators' e-mail about a new comment takes the record's form editor (`forms.form_editor_user_id`) only while Account enabled is on for that user ([[user-disabled]]).
- The page's own address and the conditional administrators are typed addresses, not accounts; the rule does not touch them.

## Where is it?
- Both senders read the address with `pg_user_enabled_sql('user')`: `add_comment.php` (a comment published or held on posting) and `send_comment_email_to_administrators()` in `includes/fn/mail.php` (the job's scheduled publish, a comment an order adds).
- The condition is in the join, not in `WHERE`: `add_comment.php` reads the whole record with that query, and a condition in `WHERE` would answer "the submitted form could not be found" to the visitor.
- `pg_comment_admin_addresses()` leaves the empty address out, so the other moderators still get the e-mail.
- Enabling the account again brings the e-mails back; the record's form editor is not changed.

## How is it checked?
- `tests/comment_admin_mail_test.php` pins the condition in both queries. A new reader of a staff account's address for an e-mail carries the same condition.

Related: docs/memory/designer/page-comments-hunt.md, docs/memory/designer/comments-watcher-mail.md
