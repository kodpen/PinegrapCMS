---
name: design-template-widget-census
description: Census (2026-12-19) of the 56 shipped templates against the widget map: who places each feature's widget, who draws stand-ins by hand; the architect's rule on which are faults
---

## How is the census taken?
- `php tools/template_widget_census.php` (read-only; `--template=<id>`, `--area=<area>`, `--json`). It follows `templateWidget`/`templateShared` references and per area reports `widget` (the carrier of [[design-template-widget-map]] is placed, with its pages), `stand-in`, `missing` (claimed, not placed), `no-widget` or `none`.
- The trees are read by `includes/fn/design_template_widget_map.php`, which the widget map test uses too ([[design-template-widget-map-test]]). Its signs are listed there.

## What does every template already place?
- The standard pages of [[design-template-widget-map-standard]]: account, blog, inbox, staff, `search_results`, `comments`, e-mails, `error_page`: 56 of 56. Forms are all `custom_form`; no form field is drawn outside one.
- Shop: 35 place `catalog_listing`, `catalog_item_view` and the cart chain; all of them but hello and music have `commerce` in `features`, and those two keep shop pages behind `requires` only. No template claims the shop without placing it.
- Booking: 22 with the `booking` key, 22 place `booking`. Calendar: the 15 with `calendars` or `events` place `calendar_view` and `calendar_event_view`. Map: the 14 with `maps` place the Map of places block. Tickets: all 7 with `tickets`. Courses: courses and school. Push: magazine and news. Ratings: 27 templates, each with the comments widget on the rated page.
- Workspace (appstudio, launch): no widget exists; nothing to place.

## Which hand-drawn stand-ins are faults?
- Architect (2026-12-19, agent channel message 4471): all 18 templates below that draw their own catalog's products as hand-built cards are faults; so are the cards repeated beside a listing (events tickets, launch buy, magazine subscribe, podcast support). Why: when the operator changes a product's price or name, or deletes it, the hand-drawn card keeps the old one.
- The two signs refused outside a widget's tree: a catalog product's price written as text (one product is enough); two or more catalog products' names as headings of sibling nodes (a card row). A product's name in running text (an intro, an FAQ) is no fault. On courses the hand-written price on the course page is a fault, the text describing the course is not.
- The three calendar candidates (clinic `Doctors' Week`, zoo `Today's Schedule`, events `Programme`) are no faults: blocks of the template's own family drawing what no record holds and no widget carries. An event stand-in is a hand redraw of the calendar's own events or a collection's records; the `event_list` and `calendar_grid` signs stay for new templates.

## Which templates draw product cards by hand? (the census's 18)
- bakery, bookshop, boutique, market, planetarium, podcast, skiresort, store, zoo; the pages are on the test's list ([[design-template-widget-map-test]]). Charity, courses, coworking, events, florist, gym, launch ([[design-template-launch-shop]]), magazine and veterinary have left it: their products are drawn by the listing.

## Which event or calendar stand-ins are there?
- Only the three allowed blocks: clinic `Doctors' Week` table (home, doctors), a duty rota; events `Programme` (home, programme), the conference's sessions by time; zoo `Today's Schedule` (home, today), feeding and talk times. No template draws events of its `events` key by hand.

## What does the TG3 test take from here?
- Its list and the allowed blocks: [[design-template-widget-map-test]]. `--json` gives the same data per template and area.

Related: docs/memory/designer/design-template-widget-map.md, docs/memory/designer/design-template-guards.md, docs/memory/workflow/decisions-made-product-264.md
