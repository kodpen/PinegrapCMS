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
- `tpl-large-wrap` first: it puts the text under its icon or picture. `tpl-large-fit` alone in a column narrower than about 12rem (an icon and a heading in a `col-lg-3`) fits the window but breaks the words letter by letter: look at the picture, not only at the number.
- A rule of the template's own for a narrow window is `@media (max-width:14.99rem)` (360 px at 24 px text) or `19.99rem` (480 px): at 16 px both lie under 320 px, so nothing moves. Launch (`plx-column-buy`), Gym (`pgy-focus`) and Car Rental (`pcr-quote`) have one, each on a class of its own: a template's CSS never names a block class (`pg-…`).
- A sentence with a price in it, whose own class says `white-space:nowrap`, takes `text-nowrap` too: the shared rule then lets it wrap.
- A block rule is not changed for this (it needs a row in `block-rule-fixes.md` and an upgrade step): law's matters list has its own `plw-matter` rule, which keeps the columns stacked until the window is 48rem wide.

## How is it measured?
- Pages drawn by `pg_design_template_preview_html()` from the command line (no database needed, `ECOMMERCE` defined), scripts stripped, in Chromium with `--blink-settings=defaultFontSize=24`; `scrollWidth` against `clientWidth`. The same pages at 16 px before and after: the rectangle of every element is compared (take `loading="lazy"` out first: a picture not loaded yet moves a page by itself).
- `tests/design_template_large_text_test.php`: the rules in every template, no band at 16 px, every row's gutter against its container.

## What is left?
- From 390 px on every page the preview can draw stays in the window, and at 320 px every home page (#18397).
- At 320 px and 24 px text some inner pages still run over, up to 58 px: the place cards beside a map (`pg-map-card`, every template with a map), a button or badge that may not wrap (News Subscribe, Podcast Sponsor, Music Press, Bike Shop Shop, Library Catalogue), pills (Cafe Menu), an icon beside a long word (Playground, Clinic Patient Guide, Library branches, App Studio Press), hours (Veterinary Emergency, Contact), City Hall Mayor and Service Points.
- Pages behind a sign-in and record pages with a site's own long words are not drawn by the preview and were not measured.

Related: docs/memory/designer/design-template-nav-large-text.md, docs/memory/designer/design-template-fit.md, docs/memory/designer/design-template-page-fit.md
