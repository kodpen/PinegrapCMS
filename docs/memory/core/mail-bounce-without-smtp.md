---
name: mail-bounce-without-smtp
description: Bounces of a site that sends with PHP's mail(): the plain mailbox is the return path, the signed address stands in the X-Pinegrap-Bounce header; what is still not read (#21411)
module: mail_bounces
---

## How are bounces read on a site without an SMTP server?
- `pg_mail_bounce_way()` (`includes/fn/mail_bounces.php`, pure) decides it for every message `email()` sends with a `bounce_ref`: campaigns and queued mail alike.
- With `mail()` the bounce mailbox's plain address is the return path (`-fbounces@…`), and the signed address of `mail-bounce-verp.md` stands in the header `X-Pinegrap-Bounce: <bounces+c4.<16 hex>@…>`.
- Over SMTP the signed address is the envelope sender and there is no header, as before. A connected account and a sending service are unchanged too.

## Why not the signed address in `-f`?
- PHPMailer hands `mail()` an envelope sender only of letters, digits and `@ _ - .` (`isShellSafe()`), a protection against shell injection that stays. The plus sign made it leave `-f` out: ticking "Reads bounces" took the return path off every campaign and queued mail, the server's own user took its place, and no report came to the mailbox.

## What does the header give away, and can it be forged?
- It shows what the return path shows over SMTP: the message's reference and a signature, no address or name of the customer.
- The signature is `pg_mail_bounce_token()`: HMAC-SHA256 with `ENCRYPTION_KEY` over the reference and the recipient, 16 hex. `pg_mail_bounce_dsn_match()` refuses a made-up one, and one signed for another recipient than the report names; such a report stays an ordinary mail.

## How is the report matched?
- The reader is unchanged: `pg_mail_bounce_tokens_in()` finds the signed address anywhere in the raw report, so among the returned message's headers too.

## When is a bounce still not read with `mail()`?
- The receiving server returns none of the message's headers, or returns them encoded (base64): the report is stored in the channel as an ordinary mail. Over SMTP the report's own `To` carries the token, so it is read there.
- The mailbox's own address holds a plus sign or another character `-f` does not take: the envelope stays the From address and no header is added.
- The mailbox is on another domain than the From address: the envelope stays, as over SMTP.

## Tests?
- `tests/mail_bounce_without_smtp_test.php`. Tried on a sandbox with a stand-in `sendmail`, SMTP and IMAP server: the campaign and queue jobs, and reports built by hand read by `workspace_mail_job.php`. No real mail server and no real bounce.
