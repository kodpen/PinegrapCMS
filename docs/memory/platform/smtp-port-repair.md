---
name: smtp-port-repair
description: An SMTP port that does not answer (cannot connect, timed out, wrong TLS mode) is tried on the same host's other secure port; stored and told when it verifies; the sentence when neither answers
module: smtp_tls
---

## What happens when the SMTP port does not answer?
- Issue #15565, decision `workflow/decisions-made-product-240.md` (widens 153). Before: a port that could not be reached, timed out or did not speak its TLS mode failed with PHPMailer's text, and the port was changed by hand.
- `pg_smtp_tls_repair()` (`includes/fn/smtp_tls.php`), called by `email()` after a failed send on the system, campaign or Workspace mailbox SMTP route, on a test and a real send alike.

## Which failures count as a port that does not answer?
- `pg_smtp_tls_port_failure()` (pure): PHPMailer's "could not connect" or "SMTP connect() failed" (its translation or the English), or a socket text: timed out, connection refused, failed/unable to connect, network unreachable, no route, reset.
- Never: a refused sign-in, sender, recipient or message (PHPMailer's `authenticate`, `from_failed`, `recipients_failed`, `data_not_accepted`, translated or English) wins over any other text: nothing is probed.

## What is tried?
- The failed port is probed once (`pg_smtp_tls_probe()`, 5 s wait). It verifies now: the error stands. It answers but its certificate fails: the certificate repair, `smtp-certificate-repair.md`.
- It does not answer, or not in its TLS mode (no greeting, no STARTTLS): the sibling (`pg_smtp_tls_sibling()`: 587 or 25 to 465, 465 to 587) is probed with full verification and the same 5 s wait, so a host with both ports closed does not hold the request for two more full timeouts. A port with no sibling (2525): the error stands.
- Sibling verifies: `pg_smtp_tls_move_to_sibling()` sends there and stores the port exactly as the certificate repair does (`pg_smtp_tls_store_port()`, `pg_smtp_tls_moved_port()` for the request's later messages, the Site Log line, the test screen notice): "Port 587 of mail.shop.test did not answer. Port 465 verified, so the site now sends through port 465."
- Neither answers: nothing stored; `pg_smtp_tls_unanswered_sentence()` says both ports were tried and that outgoing mail ports may be closed on this server. The sibling answered but did not verify: it says so instead.
- A port that answers is never probed; verification is never switched off; no sign-in over an unverified connection.

## How long does a send wait for the server?
- `pg_smtp_tls_waits()`, called by `pg_smtp_tls_prepare()` on every SMTP route: 15 s for the connection; in a web request 60 s for each answer (`SMTP::$Timelimit`, doubled by PHPMailer for the answer to the message). Before, PHPMailer's 300 s for each: a visitor whose form was saved got the web server's error page and sent it again.
- A message a job can send later (`'sent_again'`, `core/mail-queue-hourly-job.md`) gives the connection and its answers up to the sign-in 10 s (`pg_smtp_tls_connect_short()`); the message keeps the 60.
- A background job (`pg_cron_is_background_run()`) keeps 300 s for an answer: a message the server takes after the wait would be sent a second time by the retry.

## How was it verified?
- `tests/smtp_tls_test.php` (which failures count, the sentences). A local SMTP pair (test CA, `mail.pair.test` on 127.0.0.1): 587 closed and 465 open, then the other way round: the message went out on the sibling, one Site Log line, the next sends connected straight to it with no probe; 587 speaking implicit TLS moved to 465; both closed: the both-tried sentence, nothing stored, no sign-in sent.

Related: docs/memory/platform/smtp-certificate-repair.md, docs/memory/workspace/mail-email-fields.md
