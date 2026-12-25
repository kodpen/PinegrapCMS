---
name: mail-parse
description: Incoming mail MIME parser pg_mail_parse() (G1a of incoming e-mail): result shape, charset fallback, limits, error codes, what it leaves to ws_mail_ingest()
module: mail_parse
---

## What does it do?
- `pg_mail_parse($raw, $options)` in `includes/fn/mail_parse.php` turns a raw RFC 5322 message into decoded headers (`headers[name][]`), `subject`, `from` / `to` / `cc` / `reply_to` (`email`, `name`), `message_id`, `in_reply_to`, `references` (IDs without brackets), `date` (Unix time, 0 unknown), `text` and `html` in UTF-8, `attachments` and `errors`. Pure functions, loaded by `functions.php`; tests in `tests/mail_parse_test.php`.
- The outgoing path (PHPMailer) is separate.

## How are parts sorted?
- Inline `text/plain` and `text/html` parts become the bodies (several are joined); a part with a file name or `attachment` disposition is always an attachment, a text one too.
- `message/rfc822` (a forwarded mail) is an attachment, never walked; without a name it is called `<its subject>.eml`, dots out, else `message.eml`. `multipart/digest` children default to it.
- `format=flowed` text (RFC 3676, `delsp`) is joined into paragraphs (`pg_mail_unflow()`).
- Attachments: `filename` (made safe by `pg_mail_safe_filename()`: no path, no control or `<>:"|?*` characters, no direction overrides or zero-width characters (#12735), no leading dots, 200 bytes; may be `''`), `content_type`, `size`, `disposition`, `content_id`, `inline` (inline disposition, or a cid part without a name), `part` (MIME path `1.2.2`), `content` only with `with_content => true`.
- HTML is returned as received, never cleaned: the card must not render it (`mail-decisions.md`, out of scope); turning it into text is the ingest's job.

## How are headers and the date read?
- Folded lines are joined with one space; a field folded right after its colon (`Subject:` then ` text`) has no leading space.
- `pg_mail_parse_date()` drops comments and the day name before `strtotime()`: a day name that does not match the date (`Tue, 10 Nov 99`) used to move it forward to that weekday. RFC 5322's `UT` zone is read as `+0000` (it used to give 0) (#8594).

## Which charsets?
- RFC 2047 words (adjacent words of one charset joined before conversion, so a split character survives), RFC 2231 parameters and continuations, encoded words inside quoted parameters.
- ISO-8859-1/-9 and windows-1252/-1254 by an own table; others through mbstring, else iconv. `ks_c_5601-1987`/`euc-kr` are read as cp949, `gb2312`/`x-gbk` as gbk. HTML without a charset parameter: `mail-parse-meta-charset.md`.
- ISO-8859-1/-9 are read as windows-1252/-1254, as browsers do (Outlook's curly quotes and €, #12735).
- `ISO-8859-8-I` / `-6-I` / `-E` read as the plain charset; ASCII's other names (`ANSI_X3.4-1968`…) fall back like `us-ascii` (#12735).
- ISO-2022-JP, UTF-7, HZ and UTF-16/32 are converted even without an 8-bit byte (#12522).
- A leading byte order mark wins over any label (WHATWG): UTF-8, UTF-16LE/BE, UTF-32LE/BE (`pg_mail_byte_order_mark()`); the part is read in it, the mark dropped. Only UTF-8's was read before #16439.
- Unlabelled, `us-ascii` or unknown charset with 8-bit bytes: valid UTF-8 is kept, else read in the site language's page. Labelled UTF-8 with broken bytes: only those become U+FFFD. Output is always valid UTF-8; header values never hold control characters or line breaks.

## Which limits and errors?
- `pg_mail_parse_limits()`: `max_bytes` 25 MB (larger: headers only, `too_large`), `max_depth` 10 (`too_deep`), `max_parts` 200, the container counted (`too_many_parts`), `max_header_bytes` 256 KB (`header_too_large`), `max_headers` 500 (`too_many_headers`). Each overridable in `$options`.
- Base64 with padding inside the body (a mailer that encoded each line on its own) is decoded piece by piece; joined, every byte after the first `=` was shifted (#12522).
- Other codes: `no_boundary` and a multipart without any boundary line (body kept as text), `no_closing_boundary` (parts up to the end kept), `bad_base64`. Broken input never raises a warning or an error.
