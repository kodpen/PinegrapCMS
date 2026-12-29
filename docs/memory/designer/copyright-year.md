---
name: copyright-year
description: The living year of a copyright line (#22734): the marked year data-pg-year in a content text, who writes it, where it is renewed, what a typed year does, which years stay digits.
module: page_facts
---

## How does a copyright line print the year of the day it is read?
- The text holds the year as an inline element: `© <span data-pg-year="2026">2026</span> Site`. It lives while its own words still hold the year the attribute names; words that do not are what a person typed and stay as they are. A year typed before it inside the element (`2019–2026`) stays too: only the last one is renewed.
- `pg_year_live()` (`includes/fn/page_facts.php`) writes the current year of the site's zone (`date('Y')`, set by `init.php`). `_render_tree_node()` calls it for a content text and keeps the mark, so the stored body, a widget, a shared component and every preview hold a real year. The page pass (`pg_page_facts_apply()`) renews the stored body on each request and takes the mark off, so the page prints plain digits. A page without the mark costs one `strpos()`.
- Digits, not a `{pg-rv:…}` token: a reader of the stored text that does not know the mark (search, API, a translator, an export) shows a year, never a token's name; and the line stays editable on the canvas, which a text binding would close.

## Who writes the mark?
- `_pg_tpl_fill()` through `pg_year_mark()`: `{{year}}` right after © (`© {{year}}`, `© 2019–{{year}}`) in the text of a heading, link, paragraph, span or text content node. That covers templates, the site kit and the widget gallery. The sketch builder's footer writes it in the browser (`siteFooter()`).
- Every other `{{year}}` is digits of the day: "last reviewed in", an attribute, a setting, a semantic node's text (it is printed escaped).
- A template made from a design keeps a mark as it stands and turns a plain current year after © into `{{year}}`.

## What must let the mark through?
- The two inline cleaners (`pg_design_ai_clean_inline()`, `pg_tr_inline_attrs()`): without it an assistant's edit or a translation would freeze the year. The editor's twin is `_sdYearLive()`.

## What does a reader of the stored text do?
- It reads through `pg_year_live()`: the API's and the assistant's view of a page, the assistant's word list, the designer's tree search. One that puts a space for every tag passes `false` (the mark goes first), else `© 2019–2026` is read as `© 2019– 2026`; the tree's label (`_sdTextWords()`) does the same.
- Find and replace in the designer works piece by piece between tags, as with bold words: "© 2026" is not found as one piece, "2026" is.
- An assistant's `replace_text` after New Year that names the new year does not find it: the stored digits are the year of the day the line was saved.

## Is a kept page a year behind?
- No: a kept copy and `s-maxage` end at the site's midnight ([[page-file-cache]]).

## Which lines are not renewed?
- Pages saved before it, digits a person typed, an e-mail campaign's stored body (the year of the day it was made).

Related: docs/memory/designer/design-templates-file-format.md, docs/memory/designer/design-templates-from-design.md, docs/memory/designer/sketch-builder.md, docs/memory/designer/page-record-values.md
