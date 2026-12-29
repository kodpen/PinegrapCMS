---
name: panel-printed-pages
description: Ctrl+P or PDF of a panel screen or guest paper — print block of backend.src.css, lists as tables, light scheme while printing, page-break traps, how to look at a printed page
---

## What does a panel screen print?
- Its content alone: the print block at the end of `assets/css/backend.src.css` ("A panel screen on paper") hides the rail, the button bar, buttons, toolbars, the assistant and toasts, releases scroll boxes and keeps rows, charts and cards whole. A chosen filter chip (`.btn-check` with its box ticked) stays, so the paper says what was filtered.
- `assets/js/pg_print_light.js` (in `backend.min.js`) sets `data-bs-theme="light"` on `beforeprint` and puts the theme back on `afterprint`; it never writes the stored theme. Charts and tokens read the attribute. A CKEditor frame is made as tall as its text meanwhile, it printed only its visible part.
- The script also marks what CSS cannot know: every scrolling box (`data-pg-paper-open`) is opened whole, a card or row taller than about half a sheet (`data-pg-paper-tall`) may break. A box in a flex or grid parent moves whole to the next sheet and leaves the first one empty: its parents are `display: block` on paper.
- What a screen leaves out is said on paper with `.pg-paper-note` (hidden on screen). A list not wholly loaded: `ui/list-table-printed-count.md`.
- An open guided tour is left out by `pg_tour.css`'s own `@media print`.
- A new screen needs nothing. A new fixed bar or button outside `.btn` is added to the block's first rule.

## Why does the block undo the phone cards of a list?
- An A4 or Letter page is about 718 CSS px wide, under the 767.98 px step: every phone rule applies on paper, and Orders printed one card per row. The block makes the list table and `.wsf-flow-table` tables again; a new phone rule that turns a table into cards needs its undoing there.
- The cards' `overflow-wrap: anywhere` counts a cell as one letter wide: names and e-mails printed as columns of letters until the block set `break-word`.
- Chromium makes a wide page smaller only to about 1.6 times, then cuts: Products (16 columns) lost its last ones. A list of 12 columns or more prints in 11 px letters.

## Which page-break traps cost time?
- A `.card.h-100` moved to the next sheet keeps the height it had: with `overflow: hidden` its text was cut, without it the next cards were drawn over it (Bookings, a full day). On paper `height: auto`.
- Rows inside a flex box (`.row`, a report frame) count short beside a repeated `<thead>`: the next part is drawn over the last rows. On paper such a box is `display: block`.
- A button inside `<thead>` is left out of the repeated heading: `display: contents` on it.
- `tfoot` repeats on every sheet and reads as that sheet's total: `table-row-group`.
- Room under the last card (`.mb-12`, `mt-5`) makes an empty last sheet: `ui/printed-empty-last-sheet.md`.
- `position: fixed` is drawn again on every sheet.
- In `@layer custom` an `!important` beats the later utilities layer; an unlayered `!important` loses to it.

## The site's editing bar?
- `#software_toolbar`, the button box and the SEO panel are hidden in print from `pg_seo_page_toolbar()`'s style (`seo.php`), which every page with the bar carries.

## Guest papers?
- Tickets, the booking page and My Bookings load `backend.min.css` and `backend.min.js`: the same block and script serve them. `erp_quote.php` and `cart_quote.php` have their own block in `assets/css/cart_quote.css`: the empty signature box stays (signed by pen), buttons go.
- Share pages and the guest's conversation: the print block of `workspace_guest.css`.

## How is a printed page checked?
- Playwright `page.pdf({ preferCSSPageSize: true, printBackground: false, margin: 0.4in })` from a dark window as A4, upright and across; look at the pages as pictures. `printBackground: false` is the dialog's default. Build the bundles first, `git checkout` them after.
- `tests/panel_print_page_test.php` pins the rules and runs the script under Node.

Related: docs/memory/ui/print-views-light-paper.md, docs/memory/designer/site-printed-pages.md
