---
name: markdown-tree-search-hunt
description: Bug hunt of the designer Markdown reader and its twin, and of the search over designer trees (2026-12-18, PR #16221): seven faults fixed, what read clean, what was left
module: markdown
---

## What was the area?
- `includes/fn/markdown.php` with its browser twin `assets/js/pg_markdown.js`, and `includes/fn/tree_search.php` with its callers: Find & Replace (`find_and_replace.php`), the classic Search Results page and the Search Results widget (`_pg_sw_search_collect_one()`).

## What did it fix? (PR #16221)
- Markdown: crossing marks (`~~a *b~~ c*`) drew crossed tags; now closed and opened again (`markdown-component.md`).
- Markdown: `**1** and **2**` drew one bold run from the first mark to the last (any one-character mark); the PHP and JS twins also differed when that character was an emoji.
- Find & Replace: a term inside an inline text's tags was counted and replaced (`<strong>`, a class, an inline link's address).
- Find & Replace: a word an inline text stores with an entity ("R&amp;D") was not found.
- Find & Replace: a sentence's `{var:N}` child place was replaced as words.
- Site search: a plain text (card, Markdown) had what looked like a tag taken out and its entities decoded, though the page shows them as typed.
- Search Results widget: a page whose text holds `&` was not pre-selected.
- The rules now: `tree-search-text-pieces.md`.

## What was left, and why?
- A visual design's own tree was read by no Find & Replace scope: issue #16227, fixed by PR #16248 (Visual Designs scope, `tree-search.md`).
- Markdown: a long paragraph full of unclosed marks (`*a ` 20,000 times) takes seconds to draw (the marks' patterns are quadratic); only an editor can write it, and the body is drawn when the page is saved.
- Markdown: a list item's second paragraph after a blank line joins the first ("lists are tight"); setext headings (`Title` over `===`) and double-tick code spans are not read. Not faults of the rules in `markdown-component.md`.
- `pg_tr_field_set()` writes every attribute of a repeated name; translation owns it.

## What was read clean?
- Markdown: 18,000 generated texts drawn by both twins gave the same markup, only known tags and attributes, no address with a scheme other than http, https, mailto or tel, and (after the fixes) nested tags. Escapes and code inside addresses, angle-bracket addresses, titles, pictures in links, tables with escaped pipes, deep nesting.
- Tree search: bound props and `_cond:` operands left out, `shared_ref` read from its row, system widgets left out, the page lock, the JSON pre-selection of Find, `pg_tree_search_shared_ref_sql()`.

## How was it checked?
- Unit tests, each red before its fix: `tests/markdown_test.php`, `tests/tree_search_test.php`. No browser run: no screen changed.

Related: docs/memory/designer/markdown-component.md, docs/memory/designer/tree-search.md, docs/memory/designer/tree-search-text-pieces.md
