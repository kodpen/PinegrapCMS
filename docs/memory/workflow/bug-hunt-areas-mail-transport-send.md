---
name: bug-hunt-areas-mail-transport-send
description: Bug hunt of the sending side of the API mail transports (2026-12-10, #14816): the drivers' requests and answers, SES signing, the hand-off in email(); five faults fixed, what read clean, what was left
---

## What was the area?
- `includes/mail/driver.php`, the request, answer and send functions of `includes/mail/` (Brevo, Mailgun, Postmark, Resend, SES), `includes/fn/aws_sign.php`, `includes/fn/mail_transport.php` and the transport branch of `email()` (`includes/fn/mail.php`). The webhook readers were hunted in #13910 (`bug-hunt-areas-mail-transport-webhooks.md`).

## What did it fix? (#14816, each with a test in `tests/mail_transport_send_hunt_test.php`)
- Amazon SES refused every message whose sender or recipient name had a letter beyond ASCII ("Güral"): SES takes 7-bit addresses only. Names now go as encoded-words (`pg_mail_ses_address()`).
- A Workspace answer through Postmark, Mailgun, Brevo or Resend lost its own Message-ID (a PHPMailer property, not a custom header), so the customer's reply did not name the stored id. It now goes in the headers.
- A 402 (Brevo out of credit) gave the queued messages up; now retried like 401, 403, 408, 429.
- A subject with a line break (filled from a text area) went to the service as it was; now on one line, as over SMTP.
- One broken UTF-8 sequence, or a page in another charset, made `json_encode()` fail and the message was given up permanently. The read-back now hands UTF-8 (`pg_mail_transport_utf8()`).

## What read clean?
- SigV4 (canonical path, query, headers, scope, date per send), the SES region check and Bcc kept out of the raw MIME, Postmark streams and `cid:` content ids, Mailgun's hand-built form and US/EU host, Resend's lists, Brevo's single Reply-To, the size limit, the permanence rule otherwise, no secret in an error or log line, PHP 7.1 syntax.

## What was left?
- A timeout after the provider took the message sends it again on retry; no idempotency key in the driver contract (Resend and Brevo accept one).
- Brevo's API has no content id: an inline image would arrive as an attachment (no caller embeds one today).
- The provider's message id is not stored on the queue row; webhooks match by address.
- Whether each provider keeps a custom Message-ID was not tried against a live account.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/mail-transports.md
