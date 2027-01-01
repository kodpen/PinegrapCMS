---
name: mail-notices-and-event
description: Who hears of a Workspace e-mail conversation (inbox kinds mail_assigned, mail_customer, mail_unheld) and the workspace.mail.received event for scheduled actions and flows (G5b)
---

## Who is told?
- Given to somebody else: inbox kind `mail_assigned` (message = the card, actor = who gave it); being named a stand-in is told apart (`mail-away-stand-in-told.md`). Taking it oneself tells nobody.
- The customer writes again on a held conversation (`ws_mail_notice_tell()`): `mail_customer` to the holder (message = the new mail), unless the holder is gone (`conversation-of-gone-holder.md`) or the mail is automatic (`mail-unheld-told.md`); read with the channel like a mention (`ws_channel_mark_read()`) or by opening the conversation in Incoming e-mail.
- The customer writes and nobody holds it, by e-mail, SMS or WhatsApp: `mail_unheld` to the people of the box, one line a conversation (message = the card), read for all once taken, answered or closed (`mail-unheld-told.md`).
- Given on, put back to nobody or closed: `mail_assigned` and `mail_customer` are read for everybody but the new holder (`ws_mail_notice_let_go()`, #24276); before, "given to you" went on counting for the last holder.
- Opening the conversation in Incoming e-mail or an app reads, for that person and that conversation alone, `mail_customer`, `mail_unheld`, `mail_assigned`, `mail_remind` and `mail_no_answer` (`ws_mail_notice_read()`; the last three stayed unread until #20084). `mail_unsent` and `mail_held` stay: something is still to be done.
- Lines drawn by `ws_mail_inbox_describe()` (subject as body, by phone the message); the API inbox route names the kinds.
- A mail one wrote could not be sent: `mail_unsent` to its writer (message = its card), `ws_mail_unsent_describe()`; not read with the channel (`workspace/mail-send.md`). Nobody holds it: the channel's unread count is the notice.
- A Send later mail held at its time because its writer may no longer answer there (`mail-send-later.md`, #9676): `mail_held` to the writer and to whoever answers for it: the conversation's holder when somebody else, else the channel's owners, in a mailbox's own room its members with the Workspace settings right (`ws_mail_later_held_people()`, pure).
- `mail_held`'s message = the card that left the channel: `ws_inbox_row_visible()` keeps this kind's line though the card is deleted. `ws_mail_held_describe()`: "Not sent from {mailbox}: {subject}", body "Its writer may no longer answer there, so it was not sent. It is in Drafts.", opens the Drafts view. In the bell with the Workspace off (`pg_notification_mail_kinds()`); the API inbox route names it.

## Which event does mail start?
- `workspace.mail.received` (`ws_event()` in `ws_mail_ingest()`, every stored incoming mail, new or not; not a bounce, loop or held mail). Payload: id and conversation_id, channel_id, message_id, box_id, new, customer, customer_email, subject, verified; transport (email); never the mail's text (untrusted, the card carries it).
- A WhatsApp or SMS message starts the same event: `mail-phone-list-event-api.md`. In the catalogue only after the tables exist; record = its channel; placeholders {{record_title}} = subject, {{customer}}; flow outputs in `ws_flow_event_outputs()`; its parity lines in tests/workspace_flows_parity_test.php. The webhook twin with ids only is `workspace.mail.received` in `mail-api.md`.

## What is announced when a conversation closes?
- `workspace.mail.closed` (`pg_announce()` in `ws_mail_conversation_set()`, webhook only, not a flow start): ids, `assignee_id`, `closed_by`; it queues the mail surveys (`platform/feedback-sends.md`). Opened again by hand: their waiting surveys are cancelled.

## Tests?
- `tests/workspace_mail_status_test.php` (wiring), `tests/watch_test.php` (record of the event). The notices and the event's run were not run against a database in the cloud session.
