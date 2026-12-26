---
name: node-text-and-whitespace
description: Designer node props.text: innerHTML (content nodes) vs plain text (semantic nodes); whitespace-sensitive tags pre/textarea/code and inline text runs in generateHTML() and _render_tree_node().
---

## How is `props.text` written for each node kind?
| Node | How `props.text` is printed |
|---|---|
| `content` (paragraph/heading) | innerHTML — the writing side does `esc()` |
| `semantic` | text node on the canvas, `esc()` in `generateHTML()` — written raw |
- Mixing them is silent in both directions: one applies tags, the other prints `&lt;div&gt;` to the visitor.
- Reading it as words follows the same split: `_pg_cf_node_text()` strips and decodes a content node's text and leaves a semantic node's alone (#18119, `tests/custom_form_node_text_test.php`).
- The HTML importer (`pg_di_node()`) escapes `<` and `>` in the words it puts beside an element, as the parser has decoded them; until #18008 `&lt;b&gt;` in an imported text became an element.
- A content editor's Text field shows a content text without elements as its characters ("Q&A", not "Q&amp;A") and writes them back as markup, so a typed `<b>` prints as typed; a text holding elements stays code (`_sdTextIsWords()`, `_sdWordsAsMarkup()`, #21685).
- `esc()` writes `& < >` and the double quote as entities, as `h()` does on the server (`_render_tree_node()`), so one helper serves text and double-quoted attribute values alike; a `"` in an id, a link or a custom attribute no longer ends the attribute. The apostrophe stays raw.

## Why is whitespace inside `<pre>` / `<textarea>` / `<code>` content?
- `generateHTML()` (through `_sdEmitNode()`) and the page's own writer `_render_tree_node()` put indentation + a newline around block elements. In these three tags that whitespace is what the visitor sees, so they are written on a single line with nothing added inside.
- A new whitespace-sensitive tag must be added to `_semWsTags` and `$ws_tags` (the PHP twin).

## When are inline neighbours written on one line?
- Whitespace between two inline elements is a space on the page. An import splits `<li><strong>Order</strong>: Order Number</li>` into a `strong` element and a `span`; on lines of their own the page showed "Order : Order Number" (#14176).
- Two inline neighbours are joined, with nothing between them, only where no space is lost: the second's visible text starts with a space or closing punctuation (`. , : ; ! ? ) ] } %` …), or the first's ends with a space or an opening bracket or quote (`( [ {` “ ‘ « „) (`_pg_inline_joins()` / `_sdInlineJoins()`).
- Before #16633 an opening bracket kept the line break, so the Accessibility statement's Known limitations rows (" (" span, then the criterion span) read "( 2.4.2 Page Titled, A)". A space typed after the bracket is kept as typed.
- An import keeps the source's spaces in its text runs, so it reads as written.
- Otherwise the line break stays: built trees draw the space between two words with it ("Express <24h>" and "(₺60,00)" in the checkout's recipients part, `checkout_blocks_test.php`). Joining every pair glued them.
- `_pg_render_children_runs()` / `_sdEmitKidsRuns()` apply it in semantic elements, containers, rows and columns. An inline element of inline parts is written from its tag to its closing tag with no edge whitespace, a break inside only where the rule asks (`<em><b>Sale</b><span>: with</span></em>`).
- Inline means `_pg_tree_node_is_phrasing()` / `_sdIsPhrasing()`: a semantic element of a tag in `_pg_phrasing_tags()` / `_sdPhrasingTags` holding only inline nodes, or a span, text, icon or childless link content element. A link around a card's blocks is not inline: its blocks keep their lines.
- The canvas draws the same spaces between inline neighbours and keeps a span's edge space (`canvas-inline-spaces.md`, #16660).
- A page saved before the fix gets it on its next save or on Rebuild Page HTML (`page-html-rebuild.md`). Tests: `tests/designer_inline_text_runs_test.php` (both twins, code view ranges).
