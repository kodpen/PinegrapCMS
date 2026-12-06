---
name: bug-hunt-smtp-certificate-repair
description: Bug hunt of the SMTP certificate repair and E-mail sending's save (area 50, 2026-12-04): the two faults fixed, what was read clean
---

## What was the area?
- `includes/fn/smtp_tls.php` (#13019), the SMTP part of `email()` (`includes/fn/mail.php`), `includes/fn/mail_settings.php`, `includes/settings/mail_sending.php` and `.save.php`. Workspace files were left alone.

## What did it fix? (its PR lists each with file and line)
- A batch (campaign job, mail queue) read the failed port from the request's constants for every message, so each one failed, probed three handshakes, rewrote config.php and wrote a Site Log line: `pg_smtp_tls_moved_port()` (`platform/smtp-certificate-repair.md`).
- When the other port could not be reached (a host blocking outbound 465), the failure said it "did not verify either", sending the operator to the provider about a certificate never seen: now "could not be reached from this server".

## What was read clean?
- The sibling pair and the stored port only for the same host and failed port, the mailbox port compared as `mail_reply.php` builds it, the probe never signing in.
- The CA store from `pg_ca_bundle_effective()` (a missing override or shipped file falls back to a store that still verifies, never to no verification).
- The kept SMTP password rule and its refusal, the config.php write through a temp file with the OPcache forget, the test sent after the redirect with the saved constants, the repair notice and port box on the test screen.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/smtp-certificate-repair.md
