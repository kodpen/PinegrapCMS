---
name: bug-hunt-areas-incoming-mail-parse
description: Bug hunt of incoming mail parsing (2026-12-01): pg_mail_parse() and the socket IMAP client pg_imap_*(); what was fixed, what read clean
---

## What was read?
- `includes/fn/mail_parse.php` and `includes/fn/imap_client.php`, with `tests/mail_parse_test.php` and `tests/imap_client_test.php`.
- Area named in `bug-hunt-areas-13.md` (`incoming-mail-parse`).

## What was fixed? (PR #12735)
- Mail labelled ISO-8859-1/-9 lost its curly quotes, dashes and euro sign (shown as empty boxes): now read as windows-1252/-1254 (`workspace/mail-parse.md`).
- A plain-text bounce took a status code out of the remote server's IP (`203.4.5.6` gave `4.5.6`, soft): the code must stand alone (`core/mail-bounce-verp.md`).
- An attachment name with a right-to-left override showed a false type (`Fatura<RLO>fdp.zip` as `Faturapiz.pdf`): direction and invisible characters are dropped.
- Hebrew mail labelled `ISO-8859-8-I` showed Turkish letters; ASCII's other names (`ANSI_X3.4-1968`) turned 8-bit bytes into `?`.

## What read clean?
- Header unfolding, RFC 2047 words (joined, split characters), RFC 2231 parameters and continuations, multipart splitting (prefix boundaries, missing closing line), quoted-printable and base64, the date forms, message IDs, the limits.
- The IMAP client: the literal reading, the tokenizer, tagged and untagged answers, LOGIN / PLAIN / XOAUTH2, UID MOVE and its fallback, LIST and the sent folder, modified UTF-7.
- The Workspace channel showing a read mail, at 1440 and 390 px, light and dark: no layout fault.

## What was not fixed?
- A display name inside an encoded word that carries its own quotes (`=?utf-8?B?IkRvZSwgSm9obiI=?=`) keeps them; an HTML part's `<meta>` charset is not read (no label: UTF-8 or windows-1254). Rare, left.
- No real IMAP server was reached (port 993 closed in the cloud session).
