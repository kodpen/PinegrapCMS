---
name: mail-queue-list-hunt
description: First bug hunt of includes/fn/mail_queue_list.php (2026-12-19): the unknown-outcome delete question fixed, what read clean, which parts no screen draws any more
module: mail_queue_list
---

## What was fixed?
- Delete on a text message whose state is Outcome unknown asked "The message will be deleted from the queue and not sent.", though the provider may already have delivered it. `pg_mail_queue_list_delete_question('uncertain')` now says it will be deleted and "It may already have reached the recipient."; the Sends screen (`pg_messages_sends_delete_question()`) passes the row's own state instead of folding every unsent state into `queued`.
- Test: `test_mail_queue_list_delete_question_unknown_outcome`.

## What does a person still reach in this file?
- `mail_queue.php` only forwards to Communication › Sends (`ui/mail-queue-paging.md`). No screen draws the `mail_queue` / `mail_queue_sms` lists: their sources answer only a `list_table_rows` call naming them. The rows (`pg_mail_queue_list_row()`, `pg_sms_queue_list_row()`) are reached by no person.
- Sends uses the delete question, `pg_mail_queue_list_time()`, `pg_mail_queue_list_wrap()`, the status labels, `pg_sms_queue_list_kinds()`, `pg_mail_queue_bounced()` and `pg_mail_queue_sent_apps()`.

## What read clean?
- Export: the screen and the file both turn a time with PHP's `date()` (the site's zone), so the exported time matches; 0 is an empty cell; cells are written as inline strings, never formulas, so a subject starting with = + - @ stays text.
- Bounce ties: a bounce counts only while the item's `outbox_id` is the row (Send again moves it, and only a failed item can be sent again, so a bounced sent row keeps its own); twice bounced shows the oldest words. The bounce text is the DSN status and diagnostic only, no channel name or message body.
- Search: LIKE escapes `%`, `_` and `\` (`pg_list_like_pattern()`), so `a+b@x` and `50%` are found as typed; I/ı/İ fold on a Turkish panel.
- Kinds and types cover `pg_sms_kinds()` and `pg_mail_source_kinds()`; a removed kind shows its raw key. The sources open only for role <= 2 and an existing table.
- Sends' "when" cell guards 0 before `pg_mail_queue_list_time()`; a sent row's `sent_at` is always written.

## What is left open?
- A bounced row reads "Not delivered" but is found by searching "Sent", not "Not delivered" (Sends' search is `pg_messages_sends_search()`).
- A bounce answering one of several recipients marks the whole Workspace mail row Not delivered, without naming the address.
