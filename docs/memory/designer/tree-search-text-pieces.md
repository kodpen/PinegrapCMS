---
name: tree-search-text-pieces
description: How Find & Replace and site search read one designer text in pieces: inline words and worded attributes, entities as shown, a sentence around its places (PR #16221)
module: tree_search
---

## Which pieces of a text does Find & Replace read?
- `pg_tree_search_runs($value, $format)`; `pg_tree_search_texts()` gives each text its `format` and `runs`, and `find_replace_item_texts()` lists and counts one row per piece. The format comes from `pg_tree_search_node_formats()`.
- An inline HTML text (`inline`: heading, paragraph, span, link, text content): the words between its tags with entities resolved ("R&amp;D" is read "R&D"), then the values of the worded attributes its tags carry (`pg_tr_worded_attrs()`: title, alt, placeholder, aria-label…). Never a tag name, a class, a style or an address.
- A sentence with values (`sentence`: a semantic text with `_sentence`): the words around each `{var:N}`, the place where the N-th child is drawn (`pg_sentence_layout()`).
- Any other text (`text`: card, hero, button, Markdown, a semantic text): whole, as typed.

## How is a piece replaced?
- `pg_tree_search_replace_runs()`: the worded attributes first (`pg_tr_html_attrs_map()`, the new value written escaped in double quotes), then each word piece. A changed word piece is written back escaped with `htmlspecialchars()` (ENT_NOQUOTES), a no-break space as `&nbsp;`: a replacement holding `<i>` is shown as those characters, not as markup. Unchanged pieces keep their bytes.
- A match across a tag or a `{var:N}` ("bold text" over `<b>bold</b> text`) is not found, so it is not replaced either.

## Why?
- Before PR #16221 the inline HTML was read whole: Find counted the term inside tags and Replace rewrote them (replacing "strong" changed `<strong>`, a class or an inline link's address holding the term changed too), an entity hid a word the page shows, and replacing "1" or "var" moved or dropped a sentence's child.

## What does site search read?
- `pg_tree_search_plain_text()`: an inline text with its markup removed and entities decoded; a plain text as typed (it is drawn escaped, so "Use <table>" shows the tag as words); a sentence without its `{var:N}`.

## Which LIKE pre-selects?
- Find & Replace: `pg_tree_search_like_safe()` is false for a term with `"`, `\`, a control character, `& < >` or a no-break space (escaped in JSON or stored as an entity): every tree is read and the PHP count decides.
- The Search Results widget: `pg_tree_search_like_terms()` gives the term as typed and, when it holds `& < >`, as an inline text stores it; the tree matches either.

Related: docs/memory/designer/tree-search.md, docs/memory/designer/markdown-tree-search-hunt.md
