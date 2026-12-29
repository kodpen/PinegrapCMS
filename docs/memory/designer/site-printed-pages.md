---
name: site-printed-pages
description: Printing a visitor's page (Ctrl+P) — the print block of themes/base.css, site_print.css for designs without it, entrance effects on paper (pg_fx), what is hidden
---

## What does a site page print?
- Its content in ink: the "On paper" block at the end of `assets/css/themes/base.css`. The brand line and the footer's address stay; menus, buttons, search, breadcrumb, pagination, the closing call-to-action section (`main ~ section:has(.btn)`), footer menus and an empty "Summarize with AI" box go. A closed accordion prints open.
- Dark pages and coloured sections (`text-bg-*`, `bg-*`) turn to dark text with no background, also when the dialog keeps background graphics.
- The Magazine and Forum designs leave masthead and footer out with `d-print-none`; an element of a design can do the same.
- An event of the classic calendar's list prints though a design draws it as a `.btn` (`.software_calendar .upcoming a.btn`, in both stylesheets, #23281). Before, the starter's calendar printed the days with no event under them.

## Why were parts of a page missing on paper?
- `pg_fx` hides an entrance until it is scrolled to: what was below the window printed as empty room, counts as 0. On `beforeprint` `paper()` in `assets/js/pg_fx.src.js` puts every node in its end state, stacks a scene's layers and drops chapter colours; `screen()` puts the page back on `afterprint`.
- A `.card.h-100.overflow-hidden` moved to the next sheet kept its height and cut its text: `height: auto; overflow: visible` on paper.

- Words laid over a picture (`.card-img-overlay`) print under it: dark ink on a dark picture could not be read.
- A list of stories (`article` beside `article`, or in neighbouring columns) keeps each picture with its text; a menu row before `main` and a running headline strip (`.pg-marquee`) are left out.

## Why does the opening print in two columns?
- Paper is narrower than the `lg` step, so the first section's words and picture stood one under the other and the picture went to the second sheet alone (Theatre home, #18157). The first section's row of exactly two `col-lg-*` with a picture keeps them side by side; a cap on the picture's height would have made round plates oval.
- A picture there with a `height` attribute and no height of its own gets `height: auto`.

## What prints a page whose design loads no `base.css`?
- `base.css` is loaded only for a design with a look or variables. Every other page (a classic page style, a plain Bootstrap design, a palette alone) links `assets/css/site_print.css` with `media="print"` (`pg_design_print_link()`), never in an e-mail.
- It hides the same things, plus the classic names (`.software_menu`, `.mobile-toggle`, the cart and sign-in regions), and takes back Bootstrap 3's `a[href]:after`, which printed "HOME (/)" (#18155).
- A dark page prints in ink there too: both stylesheets put the same light values on `[data-bs-theme="dark"]`, soft bands and a palette's words included, and the test holds them equal. Without them the light text printed pale grey, as the browser leaves the dark ground out (#18819).
- It is linked ahead of the site's theme, so a theme's own print rules win over what is not `!important`.

## What is not solved?
- A footer that does not fit goes to a last sheet of its own. A row of tall pictures under the opening (the Hotel home's gallery) still starts a new sheet.

## How is it checked?
- `tests/site_print_page_test.php` (the rules, and the script under Node) and `tests/older_page_regions_test.php` (`site_print.css`); the look with `page.pdf()` as in `ui/panel-printed-pages.md` (#18158).

Related: docs/memory/ui/panel-printed-pages.md
