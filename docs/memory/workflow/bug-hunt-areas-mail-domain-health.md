---
name: bug-hunt-areas-mail-domain-health
description: Bug hunt of the e-mail sending domain health card (2026-12-05, #13796): the SPF, DKIM and DMARC checks of Site Settings › E-mail sending › Sending domain; five fixes, what read clean, what is left
module: mail_domain_health
---

## Which area was it?
- "E-mail sending domain health": `includes/fn/mail_domain_health.php`, the Sending domain card of Site Settings › E-mail sending, the Sending tab's pill and `tests/mail_domain_health_test.php`. PR #13796.

## What was fixed?
- The default config's `DKIM_DOMAIN` `example.com`: `email()` signed `d=example.com` and the DKIM row offered a record under example.com, while the card checked the site address's domain. `email()` and `pg_mail_settings_dkim_shown_record()` now use `pg_mail_sending_domain()`, the card's rule.
- An SMTP host of a mailbox provider (Gmail and Google Workspace, Microsoft 365, Yandex) read "Check" with a correct SPF record and offered `a:smtp.gmail.com`. `pg_mail_spf_smtp_includes()` maps the host to the provider's include (`_spf.google.com`, `spf.protection.outlook.com`, `_spf.yandex.net`), which is offered and counts as covered; the host itself still counts too.
- The SMTP host box as PHPMailer takes it (`tls://host:587`, `host1;host2`, a trailing dot) was never found in the record and the offered `a:tls://…` was not valid SPF: `pg_mail_spf_expected()` reads the first host without scheme or port.
- The Copy button did nothing on a plain-HTTP panel (`navigator.clipboard` is HTTPS only): it falls back to selecting the field and `execCommand("copy")`.
- With no sending domain the card printed `_dmarc.`, `pinegrap._domainkey.` and an empty name: no DNS name is shown then.

## What read clean?
- The DNS text joining, the lookup failure and empty-resolver rule (never red), DKIM key comparison of the zone line and the published record, DMARC search upward with `sp=`, two-record and `+all` flags, the offered SPF insertion before `all`/`redirect=`, the rates and their limits, the Sending tab pill and the fold line.

## What is left?
- The rates window (30 days of bounces against 7 days of queue sends) is #13372, waiting on a decision in #13447.
- `includes/workspace/mail_reply.php` reads `DKIM_DOMAIN` without the example.com rule; outside this area.

Related: docs/memory/platform/mail-domain-health.md, docs/memory/workflow/bug-hunt.md
