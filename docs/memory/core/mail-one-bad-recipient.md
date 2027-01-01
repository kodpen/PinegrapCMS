---
name: mail-one-bad-recipient
description: One malformed or refused address among the recipients of a mail; who still gets it, what is tried again, no second copy to those who have it
module: mail, mail_queue, mail_queue_list, messages_sends
---

## What happens when one of several addresses is bad?
- PR #23522 (2026.11.0). Before, a malformed second `to`, `bcc` or `reply_to` stopped the whole message, and a BCC the mail server refused made `email()` answer false although the buyer had the message: the queue sent the buyer the same receipt six times.
- Malformed: left out by `pg_mail_add_people()` (`includes/mail/recipients.php`), the others get the message. With no usable `to` the message still fails for good. An unusable reply address: the log says the mail went without it.
- A domain in letters beyond ASCII is added in its xn-- form (`pg_email_one_spelling()`), so a sending service gets it too, a malformed one is left out like any other, and two spellings of a mailbox get one message. With İ or ẞ in the domain it is left out: it would name another domain.
- Refused by the SMTP server: `PgMailMessage` (`includes/mail/message.php`) with `PgMailSmtp` keeps the answer for each recipient. `email()` answers true as soon as one main recipient (`to`) has the message.
- Refused for now (4xx) and a job runs: a row of its own in the queue for the rest, which passes by those who have it. Refused for good (5xx), or no job: a line in the activity log, 'The e-mail "…" was sent, but not to …'.

## The main recipient is refused and the shop's copy went?
- `email()` answers false, and the message is tried again as before. The stored properties get `delivered`, the addresses that have it: they stay in the headers and get no second copy, also after Retry.

## Whom do the queue and the log name?
- Those who do not have it: `pg_mail_missed_by()` for the "given up" line, the bell and the To column of Communication › Sends (`pg_mail_queue_missed()`), `pg_mail_still_waiting()` for the failure entry and the notice to the sender.
- `mail_outbox.recipient` stays the message's first recipient even when they have it: a privacy erasure and the data export find a person's messages by it. The list's search and sort read that column too.

## What does a block do to the rest?
- `pg_mail_queue_gate()`: a `to` address that has the message already is not asked about, so its bounce does not stop the copy others wait for. With nobody left the row reads Suppressed.

## A Workspace mail?
- `ws_mail_send_dispatch()` hands `delivered` on to the row it leaves for the job, and Send again reads it from the row before (`ws_mail_send_passing_by()`). Its writer is told who was left out: `workspace/mail-refused-recipient.md`.

## What is not covered?
- A sending service's API and a connected account take or refuse the message as a whole; `delivered` is not read there, nor by PHP `mail()`: a site that changes its way between two tries sends to everybody again.
- What was tried and what was left: `mail-several-recipients-hunt.md`.

Tests: `tests/mail_one_bad_recipient_test.php`, `tests/workspace_mail_send_hunt_test.php`.
