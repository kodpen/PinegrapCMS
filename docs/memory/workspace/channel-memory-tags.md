---
name: channel-memory-tags
description: Which characters a memory record's tag may hold (Hindi, Thai, Arabic marks, the Japanese long mark), how a composed and a decomposed tag compare, what the refusal says (#22489)
---

## Which characters may a memory tag hold?
- One rule, `ws_memory_tag_allowed()` (`includes/workspace/channel_memory.php`), asked by `ws_memory_entry_fault()`, so by the Memory tab, `/memory`, the API, MCP and an assistant's `remember`. No JavaScript and no route checks a tag by a rule of its own.
- Letters, digits of any script, dots, dashes, underscores; combining marks (Hindi vowel signs, Thai tone marks, Arabic short vowels) after the first character; letters such as the Japanese long mark `ー`. Before #22489 marks and the long mark were refused and the whole record with them.
- The joiners U+200C and U+200D only where a script writes with them: after a mark and before a letter without case (Sinhala, Hindi), and U+200C between two Arabic letters (Persian).
- Refused: spaces, control and direction characters, `%`, `<`, `&`, `/`, `?`, `#` inside, emoji, and marks nobody sees (variation selectors, U+034F). `_` was always allowed; the search escapes it (`pg_list_like_pattern()`).

## Is a tag typed composed the same as one typed decomposed?
- `ws_memory_tag()` composes (NFC) a tag that holds a combining mark, when the intl extension is there: `türkçe` typed either way is one tag. A dotted I is `i` in every form, with or without intl.
- Without intl the decomposed tag is kept as typed. The lists' `tag=` still finds both, since `utf8mb4_unicode_ci` compares them equal; a flow box's memory by tag compares exactly and sees two tags.
- Only a tag with a combining mark is composed: none could be stored before, so no stored tag changes form and each is found as before. Composing all of them would lose some: `FIND_IN_SET` finds neither decomposed Korean by its composed form nor U+0958 by its letter and mark (MariaDB 10.11, 2026-12-28). Decomposed Korean letters are no marks, so they stay as typed, a tag of their own.
- That collation leaves accents and Thai tone marks aside: `tag=สี` lists `สี่` too, as `e` lists `é`.

## What does the refusal say?
- It names the tag, cut at the longest length, a character nobody sees written as its code (`[U+200F]`): `ws_memory_tag_shown()`.

Related: docs/memory/workspace/channel-memory.md, docs/memory/workspace/channel-memory-search.md
