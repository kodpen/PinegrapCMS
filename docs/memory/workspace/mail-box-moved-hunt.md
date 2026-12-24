---
name: mail-box-moved-hunt
description: Bug hunt of a Workspace mailbox that moves to another provider and address (2026-12-23, #19126): five faults fixed, what a changed box keeps, the new box beside the old one, what was left
---

## What was fixed?
- Copies of old mail in the new account, dated by the server on the day of the copy, opened a conversation each: `mail-fetch-position.md`.
- Test connection before the first read of the new server moved `ok_at`, and the mail that came while the old account was dead was never looked for (`ws_mail_box_test_counts_as_read()`).
- The Sent folder kept its position on another server and brought in copies of old answers as new ones: `mail-sent-folder.md`.
- The checking server goes with the receiving server; saved unchanged with a new one it gives way to the service's own or to none, which Test connection fills (`ws_mail_box_auth_server_kept()`).
- What waits in the mail queue leaves by the box's server, sign-in and address of now: `ws_mail_box_waiting_moved()` after every save rewrites the box's `queued` and `failed` rows, never one being sent. Before, it left by those it was written with, so an old password that had expired failed it.

## What does a box keep when its server and address are changed?
- Its id, so its conversations, their holders, reminders, tasks and what a flow kept of them. An answer to an old conversation leaves from the new address with the old thread's headers and `[#T<id>]`; the customer's answer joins it.
- The password is asked for again (`mail-box-drawer.md`). A box whose sign-in fails is red in System status.

## Who is the sender of forwarded mail?
- A server that redirects keeps the customer. A mail sent to both addresses comes in once; an answer forwarded back is dropped by the site's mark.
- A failure report of a mail sent before the move, forwarded to the new box, is still recorded: the token signs the recipient, not the mailbox.

## What was left?
- Reply to all adds the old address, and a mail forwarded as a new message has it as the customer: #19214.
- A second box beside the old one knows nothing of it: a mail read by both opens two conversations, and an answer to an old one opens a new one (#19231). Changing the box avoids both.
- A box reads only with a site account (`user_id` 0), so a colleague's own connected account is not touched by the move (read in the code).
- Not tried: a real provider, Google and Microsoft accounts.

Test: `tests/mail_provider_changed_test.php`.

Related: docs/memory/workspace/mail-overview.md, docs/memory/workspace/mail-box-remove.md
