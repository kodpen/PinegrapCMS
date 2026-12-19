---
name: design-template-widget-census
description: Census (2026-12-19) of the 56 shipped templates against the widget map: who places each feature's widget, who draws product cards or event lists by hand; the TG3 start list
---

## How is the census taken?
- `php tools/template_widget_census.php` (read-only; `--template=<id>`, `--area=<area>`, `--json`). It includes each `includes/design_templates/*.php` as the tests do, follows `templateWidget`/`templateShared` references, and per area reports `widget` (the carrier of [[design-template-widget-map]] is placed, with its pages), `stand-in`, `missing` (claimed, not placed), `no-widget` or `none`.
- Stand-in signals, outside any widget tree: a page naming two or more products of the template's own `catalog`, or one with a price drawn (`product_cards`); a section labelled event, programme or schedule with three dates or times or more (`event_list`); a table headed with five weekdays, hours tables aside (`calendar_grid`); a field outside a `custom_form` other than a GET search form, a page toggle or the map's search (`form_fields`).
- The signals are candidates: the architect decides which are faults before TG3 refuses them.

## What does every template already place?
- The standard pages of [[design-template-widget-map-standard]]: account, blog, inbox, staff, `search_results`, `comments`, e-mails, `error_page`: 56 of 56. Forms are all `custom_form`; no form field is drawn outside one.
- Shop: 35 place `catalog_listing`, `catalog_item_view` and the cart chain; 29 of them have `commerce` in `features`, and hello, brewery, homeservices, launch, music and travel keep shop pages behind `requires` only. No template claims the shop without placing it.
- Booking: 22 with the `booking` key, 22 place `booking`. Calendar: the 15 with `calendars` or `events` place `calendar_view` and `calendar_event_view`. Map: the 14 with `maps` place the Map of places block. Tickets: all 7 with `tickets`. Courses: courses and school. Push: magazine and news. Ratings: 27 templates, each with the comments widget on the rated page.
- Workspace (appstudio, launch): no widget exists; nothing to place.

## Which templates draw product cards by hand? (the TG3 start list)
- Products of the template's own catalog drawn as cards outside a `catalog_listing`, page keys after the name: bakery (home, bakes), bookshop (home), boutique (home), charity (home, our_work), courses (home, courses, course_web, course_data, course_ux, instructors, pricing, my_courses), coworking (plans), events (tickets), florist (home, bouquets), gym (home, plans).
- Continued: launch (buy), magazine (subscribe), market (home, categories, gift_guide), planetarium (tickets, memberships), podcast (support), skiresort (home, passes), store (home), veterinary (home, health_plans), zoo (tickets, memberships). 18 templates.
- On events tickets, launch buy, magazine subscribe and podcast support the hand cards sit on the same page as the listing: the listing sells, the cards repeat it. Courses: course pages draw the course with its price beside a listing; the course blocks pages only name it (not counted).

## Which event or calendar stand-ins are there?
- Candidates, not yet judged: clinic `Doctors' Week` table (home, doctors), a rota rather than events; events `Programme` (home, programme), the conference's sessions by time; zoo `Today's Schedule` (home, today), feeding and talk times. No template draws events of its `events` key by hand.

## What does TG3 take from here?
- Its fault list starts with the 18 product-card templates and the calendar candidates the architect keeps; the list may only shrink (`plans/template-guards.md`). `--json` gives the same data per template and area.

Related: docs/memory/designer/design-template-widget-map.md, docs/memory/plans/template-guards.md, docs/memory/workflow/decisions-made-product-264.md
