---
name: bug-hunt-areas-sms
description: The bug hunt in SMS sending (2026-12-01): the SMS layer, the Netgsm, İleti Merkezi and Twilio drivers, what was fixed, what was read clean, what is left
---

## Which area was it?
- SMS (`sms` in `bug-hunt-areas-13.md`): `includes/fn/sms.php` and the drivers in `includes/sms/` (Netgsm, İleti Merkezi, Twilio), and the screens that set the provider and send.
- Also read: `sms_inbox.php` (stop words, polled inboxes), `sms_codes.php`, `sms_reply.php` (parts counter and its JS twin), `sms_messages.php`, the SMS queue, and every caller that hands a number to `pg_sms_enqueue()` or `pg_sms_message_queue()`. PR #12734.

## What was fixed?
- A polled stop word the channel did not keep (sender held, channel archived) wrote a marketing refusal on every two-minute ask for two days, and undid a yes given on the site since: `pg_sms_stop_due()` (`platform/sms-incoming-stop-words.md`).
- Bare E.164 digits handed to the queue: a foreign number was refused and Cuba's 53 5… went to +90 5…. Fixed in the one-time code (`sms_codes.php`), the overdue receivable SMS (`erp/notify.php`) and the survey's SMS and WhatsApp message (`feedback_answer.php`, `feedback_whatsapp.php`): each now passes `pg_sms_dial()`.
- Netgsm's and İleti Merkezi's inbox dates were written and read in the site's zone; on a UTC site each customer's SMS came three hours late: `pg_sms_turkish_date()` / `pg_sms_turkish_time()` (`platform/sms-incoming.md`).

## What was read and found clean?
- `pg_sms_number()` and the variants the consent search uses; the three drivers' refusal, silence and error rules (retry only when nothing reached the provider, uncertain otherwise); `00` / 200 / 2xx without an id is uncertain; the queue's claim, stuck rows, expiry and Retry; the 1,000-character limit with the marketing footer; the switch and account save on the SMS card and the providers' pages; the test message's hourly limit.
- Screens at 1,440 and 390 px, light and dark on a sandbox: the SMS card, Netgsm's and Twilio's pages of Connections, Communication › Sends on SMS: no shift, no overflow.

## What is left?
- #12741: a refused save on a provider's page of Connections comes back with every field empty and unmarked; `connections.php` clears the form before the page is drawn (held by #12730 then).
- Netgsm's `TR` encoding is sent for any non-ASCII character; an emoji may still arrive garbled. Not tried on a live account.
