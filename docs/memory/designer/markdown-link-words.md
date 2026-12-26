---
name: markdown-link-words
description: Which words a link or a picture of the Markdown component may hold: paired square brackets, an inner link wins; the one-pass reader, its cost on a hostile line, long addresses
module: markdown
---

## Which words may a link or a picture have?
- Anything but a line end; square brackets inside must pair up, to any depth: `[New_Image[1].mp4](https://…)` is a link (issue #21750). An escaped bracket is not counted.
- An inner link wins, as in CommonMark: words that hold a `](address)` of their own are not a link's words. Older texts keep their look: an unpaired `[` before a link still belongs to its words (`[a [b](/x)` links `a [b`).

## How are they found?
- `pg_markdown_bracketed()` and its twin `bracketed()` (`assets/js/pg_markdown.js`) go over the brackets once, with a stack; only the address after a `]` is a pattern, tried at its place. The time grows with the text's length, whatever it holds.
- The pattern before it answered null for an address of about 10,000 characters (8,000 still passed; the JIT stack), and the whole paragraph was drawn empty; now such an address is a link, and a pattern that gives up leaves the text as written.

## Where else is the same form read?
- In the Workspace, by patterns of its own with a limit on every length: `workspace/workspace-link-words.md`. They share `pg_markdown_words_nested()` (`includes/fn/markdown.php`).

## What pins it?
- `tests/markdown_link_words_test.php`: one table of cases through both writers, unsafe addresses, tags in the words, hostile lines with a time limit and with the JIT off.

Related: docs/memory/designer/markdown-component.md
