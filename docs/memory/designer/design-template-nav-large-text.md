---
name: design-template-nav-large-text
description: Template headers at a large browser text size (24 px): the open menu wraps by flex-lg-wrap / flex-xl-wrap or by pg_design_template_large_text_nav_css(); which template takes which
module: designer
---

## Why did the header's menu run off the window?
- The menu opens in one row from a px breakpoint (`navbar-expand-lg`, `-xl`), its links and gaps are in rem. At 24 px text and 1,280 px about half the templates scrolled sideways (store 22 px, bikeshop 336 px) (#18002).

## How does it wrap now?
- By class: the `ul.navbar-nav` carries `flex-<expand>-wrap` where the links fit in one row at 16 px. In bikeshop (992 to 1,199 px) and playground (768 to 1,199 px) it also ends an overflow at the usual size.
- By rule: bookshop, filmstudio, gym, hotel, launch, law, library, marina, market, museum, pharmacy, skiresort, social and store call `pg_design_template_large_text_nav_css('lg'|'xl')` as the first line of their own CSS. Their links break onto a second line inside the row at 16 px in Turkish or English, and the class would move them to a second row there.
- news has its own sections bar: its `nav` lost `flex-nowrap`.

## Why does the rule never hold at 16 px?
- A rem in a media query is the browser's own text size. Each band starts at a px width and ends 0.01rem under that width at 16 px (`(min-width:1200px) and (max-width:74.99rem)`), so no window matches at 16 px. Bands at 992, 1200, 1400, 1600 and 1920 px follow the container, which stops growing at 1,320 px.

## Which one does a new template take?
- The class; the rule only when a link breaks inside the row at 16 px in one of the languages. `tests/design_template_nav_large_text_test.php` asks for one of the two in every header.

## What about the sections under the header?
- They have shared rules of their own (`design-template-large-text.md`), which also ended the overflow of social's search box beside the menu (25 px at 1,200 px and 32 px text).

## How is it measured?
- `design_preview.php?template=<id>&page=home&still=1` in Chromium started with `--blink-settings=defaultFontSize=24`.

Related: docs/memory/designer/design-template-large-text.md, docs/memory/designer/design-template-fit.md, docs/memory/designer/design-template-page-fit.md
