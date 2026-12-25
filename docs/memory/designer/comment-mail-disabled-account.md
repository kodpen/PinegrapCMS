---
name: comment-mail-disabled-account
description: Why does a disabled account get no e-mail about a new comment: the followers' and the record submitter's mail go to enabled accounts only, an address without an account keeps its mail
module: comments
---

## Who gets the mail about a new comment when an account is disabled?
- A follower or a record's submitter whose account is disabled ([[user-disabled]]) gets none, on a public page too. The moderators' mail follows the same rule ([[comment-notice-enabled-accounts]]).
- The follow (`watchers` row) and the record stay: the mails start again when "Account enabled" is switched on.
- An address without an account keeps its mail. An address that is the e-mail of an account counts as that account, also when it was typed as a follower or in the form's e-mail field; when several accounts carry it, one enabled account is enough.
- The address decides, not `forms.user_id`: a form a member of staff typed in for a customer carries the staff member's id, and disabling that account must not silence the customer.

## Where is it?
- Followers: `pg_comment_watchers_with_access()` (`includes/fn/comments.php`) asks for the accounts of all rows in one query (`pg_comment_mail_accounts()`) on a public page; on any other page `pg_comment_watcher_can_view()` refuses a disabled account.
- Submitter: `send_comment_email_to_custom_form_submitter()` (`includes/fn/mail.php`) reads `pg_comment_submitter_address()`. It sits in the sender because not every path that publishes a comment asks `pg_comment_submitter_mail_due()`.
- `get_submitter_email_address()` itself does not ask about the account: a form reply, an application's decision or correction link and a flow's e-mail concern the person's own submission and still go out.

## What else tells of a comment?
- The classic comments block, the comments widget, a forum topic, the API, the job and a comment from the Fediverse or an order all send through these two senders.
- The bell needs a signed-in panel user; the device push drops a disabled account ([[push-disabled-account]]).
- The count of followers in the watch box still counts a disabled account, as its follow stays.
- The e-mail about an answered product question (`pg_product_question_answer_mail()`) does not ask about the account yet.

## How is it checked?
- `tests/comment_watcher_mail_test.php`: the rows kept, the address rule, the sender's line.
