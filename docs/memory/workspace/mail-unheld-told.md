---
name: mail-unheld-told
description: A customer's e-mail, SMS or WhatsApp message in a conversation nobody holds tells the people of the box: inbox kind mail_unheld, who, how often a device wakes, what tells nobody, when the line is read
---

## Who hears that a customer wrote?
- One function for e-mail, WhatsApp and SMS: `ws_mail_notice_tell()` (`includes/workspace/mail_notice.php`), called by `ws_mail_ingest()` and `ws_mail_phone_ingest()` after the rules and after `ws_gone_mail_take_back()`.
- Held: the holder alone (`mail_customer`, a line a message; none for an automatic mail, #20020). On leave or in quiet hours they are still the only one: nobody else is woken (architect, 2026-12-24). A holder who can no longer open the channel counts as nobody.
- Held by nobody: `ws_mail_notice_people()`, the members of the channel (or of the mailbox's own room) who may answer there (`ws_mail_can_answer()`) and whose notifications are "Tell me about every message". That is the default of every member (`ws_channel_members.notify`), so a fresh site tells everybody. "Only when I am mentioned" and "Never" hear nothing, nor does the team outside a public channel.

## How many lines and wakes?
- One line a person and conversation, kind `mail_unheld`, message = the card. A later message lifts its bell row (`ws_bell_renew()`); its `created_at` stays the moment of the wake.
- One wake until the line is read or an hour has passed (`PG_NOTICE_AGAIN_AFTER`), the rule of a guest's line in `ws_notify()`. Quiet hours hold it; somebody with the Workspace open gets the chat's minute.
- The devices are only queued (`batch`): the general job, or an open Workspace screen, sends one push a person for all that waits. 40 people and 300 new conversations: 12,000 lines and bell rows, about 65 ms a mail on a sandbox, at most one push a person a run of the job. One sender opens at most 20 an hour (`WS_MAIL_SENDER_HOURLY`).

## What tells nobody while nobody holds it?
- `ws_mail_notice_silent()`, pure: a rule closed or gave the mail; a list's or automatic mail, or one from an address nobody reads (`ws_mail_auto_reply_allowed()`, the box's automatic answer asks the same); a stop word; a WhatsApp reaction, correction or system line.
- Never stored, so never asked: a bounce, a loop, bulk mail, a held mail, a blocked sender, a second delivery, a delivery report.
- `workspace.mail.received` still starts for a stored one (closed by a rule, a list's mail with `List-*` only, a stop word): flows run on it.

## When is the line read?
- For everybody when somebody takes the conversation, is given it, or it is closed (`ws_mail_notice_settle()` in `ws_mail_conversation_set()`); a queued banner is dropped.
- For one person: the channel opened, the conversation opened in Incoming e-mail or an app (`ws_mail_notice_read()`; not in `frame.php`, which panel pages load alone), Mark all as read, or the bell. The holder's `mail_customer` lines too (#20020).
- For everybody too when a person answers without taking it (`ws_mail_notice_answered()`), a Send later mail when it is written, an answer from another mail program when the Sent folder is read. An automatic answer is none; "Waiting" set by hand leaves the line.

## What does it say?
- "{customer} wrote in #channel", for a mailbox kept in no channel "wrote to the mailbox {name}"; the bell's short form is "{customer} wrote". Body: the subject, by WhatsApp or SMS the last message. Read with the reader's rights (`ws_inbox_row_visible()`), so who may not open the conversation reads nothing in the bell or on the lock screen.
- A WhatsApp message of a conversation has no `whatsapp_message` bell row: that one showed its text to everybody with the contacts right.

Tests: `tests/workspace_mail_unheld_test.php`; run on a sandbox. PR #19853.

Related: docs/memory/workspace/mail-notices-and-event.md, docs/memory/workspace/customer-message-wakes-device.md
