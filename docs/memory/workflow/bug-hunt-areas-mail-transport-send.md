---
name: bug-hunt-areas-mail-transport-send
description: Bug hunt of the sending side of the API mail transports (2026-12-10): the drivers' requests and answers, SES signing, the hand-off in email(); what was fixed and what read clean
---

## What was the area?
- `includes/mail/driver.php`, the request, answer and send functions of `includes/mail/` (Brevo, Mailgun, Postmark, Resend, SES), `includes/fn/aws_sign.php`, `includes/fn/mail_transport.php` and the transport branch of `email()` (`includes/fn/mail.php`). The webhook readers were hunted in #13910 (`bug-hunt-areas-mail-transport-webhooks.md`).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/mail-transports.md
