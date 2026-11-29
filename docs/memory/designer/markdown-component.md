---
name: markdown-component
description: The Markdown palette component (DO26): the reader pg_markdown_html() and its twin PGMarkdown, what it draws, the safe addresses, the part 'markdown', where the text is edited and translated
module: markdown
---

## What is the Markdown component?
- A Bootstrap palette item "Markdown" (`COMPONENTS.markdown`, componentType `markdown`, icon `bi-markdown`); its one prop `markdown` holds the text, edited in a 12-line box under Options. A new one lands with a sample text.
- On the site `_render_component_html()` draws it with `pg_markdown_component_html()` (`includes/fn/markdown.php`): a `<div>` with the class, inline style and attributes, the drawn text inside, the whole after the indent (a code block keeps its lines). An empty text is `<div></div>`.
- Its text is translatable: `pg_tr_node_fields()` lists `markdown` as plain text, so a translator gets the Markdown source.

## Which reader draws it?
- `pg_markdown_html($text)` on the site and `window.PGMarkdown.html(text)` (`assets/js/pg_markdown.js`) in the browser, the same rules line for line. `tests/markdown_test.php` runs the twin in Node on 31 texts (hostile ones included) and asserts the same markup; a rule changes in both files.
- Element notes (`props._notes`) do not use it: they stay escaped plain text in the Notes tab and the note window, under the hint "Markdown is supported".
- The canvas loads the twin as the part `markdown` (`includes/designer_parts/markdown.php`, `always`) the first time a Markdown element is drawn; until it has run the element is an empty div, then the canvas redraws (`_sdMarkdownMarkup()`).

## What does it draw?
- Blocks: `#` to `######` headings, paragraphs (two spaces or a backslash at a line's end break it; an escaped backslash `\\` does not), `-`/`*`/`+` and `1.` lists (nested by indenting, a first number kept as `start`; a code block inside an item keeps its blank lines), `>` quotes (`blockquote.blockquote`), ``` and `~~~` code (`language-x` class from the info word), rules, tables.
- A table is a header row with a pipe, a row of dashes with as many cells (`:` for alignment: `text-start`, `text-center`, `text-end`), then rows up to a blank line; drawn as `div.table-responsive > table.table`, `th scope="col"`, a short row filled with empty cells, `\|` a pipe inside a cell.
- Inline: `**`/`__` bold, `*`/`_` italic (an underscore inside a word stays), `~~` struck, `` `code` ``, `[words](address "title")`, `![alt](address "title")` as `img.img-fluid` with `loading="lazy"`, `<https://…>` and `<mailto:…>`, backslash escapes. Lists are tight: an item never holds `<p>`.
- Code spans and escapes are read in one pass from the left: `` \` `` opens no code, a backslash inside code stays. An escape inside an address belongs to it (`foo\_bar`, `\(`), and the address is checked after the escape is undone.

## How is it kept safe?
- Every piece of the author's text is escaped (`& < > " '`) before marks are added; code, escapes, links and pictures are put aside as `\x01n\x02` first. Control characters `\x00`-`\x08`, `\x0B`, `\x0C`, `\x0E`-`\x1F`, `\x7F` are dropped on the way in.
- `pg_markdown_safe_url()` / `PGMarkdown.safeUrl()`: spaces and control characters inside an address go first (`java\tscript:`), then a scheme must be http, https, mailto or tel for a link, http or https for a picture; no scheme (a page or `#anchor`) passes; a colon before the first `/ ? #` naming no scheme is refused. A refused link keeps its words, a refused picture its alt text.
- An entity in an address stays text (`&amp;#106;avascript:`), which the browser reads as a page name.

## What was measured?
- PR #11797: the reader is its own PHP and JS file; `style_designer.src.js` grew by 43 lines, `style_designer.min.js` by 1,398 bytes; the part bundle `style_designer_markdown.min.js` (7,150 bytes) is fetched only when a Markdown element is drawn.
- PR #12475 (bug hunt, 2026-11-29) fixed four rules above in both readers: the escaped tick, an escape in an address, blank lines of a code block in a list, the escaped backslash at a line's end.
