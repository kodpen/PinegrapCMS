---
name: mail-parse-html-charset
description: How the incoming mail parser picks the charset of an HTML part whose Content-Type names none: BOM, valid UTF-8, meta tag, fallback (#16387)
module: mail_parse
---

## Which charset does an unlabelled HTML part get?
- Only for `text/html` whose Content-Type has no `charset` parameter, in `pg_mail_parse_leaf()` (`includes/fn/mail_parse.php`). A part whose Content-Type names a charset is read by that label alone; its meta is ignored.
- 1. A leading UTF-8 BOM: UTF-8, the mark dropped.
- 2. At least one 8-bit byte and the whole part valid UTF-8: UTF-8; the meta is not consulted.
- 3. Otherwise the charset its `<meta>` names (`pg_mail_html_meta_charset()`, first 4 KB, `charset=` or the http-equiv form). A meta naming UTF-8, UTF-16 or UTF-32 (with LE/BE) counts as no meta, as the WHATWG prescan reads UTF-16/32 as UTF-8.
- 4. None of these: the fallback of `pg_mail_charset_to_utf8()`: valid UTF-8 kept, else windows-1254.

## Why is valid UTF-8 tried before the meta?
- Architect (2026-12-18): in mail one system builds the body and another converts the bytes to UTF-8 and drops the charset, leaving the template's old meta; the parser's fallback already prefers valid UTF-8; a meta is a weaker hint than the MIME label.

## Why is an ASCII-only part not read as UTF-8 first?
- ISO-2022-JP, UTF-7 and HZ are 7-bit: every such part is "valid UTF-8", so step 2 needs an 8-bit byte or they would never be converted.

## What symptom did it fix?
- #16387: `<meta charset="utf-16">` over ASCII or UTF-8 bytes (pages exported from some Windows tools) was converted as UTF-16, and the Workspace mail card showed CJK-looking garbage. A Latin-1 meta over UTF-8 bytes also turned `ü` into `Ã¼`.
- Tests: `test_mail_parse_html_meta_after_valid_utf8()` in `tests/mail_parse_test.php`.
