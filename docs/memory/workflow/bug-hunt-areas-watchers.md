---
name: bug-hunt-areas-watchers
description: Bug hunt of Watchers (add_or_remove_watcher.php, PR #14062): the four faults it fixed and what read clean
---

## What did the Watchers hunt fix (PR #14062)?
- Item type spelling: `watchers.item_type` is an enum, so `Submitted_Form` is stored as `submitted_form`, but the handler compared it in PHP and skipped the designed record page's access check. A member could follow a hidden record, then see it and get its comment mail. Now every add asks `pg_comment_thread_verify()` ([[comment-thread-verify]]) and stores the accepted type and id.
- Blank address: the view access watcher lookup and both self lookups matched `email_address = ''` rows (watchers by user id) for a member with no stored address. Now `AND email_address != ''` ([[submitter-email-access]]).
- A manager's empty add box matched the first account without an address; now refused as not valid.
- A manager adding a member who already follows by address got a second row; the duplicate check counts the account's address row.

## What read clean?
- CSRF (`validate_token_field()` first), the redirect (`pg_safe_redirect_path()`), the page gates (comments, watching, login, view access), the manager's right (page edit access, form editor, submitter when the page allows it), remove by id within the thread, list fields counted as not given, names escaped in the widget list.

## What was left as it is?
- An unknown username answers "not valid" while a known one is added: the manager's box needs the account to exist. Classic form item view pages take any record id (as `add_comment.php`); the row only counts on that page.
- Tests: `tests/watcher_handler_test.php` (source and decision; no database).
