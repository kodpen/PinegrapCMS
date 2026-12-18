---
name: mail-parse-hunt
description: Bug hunt of the incoming mail parser pg_mail_parse() and its hand-over to the Workspace ingest (2026-12-18): six faults fixed, what read clean, what was left
module: mail_parse
---

## What was read?
- `includes/fn/mail_parse.php` whole; `ws_mail_ingest()`, `ws_mail_ingest_unwind()`, `ws_mail_attachments_sort()`, `ws_mail_html_text()` and `ws_mail_tidy_text()` in `includes/workspace/mail.php`; `ws_mail_ingest_message()` and the `.eml` upload in `mail_settings.php`.
- Tests: `tests/mail_parse_hunt_test.php` (new), `mail_parse_test.php`, the `workspace_mail_*` tests. 150,000 random messages built from MIME pieces raised no warning or error.

## Which faults were fixed?
- A display name in an encoded word holding a bare comma (`=?utf-8?Q?Doe,_John?= <a@b>`) was split at the comma: the sender read `_John?=`. An encoded word is now one token in `pg_mail_address_list()`.
- `format=flowed` plain text (Thunderbird, Apple Mail) showed every paragraph broken at about 72 characters. It is joined by RFC 3676 (`pg_mail_unflow()`, `delsp=yes`, quote depth, space stuffing, `-- ` kept).
- A forwarded mail attached as `message/rfc822` without a name (Outlook, Apple Mail) was refused by the ingest as nameless, or dropped when inline. It is named `<subject>.eml` (`pg_mail_forwarded_filename()`: dots out, so `Fwd: index.html` cannot name a refused type; `message.eml` without a subject).
- Outlook's Korean label `ks_c_5601-1987` and Chinese `gb2312` mail with GBK characters fell back on windows-1254. These labels (and `euc-kr`, `x-gbk`, `unicode-1-1-utf-8`, `x-mac-roman`) are read as browsers read them.
- HTML without a charset parameter that names it in `<meta>` was read as windows-1254. Now valid UTF-8 with an 8-bit byte is read as UTF-8 first, then the meta charset is used, unless it says UTF-8, UTF-16 or UTF-32 (a UTF-16 meta over ASCII made the body unreadable, #16387); rule and its reason in `mail-parse-meta-charset.md`.
- A UTF-8 byte order mark at the start of a plain or HTML body stayed in the text (an invisible first character, or `ï»¿` under a single-byte label). `pg_mail_parse_leaf()` drops it and reads the part as UTF-8 whatever the label or `<meta>` says, as browsers do; a UTF-16 part's mark left by the conversion is dropped too. Only a leading mark goes (#16353).

## What read clean?
- RFC 2047 words split across folds and joined per charset, unknown charsets, Q `_`, words without spaces around them; RFC 2231 continuations and charsets; nested multipart, a boundary that is a prefix of another, a missing closing boundary; quoted-printable soft breaks and trailing space; base64 with inner padding; dates with comments, `UT`, a wrong day name.
- Ingest: a failed item INSERT is read back as duplicate or `not_saved`; a failed message INSERT unwinds; `sent_at` past 2106 and a 64 KB `to_list` are clipped by the non-strict `sql_mode`, not refused.

## What was left, and why?
- Two mails with the same Message-ID (a broken form script that writes one for every mail) are one mail: the second is `duplicate`. Changing the key is a schema and behaviour question.
- A part with no name that is not a picture shown by `cid:` (an `application/pdf` without a name) is still refused by its type; naming it would be a behaviour change of `mail-ingest.md`.
- A forwarded mail kept as `<subject>.eml` is still refused by the channel's upload check when libmagic reads it as `text/html` (it does when the attached mail starts with `Subject:`, `To:`, `Message-ID:` or `X-…` and holds HTML near the top; `From:`, `Received:`, `Return-Path:`, `Date:` read as `message/rfc822`). The check is `ws_upload_inspect()` (`workspace/files.php`), a safety rule every upload shares, so loosening it for `.eml` is a security question, not changed.
- The ingest in `includes/workspace/mail.php` was re-read after the fixes: the text, HTML, attachment sorting and unwinding keep them; nothing there needed a change.
