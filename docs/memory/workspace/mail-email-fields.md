---
name: mail-email-fields
description: What email() gained for Workspace mail (G3a #2846, #8646): cc and bcc, the threading headers it lets through, a box's own SMTP server, and the site's mark every mail carries for the loop gate
---

## Which fields did email() gain?
- `cc`: an address or a list, as `bcc` (#8646), in the failure log too.
- `headers`: only Message-ID, In-Reply-To, References, each `<id@host>` tokens (`pg_mail_thread_headers()`; anything else dropped).
- `smtp`: host, port, user, `secret` sealed with `pg_connect_seal()` (a queued row never holds the password), `box` (the box's id, where a certificate repair stores the port); before the message's own `connection` and anything of the site; 15 s timeout; an unreadable secret is a permanent failure.
- Port 465 is implicit TLS (SMTPS), any other port STARTTLS when offered. A port whose certificate fails while the other verifies (Natro's mail.kurumsaleposta.com: an expired `*.natrohost.com` on 587, the right one on 465) is repaired by the site and stored in the box (`platform/smtp-certificate-repair.md`); so is a port that does not answer (`platform/smtp-port-repair.md`). Changing only the port in the box form keeps the password.

## What does a message with neither leave through?
- Type `workspace` with no `smtp` and no `connection` (an answer through the site) leaves as system e-mail does (`pg_mail_message_route()`, `core/mail-route-other-types.md`). Before #15562 it fell to PHP `mail()`.

## What is the site's mark?
- Every mail carries `X-Pinegrap-Mail: <pg_mail_site_mark()>`, 16 hex of an HMAC with the site's key. The loop gate (`ws_mail_loop_reason()`) refuses only this site's mark, so another Pinegrap site's mail (a shop to its supplier's support box) comes in.

## Who uses them?
- Answers and new mails of the Workspace (`mail-reply.md`, `mail-send.md`); `keep_mime` for the sent-folder copy is in `mail-sent-and-bounces.md`.

## Tests?
- `tests/workspace_mail_reply_test.php` (the header filter), `tests/workspace_mail_send_test.php` (cc), `tests/workspace_mail_ingest_test.php` (the mark).
