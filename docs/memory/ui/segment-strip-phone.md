---
name: segment-strip-phone
description: A segmented control (.pg-seg) with many or long buttons on a phone: wrap or scroll inside the page; the Rhythm part's stage buttons, the Order rhythm pill
module: customer_rhythm_report
---

## Which class keeps a row of `.pg-seg` buttons inside a phone's page?
- A bare `.pg-seg` is as wide as its buttons and never wraps: with four or more, or with long words, it runs past a 390 px screen and the whole page scrolls sideways.
- `pg-seg pg-seg-wrap`: the buttons wrap inside the frame. For a choice of a few long words standing alone in the page: every button is seen, the chosen one too, with no script.
- `pg-seg pg-list-seg`: one row that scrolls inside itself. For a list's filters in a tools row; a chosen button past the edge has to be scrolled to by the screen.
- Inside `.pg-report-tools` and `.pg-report-strip` the strip scrolls by itself.

## How high is a segment under a finger?
- `.pg-seg-item` is 26 px high for a mouse and a finger alike; no shared rule raises it. The stage buttons alone are 44 px on a touch screen: a small style printed with them (`.pg-rhythm-stages`, `pg_customer_rhythm_stage_strip()`). A shared rule for `.pg-seg-wrap` in `backend.src.css` would replace it.

## What was wrong on the order rhythm screens? (#19742, #19924)
- Customers Report, Rhythm part: the stage buttons (All, Regular, Due to reorder, …) were a bare `.pg-seg`, so the page scrolled 279 px sideways at 390 px in Turkish. They wrap now, two or three rows on a phone, one on a desktop.
- Contact screen, Order rhythm card: the Stage pill was one line in a figure half a phone wide, and `.pg-figure-value` cuts what does not fit. `pg_customer_rhythm_stage_pill()` lets its words wrap with utilities (`h-auto max-w-100 text-wrap text-break`); a pill of long words in another figure takes the same ones.

## Which other lone strips wrap since then?
- Application programme: rounds of the report (27 px too wide at 360 px in Spanish with five rounds) and the Decisions filter. Feedback survey: language tabs and the choices (Score, Channel; 22 px too wide). Volunteer programme: message tabs. Maintenance scan: the severity filter.
- Their number or words grow with the shop's data and language, so a strip that fits in one language is no proof for the others.

Related: docs/memory/commerce/customer-rhythm-report.md, docs/memory/ui/look-list-title-settings-tile.md, docs/memory/ui/area-tab-strip-centred.md
