---
name: smtp-certificate-repair
description: An SMTP connection whose certificate fails: the probe that reads why, the sibling port tried with full verification, when the port is stored, what is never done; the cleaned error detail
module: smtp_tls
---

## What happens when an SMTP server's certificate does not verify?
- Issue #13018 (PR #13019): a provider's 587 showed an expired certificate for another name while its 465 verified; every new installation (empty port = 587) failed "Send a test e-mail" with "certificate verify failed" until someone changed the port by hand. Decision: `workflow/decisions-made-product-153.md`.
- `email()` (`includes/fn/mail.php`) catches the failed send on an SMTP route (system, campaign, a Workspace mailbox's `smtp`) and calls `pg_smtp_tls_repair()` (`includes/fn/smtp_tls.php`), on a test and a real send alike.

## What does the probe do, and what does it never do?
- Only when the error may be TLS (`pg_smtp_tls_failure_suspected()`: "certificate", "ssl" or "tls" in it; on 465 also PHPMailer's "could not connect", the only text implicit TLS gives) and the host is one plain name (no list, prefix or `:port`).
- `pg_smtp_tls_probe()`: a handshake with full verification (store as below, host name checked); when it fails, one more handshake without verification only to read the certificate (`capture_peer_cert`). Over STARTTLS it sends the greeting's EHLO and STARTTLS, nothing else; the socket closes right after the handshake. No sign-in, no message ever goes over an unverified connection; verification is never switched off.
- Port unreachable, or it verifies now: not a certificate failure, PHPMailer's error stands.
- `pg_smtp_tls_reason()` (pure): `expired` (with the date; names too when none covers the host), `not_yet` (validity not begun: check this server's clock, #13580), `name` (the certificate's names), `issuer` (in date, right name, still failed), `unknown` (no certificate read).

## When is the other port used and stored?
- `pg_smtp_tls_sibling()`: 587 or 25 → 465 implicit TLS; 465 → 587 STARTTLS; any other port has none.
- When the sibling verifies in full: the message goes out there; the route's port is stored only while it still names the same host and the failed port (`pg_smtp_tls_store_port()`: `SYSTEM_SMTP_PORT` / `CAMPAIGN_SMTP_PORT` in `config.php`, or the box's `smtp_port` in `ws_mail_boxes.settings`, found by `smtp['box']`).
- A Site Log line says which port failed and why; the test screen shows the same sentence as a notice, and the port box drawn after it shows the new port (`pg_smtp_tls_stored_port()`). The next send connects straight to it: no probe.
- In the same request too: `pg_smtp_tls_moved_port()` sends a batch's later messages (campaign job, mail queue) to the new port.
- A queued mailbox message keeps its own copy of the port and may probe once more; the box is already stored.
- Neither verifies: the send fails with `pg_smtp_tls_failed_sentence()` (what is wrong, that the other port did not verify either, that it could not be reached, e.g. outbound 465 blocked, or that it answered without TLS; what to do: renew, the right host name, or update the CA bundle for an unknown issuer), never the raw OpenSSL text. Nothing is stored.
- A port that verifies is never probed or touched.

## What is the error's detail line now?
- `pg_mail_error_printable()` cleans every failure error before it is logged: a labelled part that arrived as raw bytes (PHPMailer's "SMTP Detail:" over TLS bytes: not UTF-8, or control characters) goes with its label; invalid UTF-8 and control characters elsewhere are dropped.

## How was it verified?
- `tests/smtp_tls_test.php`; a local SMTP pair (587 STARTTLS with an expired certificate for `*.othername.test`, 465 with a valid one from a test CA given as `CURL_CA_BUNDLE`) both ways round, and a sandbox test from Site Settings › E-mail: 465 stored and logged, no second probe; with both bad nothing stored, no AUTH sent.

Related: docs/memory/platform/ca-store-choice.md, docs/memory/core/smtp-kept-password.md, docs/memory/workspace/mail-email-fields.md
