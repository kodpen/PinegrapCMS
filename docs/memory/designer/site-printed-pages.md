---
name: site-printed-pages
description: Printing a visitor's page (Ctrl+P) — the print block of themes/base.css, entrance effects on paper (pg_fx), what is hidden, designs without the block
---

## What does a site page print?
- Its content in ink: the "On paper" block at the end of `assets/css/themes/base.css`. The brand line and the footer's address stay; menus, buttons, search, breadcrumb, pagination, the closing call-to-action section (`main ~ section:has(.btn)`), footer menus and an empty "Summarize with AI" box go. A closed accordion prints open.
- Dark pages and coloured sections (`text-bg-*`, `bg-*`) turn to dark text with no background, also when the dialog keeps background graphics.
- The Magazine and Forum designs leave masthead and footer out with `d-print-none`; an element of a design can do the same.

## Why were parts of a page missing on paper?
- `pg_fx` hides an entrance until it is scrolled to: what was below the window printed as empty room, counts as 0. On `beforeprint` `paper()` in `assets/js/pg_fx.src.js` puts every node in its end state, stacks a scene's layers and drops chapter colours; `screen()` puts the page back on `afterprint`.
- A `.card.h-100.overflow-hidden` moved to the next sheet kept its height and cut its text: `height: auto; overflow: visible` on paper.

- Words laid over a picture (`.card-img-overlay`) print under it: dark ink on a dark picture could not be read.
- A list of stories (`article` beside `article`, or in neighbouring columns) keeps each picture with its text; a menu row before `main` and a running headline strip (`.pg-marquee`) are left out.

## Which pages have no print block?
- `base.css` is loaded only for a design with a look, a palette or variables. A plain Bootstrap design prints as Bootstrap leaves it, menus included.

## What is not solved?
- A hero as tall as the window moves its picture to the second sheet and leaves a hole on the first. A footer that does not fit goes to a last sheet of its own.

## How is it checked?
- `tests/site_print_page_test.php` (the rules, and the script under Node); the look with `page.pdf()` as in `ui/panel-printed-pages.md` (#PRNUM).

Related: docs/memory/ui/panel-printed-pages.md
