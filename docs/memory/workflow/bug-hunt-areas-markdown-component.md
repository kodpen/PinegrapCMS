---
name: bug-hunt-areas-markdown-component
description: Second bug hunt of the Markdown component's reader (2026-12-08): pg_markdown_html() and its twin PGMarkdown; the six rules it fixed in both, what read clean, what was left
module: markdown
---

## What was the area?
- `includes/fn/markdown.php` and its browser twin `assets/js/pg_markdown.js`, with `tests/markdown_test.php`; the component's wrappers (`pg_markdown_component_html()`, `_sdMarkdownMarkup()`) read only.
- The first hunt (PR #12475, 2026-11-29) is in `designer/markdown-component.md`.

## What did it fix? (PR #14311)
- An underscore inside a word with a non-English letter (`kullanıcı_adı_şifre`) drew italics: the word test knew only `A-Za-z0-9`. It is now any letter or digit (`\p{L}\p{N}`, `u` flag in the JS).
- A list item opening with `#`, `>`, a code fence or `- ` showed the marks as text, and a fence there lost its code. The first line may now open a block.
- `**`, `__`, `*`, `_`, `~~` did not close on the next line of the same paragraph; the stars showed. A mark may now span the paragraph's lines.
- A line without `>` after a quoted paragraph fell out of the quote. It goes on with it unless it starts a block or the quote ends in a heading, a code block or a blank line.
- `* * *` or `- - -` after a list (or a blank line under it) became a list item. A rule ends the list.
- `[words](<address>)` lost its link: the brackets made the address look unsafe. `pg_markdown_safe_url()` takes them off first.

## What was read clean?
- Escaping, the put-aside pieces and their numbers, the safe-address check (schemes, spaces and controls, entities), titles, pictures in links, tables and alignment, headings, fences and their close, the depth limit, control characters and broken UTF-8, the twin's equality on all 37 samples, speed (a 40 KB line draws in about a second).

## What is left as it is?
- Double-tick code spans (``` `` a`b `` ```), single-quoted or `( )` titles, `<HTTPS://…>` in capitals and a lazy line after a list in a quote are not read; a list starting at a number other than 1 interrupts a paragraph; code in a fence indented 1-3 spaces keeps that indent. Rare, and not drawn unsafely.

Related: docs/memory/designer/markdown-component.md, docs/memory/workflow/bug-hunt.md
