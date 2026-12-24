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

## What was wrong on the order rhythm screens? (#19742)
- Customers Report, Rhythm part: the stage buttons (All, Regular, Due to reorder, …) were a bare `.pg-seg`, so the page scrolled 279 px sideways at 390 px in Turkish.
- Contact screen, Order rhythm card: the Stage pill was one line in a figure half a phone wide, and `.pg-figure-value` cuts what does not fit. The pill's words wrap in it now (`pg_customer_rhythm_contact_card()`).

Related: docs/memory/commerce/customer-rhythm-report.md, docs/memory/ui/look-list-title-settings-tile.md, docs/memory/ui/area-tab-strip-centred.md
