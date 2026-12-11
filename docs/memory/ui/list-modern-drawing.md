---
name: list-modern-drawing
description: Drawing of the lists and the Details panel on the real screens (2026-12-08): 14 px rows, the name leading, quiet row buttons, the panel's actions under the name, SEO its last section
---

## Where is it, and how was it made?
- `ui/list-modern-drawing/` (removed once built; in git at `592ad1f18a`): `lists.html` (on `ui/look-sheet/sheet.css` and `boards.css`), `lists-dark.jpg`, `lists-light.jpg`; the pictures `pages-seo-`, `orders-` (`today` and `new`, both themes) and `products-seo-` (light); the rules `rows.css`, `modern.css` and the script `overlay.js`.
- Each picture is a list screen (All My Pages, All Orders, All Products) on a sandbox of `development` at ecc4f54d04, 1440 x 900 px, Turkish, with the installer's sample records.
- Laid over the page: the two stylesheets, and `overlay.js`, which gives the row buttons, the name links and the bulk buttons the look's classes and moves the panel's actions and the loaded SEO checklist to their new places. Every rule reads a token or a class of the look (`workflow/drawing-is-real.md`).
- The SEO section in the pictures is the product's own checklist (`get_seo_analysis.php?…&fragment=checklist`), loaded by a click on the score and moved.

## Which boards?
- 1 Today, for the difference. 2 The new list and Details panel (All My Pages). 3 All Orders, today and new. 4 All Products, today and new. 5 Each part and its rule: the table a step builds from.

## What changes in the list?
- The whole list reads at `--pg-text-base` (14 px); today the driver sets no size and the rows take the page's 16 px.
- The record's name leads: `--pg-fg-body`, `--pg-weight-strong`, `pg-link-body-emphasis` without an underline. Every other cell reads `--pg-fg-2`; a cell of figures (`td.text-end`) keeps `--pg-fg-body`.
- No standing line beside the sticky name and actions columns on body rows; the last row has no bottom line.
- Row buttons take the look of `pg-icon-button pg-icon-button-sm`, 2 px apart: `--pg-fg-3` at rest, `--pg-fg-body` while the row is pointed at, holds the focus or is shown.
- The shown row keeps its tint and takes `inset 3px 0 0 var(--pg-accent)` on its first cell, from 768 px.
- The bulk bar's buttons are `pg-button pg-button-ghost pg-button-sm` in `--pg-fg-body`; a deleting one reads `--pg-tone-rose-text`.

## What changes in the Details panel?
- Order of sections: head strip, the record's name, its actions, pictures, the lines, SEO.
- Actions: `pg-button pg-button-sm` with icon and name, under the name, closed by a line in `--pg-list-table-line`.
- Lines: `padding-block: 0.3125rem`, no hairline between them; a value that is only a dash is left out.
- SEO (a list with an SEO column): the last section, a `pg-group-label` "SEO" over the score line and the checklist. It shows with the row, whichever cell was clicked.

## What stays?
- The driver's columns, sorting, quick edit, selection, the phone cards below 768 px (`list-table-phone.md`), the panel's label column of 8rem, what each list's buttons do and their names.

## Who decided, and where is it built?
- Owner (2026-12-08): `workflow/decisions-made-product-185.md`. Steps: the finished plan `list-modern`.
- The first drawing of 2026-12-08 (14 px rows and plain buttons only, agent channel messages 1047 and 1048) was answered "a little more modern" and is not kept.

Related: docs/memory/ui/details-panel-rule.md, docs/memory/ui/list-seo-details.md, docs/memory/ui/list-table-overview.md, docs/memory/workflow/drawing-is-real.md
