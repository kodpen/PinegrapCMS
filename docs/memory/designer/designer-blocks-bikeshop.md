---
name: designer-blocks-bikeshop
description: The Bike Shop block family (bikeshop- prefix, its own palette group): the four blocks, what each draws, the blocks reused instead, its pg-bike-* rules, motion and test
---

## Where does it live?
- `assets/js/style_designer_blocks_bikeshop.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); prefix `bikeshop-`, palette group "Bike Shop" (`bi-bicycle`). Built for the Bike Shop template ([[design-template-bikeshop]]), usable by any bicycle shop, repair workshop or cycling club.

## Which blocks does it hold?
- `bikeshop-workshop`: this week's load as an `ol` of four words (current one `aria-current="true"`) and a sentence, a next-free-drop-off card, the jobs as a list with a turnaround pill each.
- `bikeshop-sizes`: the family's own frame drawing in a `figure` (inline SVG lettered A–D), the measures A to D explained (stack, reach, seat tube, top tube), a size `table` in `table-responsive` (caption, `scope`, rider heights) whose heads A–D carry the same `pg-bike-key` letters; a Book a bike fit link.
- `bikeshop-rides`: `article` cards with a `<time>` start, pace and drop-rule pills, a `dl` of distance, climbing and speed; the next ride has `aria-current="true"` and a "Next ride" badge; a pace legend.
- `bikeshop-fit`: the family's own fit drawing in a `figure` (inline SVG, a rider with the points numbered 1–5, fades in on view), the caption "The numbers on the drawing match the list.", five numbered contact points (`pg-bike-key`, `h3` and a line each), a fit sheet card with four readings in a `dl`, a Book a bike fit link.

## Which blocks are reused instead?
- Service prices: `services-price-list`; fit packages and service plans: `pricing-tiers`. Opening hours: `hours-card` / `hours-seasons`. Mechanics and fitters: `team-grid`. Brands stocked: `logos-grid`. Bike models side by side: `launch-specs` is a phone launch's table and stays its own; a model comparison on the pages uses `compare-table`.
- `bikeshop-rides` is not `events-list` / `events-cards`: a ride is a weekly slot, not a dated event.
- `bikeshop-sizes` is not `compare-table`: that one compares features with ticks; a size chart is numbers per size keyed to a drawing.
- `bikeshop-workshop` is not `stats-progress`: the load is named steps, not percentages.

## What do its rules and texts follow?
- Drawings: `frameDrawing()` and `fitDrawing()` build an `svg` content node (`role="img"`, a translated `<title>`); lines `currentColor`, mark discs `var(--bs-primary)` with `var(--pg-on-primary)` numbers, so every palette, look and dark theme. They carry exactly the marks the list or table names ([[design-template-sample-pictures]]).
- Before #17125 both drew a sample photo under a caption naming marks it did not carry; the legend explained A and B only. The template's pages draw the same in PHP (#17103, PR #17118).
- Rules: `pg-bike-num` (tabular figures), `pg-bike-key` (square letter or number marker tying a list row to a picture). Colours only from theme classes.
- Every pill is an icon plus a word. Size codes (S, M, L, XL) are plain text, not keys. Numbers use `{var}`, `{var:1}`, `{var:2}`. No date, year or month in the sample ("once the evenings draw in", not month names).
- Motion: the job list, the ride row and the contact points rise on view (`props._fx` slide-up, stagger 80); the fit and frame drawings fade in; nothing moves by itself.

## How is it tested?
- `tests/designer_blocks_test.php` checks the file like every family file; `tests/designer_blocks_bikeshop_test.php` runs it under Node: headings, no fixed colour or template class, `{var}` filled, no year or month, `_fx` kept, the load, sizes, rides and fit facts, the rules in the block stylesheet.
- Its drawings test: no image node, one SVG passing `pg_designer_svg_markup()` unchanged, its `<text>` marks equal to the list's keys, every table key explained.

Related: docs/memory/designer/design-template-sample-pictures.md, docs/memory/designer/design-template-own-look.md, docs/memory/designer/design-template-bikeshop.md
