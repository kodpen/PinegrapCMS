---
name: mail-header-addresses-whole
description: List-Unsubscribe, In-Reply-To and References leave as plain addresses, folded only between two of them and never as encoded words, by PHP mail() and by SMTP (#21040, #21052)
module: mail, mail_queue
---

## Why did mail programs offer no unsubscribe button?
- PHPMailer writes a custom header longer than its line limit as encoded words (`encodeHeader()`). By PHP `mail()`, the default way, the limit is 63 characters, so `List-Unsubscribe` was always encoded; in a header that holds addresses no program decodes them (RFC 2047, section 5).
- `In-Reply-To` and `References` of an answer were spoiled the same way, so it did not join its conversation in the reader's mailbox.
- By SMTP (limit 998) it met a long `References`, and a site address or reply address with letters outside ASCII. The released 2026.4.10 does the same.

## What sends them whole now?
- `email()` builds a `PgMailMessage` (`includes/mail/message.php`), PHPMailer with one method overridden, `createHeader()`. The bundled library is not patched.
- Every added header of plain ASCII goes through `pg_mail_header_fold()`: lines of 78 characters where they can be, folded at white space alone, an address never broken. Text outside ASCII is still encoded by PHPMailer, as are the subject and the names.
- A header with a line break, or with one word that needs a line over 998 characters, is not sent.
- A new header needs nothing of its own: `$mail->addCustomHeader()` in `email()` is enough. Never build a message with `new PHPMailer` beside it.

## What does the unsubscribe address look like?
- `pg_mail_list_unsubscribe_headers()` gives plain ASCII: the domain in its `xn--` form, the path and the part before the @ percent-encoded (`+` is `%2B`). A reply address it cannot write that way is left out and the web address stands alone.

## What keeps a line break out of a header?
- `addCustomHeader()` throws on one, `pg_mail_header_fold()` gives '' for one, `pg_mail_thread_headers()` drops the header, `pg_mail_subject_line()` makes it a space, and PHPMailer takes it out of names.

## Does DKIM hold?
- Yes: the signature covers both List-Unsubscribe headers (`DKIM_extraHeaders`) and reads them unfolded (relaxed). Checked with an outside verifier over the messages caught from `mail()` and SMTP.

## What was left?
- The name of an attached file over the limit is still encoded inside its quotes by PHPMailer. That is a header of the part, not of the message.
- Tests: `tests/mail_header_addresses_test.php`.
