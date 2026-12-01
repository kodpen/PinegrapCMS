---
name: bug-hunt-areas-incoming-mail-parse
description: Bug hunt of incoming mail parsing (2026-12-01): pg_mail_parse() and the socket IMAP client pg_imap_*(); what was fixed, what read clean
---

## What was read?
- `includes/fn/mail_parse.php` and `includes/fn/imap_client.php`, with `tests/mail_parse_test.php` and `tests/imap_client_test.php`.
- Area named in `bug-hunt-areas-13.md` (`incoming-mail-parse`).
