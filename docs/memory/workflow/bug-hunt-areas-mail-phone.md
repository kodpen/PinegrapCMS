---
name: bug-hunt-areas-mail-phone
description: Bug hunt of Workspace phone conversations (mail_phone.php, 2026-12-05, PR #13626): three ingest faults fixed (answer window time, twin delivery, archived channel), what read clean, issue #13630
---

## Which area was read?
- `includes/workspace/mail_phone.php` whole: the box and its card field, `ws_mail_phone_ingest()` (match by number, status, holder notice, known customer line, event), the WhatsApp and SMS answer, its queue and Send again, the drawer's form.
- Tests: `tests/workspace_mail_phone_ingest_test.php` (new), with the existing mail phone, API mail phone, SMS reply and WhatsApp reply tests.

## What did it fix? (#13626)
- The answer window ran from when the message was read, not sent: an SMS read by the Netgsm inbox poll (a day's inbox) or a WhatsApp webhook Meta retries opened up to 7 days / 24 hours from then, so Reply by SMS could go past the 7 days the reply kind allows. `ws_mail_phone_received_at()` (pure); `last_in_at` never moves back for a late message.
- A message delivered twice at the same moment (the unique key refused the second row) answered `not_saved`, so `pg_sms_incoming_receive()` wrote a second stop refusal. It now answers `duplicate`, as e-mail does.
- A customer whose open conversation sat in an archived channel (the card pointed the box to a new channel, the old one was archived) had every message refused as `no_channel`. `ws_mail_phone_ingest_place()` (pure) opens a new conversation in the box's channel.

## What was read and found clean?
- Duplicate by hash per box, the hourly hold, the kind text, the box write and the Channel field's choice, the reply target's rights and transports, template consent, the file checks, dispatch to both queues, Send again's single press, the drawer form, the event payloads.

## What was left, and why?
- The card's Channel field draws a kept archived channel as "A channel you do not see": a screen change, issue #13630.
- A WhatsApp reaction (also a removed one, emoji empty) opens or reopens a conversation as any message: product behaviour, not changed.
- The API's reply (`api_mail.php`) answers WhatsApp only: outside the file and as documented (`mail-phone-list-event-api.md`).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/mail-phone-conversations.md
