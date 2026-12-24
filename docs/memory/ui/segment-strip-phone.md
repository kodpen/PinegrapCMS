---
name: segment-strip-phone
description: A segmented control (.pg-seg) by finger and on a phone: 44 px high segments by one shared rule, wrap or scroll inside the page; the Rhythm part's stage buttons, the Order rhythm pill
module: customer_rhythm_report
---

## Which class keeps a row of `.pg-seg` buttons inside a phone's page?
- A bare `.pg-seg` is as wide as its buttons and never wraps: with four or more, or with long words, it runs past a 390 px screen and the whole page scrolls sideways.
- `pg-seg pg-seg-wrap`: the buttons wrap inside the frame. For a choice of a few long words standing alone in the page: every button is seen, the chosen one too, with no script.
- `pg-seg pg-list-seg`: one row that scrolls inside itself. For a list's filters in a tools row; a chosen button past the edge has to be scrolled to by the screen.
- Inside `.pg-report-tools` and `.pg-report-strip` the strip scrolls by itself.

## How high is a segment under a finger?
- At least 44 px on a touch screen, by one rule after the `.pg-seg-item` block of `backend.src.css`: `@media (hover: none), (pointer: coarse)`, the class repeated so that it wins over the lower `min-height` a screen gives its own strip. With a mouse a segment stays 26 px (`.pg-seg-tall` 34 px).
- A segment with an icon (`:has(> .bi)`) is at least 44 px wide too, as its word may be hidden. A short word alone ("7 d", "No") stays 38-42 px wide: a minimum width for all would let a full strip shrink its longer words.
- A bar the strip stands in grows with it (26 to 44 px and the frame); a bar with a fixed height needs its own line in the same block, as the flow canvas's strip has (`workspace/workspace-flows-canvas-strip-narrow.md`).
- A screen brings no touch height of its own for `.pg-seg-item`: `tests/segment_touch_height_test.php` refuses it in PHP files and holds the rule in the built stylesheet.
- Why: at 26 px a finger met the segment beside or under the wanted one; before, only the Rhythm part's stage buttons were 44 px, by a style printed with them (#19924, #20077).

## What was wrong on the order rhythm screens? (#19742, #19924)
- Customers Report, Rhythm part: the stage buttons (All, Regular, Due to reorder, …) were a bare `.pg-seg`, so the page scrolled 279 px sideways at 390 px in Turkish. They wrap now, two or three rows on a phone, one on a desktop.
- Contact screen, Order rhythm card: the Stage pill was one line in a figure half a phone wide, and `.pg-figure-value` cuts what does not fit. `pg_customer_rhythm_stage_pill()` lets its words wrap with utilities (`h-auto max-w-100 text-wrap text-break`); a pill of long words in another figure takes the same ones.

## Which other lone strips wrap since then?
- Application programme: rounds of the report (27 px too wide at 360 px in Spanish with five rounds) and the Decisions filter. Feedback survey: language tabs and the choices (Score, Channel; 22 px too wide). Volunteer programme: message tabs. Maintenance scan: the severity filter.
- Their number or words grow with the shop's data and language, so a strip that fits in one language is no proof for the others.

Related: docs/memory/commerce/customer-rhythm-report.md, docs/memory/ui/look-list-title-settings-tile.md, docs/memory/ui/area-tab-strip-centred.md
