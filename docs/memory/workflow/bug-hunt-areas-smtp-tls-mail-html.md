---
name: bug-hunt-areas-smtp-tls-mail-html
description: Bug hunt of the SMTP TLS layer (includes/fn/smtp_tls.php, 2026-12-05, PR #13580): the three faults fixed and what was read clean
module: smtp_tls
---

## What was the area?
- `includes/fn/smtp_tls.php` only. `includes/fn/mail_html.php` was hunted the same day (#13541) and left alone; what #13276 fixed and read clean (`bug-hunt-smtp-certificate-repair.md`) was not read again.

## What did it fix? (PR #13580 lists each with file and line)
- A reply line with the code alone ("220", allowed by RFC 5321 4.2) did not end the reply: the probe waited for its timeout and called the port unreached, so the repair never ran (or told the sibling as unreachable). `pg_smtp_tls_reply_end()` reads each line now.
- A certificate not valid yet (a fresh one, or this server's clock behind) was told as an unknown issuer with "Update the CA bundle". `pg_smtp_tls_reason()` has the state `not_yet` with `valid_from`; the sentence says "its certificate is not valid before …" and asks to check this server's date and time.
- A sibling port that took the connection but offered no STARTTLS (or no SMTP greeting) was told as "could not be reached from this server", sending the operator to a firewall. The handshake returns `connected`; the sentence says "Port … answered but offers no secure connection."

## What was read clean?
- The plain-host rule, the TLS-suspected rule with PHPMailer's connect text on 465, the wildcard rule (one first label only, never an IP), the subjectAltName/common-name order, the handshake never signing in, the crypto methods (TLS 1.2 and 1.3 added when defined), the probe timeout (5 to 15 s), the moved-port key.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/smtp-certificate-repair.md, docs/memory/workflow/bug-hunt-smtp-certificate-repair.md
