---
name: bell-own-comment
description: The bell leaves out a comment for the account that wrote it; colleagues see it; one written signed out belongs to nobody; badge, device banner and API follow the same ladder
---

## Does the bell tell a person about their own comment?
- No. `pg_notification_comment_visible()` (`includes/notifications.php`) answers false when the comment's `comments.created_user_id` is the reader's id; everybody else who may edit the page's folder sees the row as before.
- Before, a shop owner who answered a customer's conversation read "New comment … Reply" about the answer they had just written.

## What about a comment without an account?
- `created_user_id` is 0 for a comment written signed out or brought in from the Fediverse: it is nobody's own, so the row stays, also when the same person wrote it as a visitor. A row whose comment is gone (`NULL`) is nobody's own either.

## Which places follow it?
- All that ask the ladder `pg_notification_visible()`: the bell's list and count, Mark all as read, the device banner (`pg_push_enqueue_notification()`, asked again at send time by `pg_push_queue_still_relevant()`), the badge on a device (`pg_push_badge()`) and the API's notifications list and count (`includes/api/resources/account.php`, with the account that owns the key).
- No digest reads comment rows of the `notifications` table.
- The row itself is still written once for the site: only who sees it changes, so a row nobody else may see stays in the table until its comment is deleted.
- Tests: `tests/bell_own_comment_test.php`.

Related: docs/memory/ui/notification-links.md, docs/memory/ui/bell-read-rule.md, docs/memory/ui/bell-row-deleted-record.md
