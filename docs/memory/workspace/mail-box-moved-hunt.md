---
name: mail-box-moved-hunt
description: Bug hunt of a Workspace mailbox that moves to another provider and address (2026-12-23, #19126): what a changed box keeps, its former addresses, the customer of forwarded mail, why not a second box
---

## What was fixed?
- Copies of old mail in the new account, dated by the server on the day of the copy, opened a conversation each: `mail-fetch-position.md`.
- Test connection before the first read of the new server moved `ok_at`, and the mail that came while the old account was dead was never looked for (`ws_mail_box_test_counts_as_read()`).
- The Sent folder kept its position on another server and brought in copies of old answers as new ones: `mail-sent-folder.md`.
- The checking server goes with the receiving server; saved unchanged with a new one it gives way to the service's own or to none, which Test connection fills (`ws_mail_box_auth_server_kept()`), into the settings as they are when the test ends.
- What waits in the mail queue leaves by the box's server, sign-in and address of now: `ws_mail_box_waiting_moved()` after every save rewrites the box's `queued` and `failed` rows, never one being sent. Before, it left by those it was written with, so an old password that had expired failed it.

## What does a box keep when its server and address are changed?
- Its id, so its conversations, their holders, reminders, tasks and what a flow kept of them. An answer to an old conversation leaves from the new address with the old thread's headers and `[#T<id>]`; the customer's answer joins it.
- The password is asked for again (`mail-box-drawer.md`). A box whose sign-in fails is red in System status.
- Every address it had before, in `settings.former_addresses` (lower case, oldest first), added by the save that changes the address and left out again when the box takes it back: `ws_mail_box_former()`, `ws_mail_box_former_after()`. A box moved before that list existed has none.
- Such an address is the box's own in `ws_mail_answer_aliases()`, so Reply to all leaves it out. Before, the answer went to the old address too and came back, or brought a "Not delivered" line.

## Who is the sender of forwarded mail?
- A server that redirects keeps the customer. A mail sent to both addresses comes in once; an answer forwarded back is dropped by the site's mark.
- Architect (2026-12-24): a mail whose From is a former address of this very box takes its customer from Reply-To (`ws_mail_former_customer()`), the first one that is not the box's own; with none it is kept with the old address as the customer. No other sender's Reply-To is read.
- That customer is never verified: the server vouched for the old address, not for the Reply-To, so `auth` pass becomes none and no contact or account is tied.
- Blocks, the hourly hold, threading, rules, the automatic and the away answer and the "E-mail received" event all see that customer.
- A failure report of a mail sent before the move, forwarded to the new box, is still recorded: the token signs the recipient, not the mailbox.

## Why not a second mailbox beside the old one?
- Architect (2026-12-24): a mail stays known once per mailbox, so a mail read by both opens two conversations and an answer to an old one opens a new one. A mailbox that moves is changed in its own row.
- Said where the person decides, one line each: the Choose step of Add a mailbox (only when a mailbox is there already) and Remove's confirm.

## What was left?
- Two places read the present address alone: what no block may hold (`ws_mail_box_addresses()`) and a "+tag" route (`ws_mail_route_pick()`).
- A former address that a second mailbox uses now stays the first one's own, so its Reply to all leaves the second out.
- A box reads only with a site account (`user_id` 0), so a colleague's own connected account is not touched by the move (read in the code).
- Not tried: a real provider, Google and Microsoft accounts.

Test: `tests/mail_provider_changed_test.php`.

Related: docs/memory/workspace/mail-overview.md, docs/memory/workspace/mail-box-remove.md
