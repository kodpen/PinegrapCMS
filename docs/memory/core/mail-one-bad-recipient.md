---
name: mail-one-bad-recipient
description: One malformed or refused address among the recipients of a mail; who still gets it, what is tried again, no second copy to those who have it
module: mail, mail_queue
---

## What happens when one of several addresses is bad?
- PR #23522 (2026.11.0). Before, a malformed second `to`, `bcc` or `reply_to` stopped the whole message, and a BCC the mail server refused made `email()` answer false although the buyer had the message: the queue sent the buyer the same receipt six times.
- Malformed: left out by `pg_mail_add_people()` (`includes/mail/recipients.php`), the others get the message. With no usable `to` the message still fails for good.
- Refused by the SMTP server: `PgMailMessage` (`includes/mail/message.php`) with `PgMailSmtp` keeps the answer for each recipient. `email()` answers true as soon as one main recipient (`to`) has the message.
- Refused for now (4xx) and a job runs: a row of its own in the queue for the rest, which passes by those who have it. Refused for good (5xx), or no job: a line in the activity log, 'The e-mail "…" was sent, but not to …'.

## The main recipient is refused and the shop's copy went?
- `email()` answers false, and the message is tried again as before. The stored properties get `delivered`, the addresses that have it: they stay in the headers and get no second copy, also after Retry.

## What is not covered?
- A sending service's API and a connected account take or refuse the message as a whole; `delivered` is not read there.

Test: `tests/mail_one_bad_recipient_test.php`.
