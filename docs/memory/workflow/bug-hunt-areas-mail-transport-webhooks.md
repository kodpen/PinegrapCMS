---
name: bug-hunt-areas-mail-transport-webhooks
description: Bug hunt of the mail transport webhooks (2026-12-06, #13910): mail_webhook.php, its key and signature checks, the five readers; four faults fixed, what read clean, what was left
---

## What was the area?
- `mail_webhook.php`, `includes/fn/mail_webhook.php` and `pg_mail_<key>_webhook()` / `_webhook_verify()` in `includes/mail/` (Brevo, Mailgun, Postmark, Resend, SES). Earlier fixes (#13332: Mailgun temporary, Brevo batched, SES not-spam, SNS confirm visit) were not repeated.

## What did it fix? (#13910, each with a test in `tests/mail_webhook_hunt_test.php`)
- Mailgun `failed` with reason `suppress-unsubscribe` recorded a hard bounce: an unsubscribed customer lost order mail. Now nothing.
- Resend `to` given back as `"Name" <address>` recorded nothing: the address inside is read.
- Resend bounce or complaint of a message with several `to` suppressed all of them: now none (the report does not say who).
- SES through SNS raw message delivery answered 400 to every report: read from the SNS headers.
- The mapping now: `core/mail-transport-webhook-mapping.md`.

## What read clean?
- The order of the answers (405, 404, 429, 503, 403, 401, 413, 400), the URL key's `hash_equals`, the body limit with one byte more read, the header names, Mailgun's HMAC and Resend's Svix check (several `v1` entries, `whsec_` prefix), the stale answer, the replay list and its lock, the SNS confirm host check, `pg_mail_webhook_decide()`, the card's save decision, Postmark's and Brevo's mapping.

## What was left?
- A bounce of a Resend cc or bcc copy cannot be told from the `to` (the report lists only `to`).
- The replay id is noted before the bounce is written; a database failure after it drops the provider's retry. Rare, and no fault seen.
- SNS signatures are still not verified (the URL key is the credential, as `core/mail-transport-webhooks.md` says).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/mail-transport-webhooks.md
