---
name: design-template-theatre-map-events
description: Theatre template 2.1.0: the map on the visit page, sample calendar events, the reference price line; the hand-written ticket and Friends prices that are left
module: designer
---

## What did 2.1.0 add?
- Map: under the ways of arriving in the visit page's Getting Here section (`#th-getting-here`), the Map of places block and the `theatre_places` list over the Theatre Places collection of the staff page `place_entry`; samples (`$map_places`): the theatre and the square's car park. The footer's address leads there.
- `events` key ([[design-template-events-key]]) "Theatre Calendar": Meet the Company, An Hour Behind the Scenes, New Play Reading, Open Rehearsal. The performances stay on What's On.
- Every product card prints the reference price line ([[design-template-shop-reference-track]]).
- `features`: forms, commerce, calendars, tickets, maps.

## What is left?
- The ticket prices of the seat plan (home, a production, visit) and of the concession cards, and the Friends prices of the support page are written from `parts.php`: a price changed in the shop stays old there. They are on the widget map test's list ([[design-template-widget-map-test]]).
- The shop's cards (`$shop_card`) print one product's description on every card (four entries of [[design-template-loop-text]]): bind it to `__description`.

## What was tried?
- Sandbox, Turkish: the map after consent with two markers, an event opened from the calendar; visit, tickets, friends, calendar and the staff's Add a Place at 1440 and 390 px, light and dark, three palettes in both looks.

## Which tests cover it?
- `test_theatre_assembly_visit_map`, `test_theatre_assembly_sample_events_and_reference_price` (`tests/design_template_theatre_assembly_test.php`).

Related: docs/memory/designer/design-template-theatre.md, docs/memory/designer/design-template-theatre-refresh.md
