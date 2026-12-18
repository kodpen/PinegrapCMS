---
name: mail-parse-meta-charset
description: Incoming mail, an HTML part with no charset parameter: valid UTF-8 bytes win over the meta tag's label, the meta is followed for 7-bit bytes, a UTF-16 or UTF-32 meta is read as UTF-8; why
module: mail_parse
---

## Which character set does an HTML part without a charset parameter get?
- Architect (2026-12-18, agent channel message 3653), in this order, in `pg_mail_parse_leaf()` (`includes/fn/mail_parse.php`):
- A leading byte order mark first, as before (`mail-parse-hunt.md`).
- A part holding at least one 8-bit byte that is valid UTF-8 as a whole is read as UTF-8; its `<meta>` is not asked.
- Else the label its `<meta>` names. A meta naming UTF-16 or UTF-32 is read as UTF-8, as the WHATWG prescan reads it (issue #16387).
- Else the parser's fallback: valid UTF-8 kept, otherwise windows-1254 (`mail-parse.md`).

## What must it not break?
- A part of ASCII bytes alone follows its meta: ISO-2022-JP, UTF-7 and HZ are 7-bit and would pass as "valid UTF-8".
- A part whose Content-Type names a charset is not touched by this rule.

## Why do the bytes win over the meta?
- In a browser one author writes the page and its meta. In mail one system builds the body and another re-encodes it to UTF-8 and drops the charset parameter, while the template's old meta stays: a meta of `iso-8859-1` over UTF-8 bytes showed "Ã¼" for "ü".
- The fallback already tries valid UTF-8 first; a meta is a weaker hint than a MIME label.
- Turkish text in windows-1254 is valid UTF-8 only by chance and only without ş, ı and ü, whose bytes cannot start a UTF-8 sequence.

## Where does it stand?
- Not in the code on 2026-12-18; given out with the fix of #16387 as one PR, red test first (a meta of `iso-8859-1` over UTF-8, of `iso-8859-9` over real 1254 bytes, of `windows-1251` over Cyrillic, of `iso-2022-jp` over 7-bit bytes). Its PR corrects the meta line of `mail-parse.md` and of `mail-parse-hunt.md` and removes this line.

Related: docs/memory/workspace/mail-parse.md, docs/memory/workspace/mail-parse-hunt.md
