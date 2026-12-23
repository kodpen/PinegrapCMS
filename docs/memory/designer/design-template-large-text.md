---
name: design-template-large-text
description: Template sections at a large browser text size (24 px): the shared rules pg_design_template_large_text_css(), the classes tpl-large-wrap and tpl-large-fit, how it is measured, what is left
module: designer
---

## Why did sections run off the window?
- Columns open at px breakpoints, while gutters, pictures and words are in rem. At 24 px text 94 of the 114 home pages (57 templates, Turkish and English) scrolled sideways at 390, 768, 992, 1,200 or 1,440 px (#18142, PR #18387).
- Nearly all by 2 px at 992 px: half a `g-lg-5` gutter is 36 px, the container leaves 34. The rest: rows whose items may not shrink, prices kept on one line, long words in a narrow column.

## What do all templates share?
- `pg_design_template_user_styles()` ends every template's User Styles with `pg_design_template_large_text_css()`. hello has no rules of its own and calls it with an empty list.
- The `g-lg-5` / `gx-lg-5` gutter is `min(3rem,48px)` from 992 to 1,199 px.
- At a large text size only: a long word breaks (`body`, and the text of a flex paragraph), a `.badge` and `.text-nowrap` may take a second line; `.nav-link` may not, its row wraps.
- `tpl-large-wrap` on a flex row lets its items go under each other; `tpl-large-fit` on an item lets it get narrower than its content (a picture, a port's name). Not `pg-`: that prefix belongs to palette block rules.

## Why does nothing move at 16 px?
- The rules sit in media bands from a px width to just under its rem width at 16 px, as in `design-template-nav-large-text.md`; the bands are close enough to cover every window from 18 px text on.

## What does a new template do?
- Nothing for the shared rules. A flex row with a price, a badge or a picture at its end takes one of the two classes.
- A sentence with a price in it, whose own class says `white-space:nowrap`, takes `text-nowrap` too: the shared rule then lets it wrap.
- A block rule is not changed for this (it needs a row in `block-rule-fixes.md` and an upgrade step): law's matters list has its own `plw-matter` rule, which keeps the columns stacked until the window is 48rem wide.

## How is it measured?
- Pages drawn by `pg_design_template_preview_html()` from the command line (no database needed, `ECOMMERCE` defined), scripts stripped, in Chromium with `--blink-settings=defaultFontSize=24`; `scrollWidth` against `clientWidth`. The same pages at 16 px before and after: the rectangle of every element is compared.
- `tests/design_template_large_text_test.php`: the rules in every template, no band at 16 px, every row's gutter against its container.

## What is left?
- Other page kinds: 23 pages at 390 or 992 px (#18397).
- At 320 px and 24 px text some home rows still run over (zoo 68 px, charity 51, carrental 38, planetarium and gym 24).

Related: docs/memory/designer/design-template-nav-large-text.md, docs/memory/designer/design-template-fit.md, docs/memory/designer/design-template-page-fit.md
