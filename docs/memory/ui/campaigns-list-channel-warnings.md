---
name: campaigns-list-channel-warnings
description: When Communication › Campaigns warns "SMS is not set up" and when it says the server cannot send e-mail: only about a channel one of the listed campaigns uses
module: messages_campaigns
---

## Which channels does the Campaigns list warn about?
- Only those of the campaigns it lists: `pg_messages_campaign_listed_channels()` (pure) reads the channel from the row ids (even e-mail, odd SMS), so the filters and a role 3 user's own campaigns count by themselves. An empty list warns about nothing.
- SMS: an SMS campaign is listed and `pg_sms_ready()` is false.
- E-mail: an e-mail campaign is listed and Sends' own finding holds (`pg_mail_transport_warning_shown()` on the newest message the queue tried, `core/mail-transport-failure.md`), read with the way campaigns leave: a site whose campaigns have their own mail server is not warned.
- Both can stand. Role <= 2 gets the button to the setting (Set up SMS, Open E-mail sending); role 3 reads "A manager can fix this."

## What was the symptom?
- Issue #19616: the SMS warning stood on every site without an SMS provider, also with no SMS campaign, and nothing on the list said that the site could not send e-mail, which Sends did say.

## Tests?
- `tests/messages_campaigns_test.php`.
