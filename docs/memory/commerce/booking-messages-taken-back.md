---
name: booking-messages-taken-back
description: A booking's e-mails and texts that still wait when it is cancelled, moved or has begun: which are taken back, which are written again, when a reminder expires
module: booking_messages
---

## Why would a booking's message still wait?
- The mail server or the SMS provider refused it for now (tried again over hours), the campaign job stood still, or the profile sends it later. The reminder then went out after the mail that the booking was cancelled, or after the visit.

## What is taken back when the booking changes?
- `pg_booking_changed()` calls `pg_booking_messages_withdraw()` before it writes the new message, also when the customer is not told (`$tell` false).
- Cancelled: confirmation, reminder and move, e-mail and text (`pg_booking_messages_outdated()`).
- Moved: the reminder e-mail and every waiting text. The other e-mails stay, as the job writes them again from the booking as it is (`core/campaign-waiting-present-text.md`); a text message keeps the time it was made with.
- Moved again while the first "moved" e-mail waits (#22572): once the new one is written, `pg_booking_moved_mail_once()` cancels the older ones of the same campaign profile. Both would say the present time, so the customer got one mail twice. Moved again without "Tell the customer", the waiting one stays and carries the present time.
- E-mails become `cancelled` and stay listed under Sends; texts leave the queue (`DELETE … status = 'queued'`), as a cancelled SMS campaign's do. One sent, or claimed by a run, is left.

## What happens to a reminder once the booking has begun?
- The e-mail: `pg_email_campaign_close_begun()` closes it unsent with a Site Log line, whatever time its profile sets (`platform/campaign-hold-late.md`). Asked by the campaign job and the Send Campaign window.
- The text: it expires at the booking's start (`$until` of `pg_sms_message_queue()`), other booking texts after two days.

Test: `tests/practice_two_months_test.php`.

Related: docs/memory/commerce/booking-messages.md, docs/memory/commerce/booking-move.md
