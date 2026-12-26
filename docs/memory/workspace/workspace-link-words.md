---
name: workspace-link-words
description: Which words a [words](address) link of a Workspace text may hold: paired square brackets such as [New_Image[1].mp4](…); every place that reads the form, server and browser
---

## Which words may [words](address) hold?
- Up to 300 characters without a `]`, or words whose square brackets pair up, five pairs, each holding up to four more: `[New_Image[1].mp4](https://…)`. The assistant's answer showed such a link as raw text (issue #21750); `ws_format_text()` draws those answers.
- The second shape is `pg_markdown_words_nested()` (`includes/fn/markdown.php`). Every length in it is bounded, so a hostile line costs little. It must stay small: PCRE refuses a pattern over 64 KB, and the address of `ws_format_text()` alone takes about 58; nine pairs of nine did not compile there.
- An inner `]` followed by `(` ends the shape: a link inside the words stays the link it was.

## Which places read the form?
- Server: `ws_format_text()`, `ws_plain_text()` (the push line, the e-mail's text, the API's `text`), `ws_note_media_line()`, `pg_note_docx_runs()` (Word export), `ws_talk_screen_links_check()` (an answer's links to screens), `ws_calc_inline()`, `ws_wtable_import_note_cell()`, `ws_note_import_inline()` and `ws_note_import_relink()`.
- Browser: `inlineNodes()`, `mediaLine()` and the media card in `workspace_editor.js`, `words()` in `designer_ai.js`, the picture line of `pg_document_reader.js`.
- The way back: `serializeNode()` in `workspace_editor.js` keeps the brackets of a link's words where the box reads them back (`New_Image[1].mp4`), and drops them otherwise; before, a saved text lost them.
- The guest page draws no such link, only the address.
- A new place that reads the form takes the same shape.

## What pins it?
- `tests/workspace_link_words_test.php`: one table through the server and the writing box.

Related: docs/memory/workspace/workspace-text-links.md, docs/memory/designer/markdown-link-words.md
