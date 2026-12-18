---
name: markdown-component
description: The Markdown palette component (DO26): the reader pg_markdown_html() and its twin PGMarkdown, what it draws, the safe addresses, the part 'markdown', where the text is edited and translated
module: markdown
---

## What is the Markdown component?
- A Bootstrap palette item "Markdown" (`COMPONENTS.markdown`, componentType `markdown`); its one prop `markdown` holds the text, edited in a 12-line box under Options. New ones get a sample text.
- On the site `_render_component_html()` draws it with `pg_markdown_component_html()` (`includes/fn/markdown.php`): a `<div>` with the class, inline style and attributes, the drawn text inside, after the indent (code keeps its lines). An empty text: `<div></div>`.
- Its text is translatable: `pg_tr_node_fields()` lists `markdown` as plain text, so translators get the Markdown source.

## Which reader draws it?
- `pg_markdown_html($text)` on the site and `window.PGMarkdown.html(text)` (`assets/js/pg_markdown.js`) in the browser, the same rules line for line. `tests/markdown_test.php` runs the twin in Node on every sample and asserts the same markup; a rule changes in both.
- Element notes (`props._notes`) stay escaped plain text.
- The canvas loads the twin as the part `markdown` (`includes/designer_parts/markdown.php`, `always`) when a Markdown element is first drawn; until then it is an empty div (`_sdMarkdownMarkup()`).

## What does it draw?
- Blocks: `#` to `######` headings, paragraphs (two spaces or a backslash at a line's end break it; an escaped backslash `\\` does not), lists (below), `>` quotes (`blockquote.blockquote`; a line without `>` after a quoted paragraph goes on with it), ``` and `~~~` code (`language-x` class from the info word), rules, tables.
- Lists: `-`/`*`/`+` and `1.`, nested by indenting, a first number kept as `start`; an item's first line may open a heading, quote, code or list; a code block inside an item keeps its blank lines; a rule such as `* * *` ends the list.
- A table: a header row with a pipe, a row of dashes with as many cells (`:` aligns: `text-start`, `text-center`, `text-end`), rows up to a blank line; drawn as `div.table-responsive > table.table`, `th scope="col"`, a short row filled with empty cells, `\|` a pipe inside a cell.
- Inline: `**`/`__` bold, `*`/`_` italic (an underscore between letters or digits of any language stays), `~~` struck (a mark may span the lines of its paragraph), `` `code` ``, `[words](address "title")`, `![alt](address "title")` as `img.img-fluid` with `loading="lazy"`, `<https://…>` and `<mailto:…>`, backslash escapes. Lists are tight: an item never holds `<p>`.
- A mark ends at its first closing mark (`**1** and **2**` is two); crossing marks are closed and opened again (`pg_markdown_nest()`).
- Code spans and escapes are read in one pass from the left: `` \` `` opens no code, a backslash inside code stays. An escape inside an address belongs to it (`foo\_bar`, `\(`), and the address is checked after the escape is undone.

## How is it kept safe?
- All the author's text is escaped (`& < > " '`) before marks are added; code, escapes, links and pictures are put aside as `\x01n\x02` first. Control characters `\x00`-`\x08`, `\x0B`, `\x0C`, `\x0E`-`\x1F`, `\x7F` are dropped on the way in.
- `pg_markdown_safe_url()` / `PGMarkdown.safeUrl()`: spaces and control characters inside an address go first (`java\tscript:`), so do `< >` around it; then a scheme must be http, https, mailto or tel for a link, http or https for a picture; no scheme (a page or `#anchor`) passes; a colon before the first `/ ? #` naming no scheme is refused. A refused link keeps its words, a picture its alt text.
- An entity in an address stays text (`&amp;#106;avascript:`): a page name to the browser.

## What was measured?
- PR #11797: `style_designer.min.js` +1,398 bytes; the part bundle `style_designer_markdown.min.js` (7,150 bytes) is fetched only when a Markdown element is drawn.
- Bug hunts fixed rules above: PR #12475 four, PR #14311 six, PR #16221 two (`markdown-tree-search-hunt.md`).
